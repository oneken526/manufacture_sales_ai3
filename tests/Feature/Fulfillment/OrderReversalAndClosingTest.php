<?php

namespace Tests\Feature\Fulfillment;

use App\Enums\OrderStatus;
use App\Enums\PermissionCode;
use App\Exceptions\FulfillmentException;
use App\Models\InventoryAllocation;
use App\Models\OrderDetailClosing;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Fulfillment\OrderAllocator;
use App\Services\Fulfillment\OrderCloser;
use App\Services\Fulfillment\OrderReverter;
use App\Services\Fulfillment\ShipmentConfirmer;
use App\Services\Fulfillment\ShipmentInstructor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Feature\Fulfillment\Concerns\CreatesFulfillmentFixtures;
use Tests\TestCase;

/**
 * 作成中へ戻す・キャンセルの引当の自動の解除と、打ち切り（004b coding_plan フェーズ6）。
 */
class OrderReversalAndClosingTest extends TestCase
{
    use CreatesFulfillmentFixtures, RefreshDatabase;

    private Warehouse $warehouse;

    private Product $paper;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-24 10:00:00');

        $this->setUpCompanyAndUser();
        $this->warehouse = $this->makeWarehouse('WH0001', '本社倉庫');
        $this->customer = $this->makeCustomer('C0001', $this->warehouse);
        $this->paper = $this->makeProduct('P0001', 'コピー用紙');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // 引当のある受注を作成中へ戻す・キャンセルすると、引当が外れて在庫に戻る
    public function test_revert_and_cancel_release_allocations(): void
    {
        $this->receiveStock($this->warehouse, $this->paper, null, '10');
        $toDraft = $this->makeOrder([[$this->paper, $this->warehouse, '3']]);
        $toCancel = $this->makeOrder([[$this->paper, $this->warehouse, '4']]);
        app(OrderAllocator::class)->allocate($toDraft, 1);
        app(OrderAllocator::class)->allocate($toCancel, 1);

        $released = app(OrderReverter::class)->revert($toDraft, OrderStatus::Draft, $toDraft->refresh()->version);
        app(OrderReverter::class)->revert($toCancel, OrderStatus::Cancelled, $toCancel->refresh()->version);

        $this->assertSame('3.00', $released->total);
        $this->assertSame(OrderStatus::Draft, $toDraft->refresh()->status);
        $this->assertSame(OrderStatus::Cancelled, $toCancel->refresh()->status);
        $this->assertSame(0, InventoryAllocation::count());
        $this->assertSame('0.00', (string) $this->stockOf($this->warehouse, $this->paper)->allocated_quantity);
        $this->assertAllocationTotalsAgree();
    }

    // 出荷が始まった受注（出荷指示がある）は作成中へ戻せず、何も変わらない
    public function test_revert_is_rejected_after_shipment_started(): void
    {
        $this->receiveStock($this->warehouse, $this->paper, null, '10');
        $order = $this->makeOrder([[$this->paper, $this->warehouse, '3']]);
        app(OrderAllocator::class)->allocate($order, 1);
        $order->refresh();
        app(ShipmentInstructor::class)->bulkCreate([$order->id], $this->warehouse->id, '2026-11-24', $this->user->id);

        try {
            app(OrderReverter::class)->revert($order, OrderStatus::Cancelled, $order->refresh()->version);
            $this->fail('出荷が始まった受注がキャンセルできました。');
        } catch (FulfillmentException $exception) {
            $this->assertSame(OrderReverter::SHIPMENT_STARTED_MESSAGE, $exception->getMessage());
        }

        $this->assertSame(OrderStatus::Confirmed, $order->refresh()->status);
        $this->assertSame('3.00', (string) $order->details()->value('allocated_quantity'));
    }

    // 打ち切り：受注残を閉じ、受注残を超える引当を期限の遠い順に外し、全行の受注残が0なら完了。記録が残る
    public function test_closing_releases_excess_allocation_and_completes(): void
    {
        $water = $this->makeProduct('P0002', 'ミネラルウォーター', lotManaged: true);
        $near = $this->makeLot($water, 'W-NEAR', '2026-12-10');
        $far = $this->makeLot($water, 'W-FAR', '2027-06-30');
        $this->receiveStock($this->warehouse, $water, $near, '3');
        $this->receiveStock($this->warehouse, $water, $far, '10');
        $order = $this->makeOrder([[$water, $this->warehouse, '10']]);
        app(OrderAllocator::class)->allocate($order, 1);

        // 2つだけ出荷して出荷を始める。
        $order->refresh();
        $allocation = InventoryAllocation::query()->whereHas('inventory', fn ($q) => $q->where('lot_id', $near->id))->firstOrFail();
        $shipment = app(ShipmentInstructor::class)->create($order, $this->warehouse->id, [
            'planned_shipment_date' => '2026-11-24', 'lines' => [$allocation->id => ['quantity' => '2']],
        ], $order->version, $this->user->id);
        app(ShipmentConfirmer::class)->confirm($shipment, null, '2026-11-24', null, $this->user->id);

        // 受注残 8・引当 8（近 1・遠 7）。5 を打ち切る → 受注残 3、引当は 3 に（遠いロットから 5 を外す）。
        $detail = $order->details()->firstOrFail();
        $completed = app(OrderCloser::class)->close($order, [$detail->id => ['quantity' => '5']], '得意先の都合で取りやめ', $order->refresh()->version, $this->user->id);

        $this->assertFalse($completed);
        $detail->refresh();
        $this->assertSame(['5.00', '3.00'], [(string) $detail->closed_quantity, (string) $detail->allocated_quantity]);
        $remaining = InventoryAllocation::query()->with('inventory.lot')->get()->mapWithKeys(fn ($a) => [$a->inventory->lot->lot_no => (string) $a->quantity])->all();
        $this->assertSame(['W-NEAR' => '1.00', 'W-FAR' => '2.00'], $remaining, '期限の近いロットを残す');
        $this->assertSame('得意先の都合で取りやめ', OrderDetailClosing::query()->value('reason'));
        $this->assertAllocationTotalsAgree();

        // 残り3を打ち切ると全行の受注残が0になり完了。
        $this->assertTrue(app(OrderCloser::class)->close($order, [$detail->id => ['quantity' => '3']], '残りは不要', $order->refresh()->version, $this->user->id));
        $this->assertSame(OrderStatus::Completed, $order->refresh()->status);
        $this->assertSame(0, InventoryAllocation::count());
        $this->assertAllocationTotalsAgree();
    }

    // 画面：受注詳細から作成中へ戻す（引当が外れる）・出荷が始まった受注のボタンと案内・打ち切りの画面
    public function test_status_and_closing_screens(): void
    {
        $this->grantPermissions($this->user, [
            \App\Enums\PermissionCode::OrderView, \App\Enums\PermissionCode::OrderUpdate, \App\Enums\PermissionCode::AllocationExecute,
            \App\Enums\PermissionCode::ShipmentInstruct, \App\Enums\PermissionCode::ShipmentView,
        ]);
        $this->receiveStock($this->warehouse, $this->paper, null, '10');
        $order = $this->makeOrder([[$this->paper, $this->warehouse, '3']]);
        app(OrderAllocator::class)->allocate($order, 1);
        $order->refresh();

        $this->get(route('orders.show', $order))->assertOk()->assertSee('引当 1 行（合計 3）を外して在庫に戻します。');
        $this->patch(route('orders.status.update', $order), ['status' => OrderStatus::Draft->value, 'version' => $order->version])
            ->assertSessionHas('status', '作成中へ戻しました。引当 1 行（合計 3）を外して在庫に戻しました。');
        $this->assertSame(OrderStatus::Draft, $order->refresh()->status);
        $this->assertSame(0, InventoryAllocation::count());

        // 受注確定に戻し、引き当てて出荷指示を出す（出荷が始まる）。
        $this->patch(route('orders.status.update', $order), ['status' => OrderStatus::Confirmed->value, 'version' => $order->version]);
        app(OrderAllocator::class)->allocate($order, $order->refresh()->version);
        $allocationId = InventoryAllocation::query()->value('id');
        app(ShipmentInstructor::class)->create($order->refresh(), $this->warehouse->id, [
            'planned_shipment_date' => '2026-11-24', 'lines' => [$allocationId => ['quantity' => '1']],
        ], $order->version, $this->user->id);
        $order->refresh();

        $this->get(route('orders.show', $order))->assertOk()
            ->assertSee('出荷が始まっているため、作成中へ戻す・キャンセルはできません。')
            ->assertDontSee('作成中へ戻す</button>', false)
            ->assertSee('打ち切り</a>', false);

        // 受注の更新を持たない人（倉庫担当など）には、操作の案内を出さない（design_order.html「権限の無い操作は案内しない」）。
        $viewer = User::withoutEvents(fn () => User::factory()->create(['company_id' => $this->companyId]));
        $this->grantPermissions($viewer, [PermissionCode::OrderView, PermissionCode::ShipmentInstruct]);
        $this->actingAs($viewer)->get(route('orders.show', $order))->assertOk()
            ->assertDontSee('出荷が始まっているため、作成中へ戻す・キャンセルはできません。')
            ->assertDontSee('打ち切り</a>', false);
        $this->actingAs($this->user);

        $this->patch(route('orders.status.update', $order), ['status' => OrderStatus::Cancelled->value, 'version' => $order->version])
            ->assertSessionHas('error', OrderReverter::SHIPMENT_STARTED_MESSAGE);

        $this->get(route('orders.closing.create', $order))->assertOk()->assertSee('打ち切れる数');
        $detailId = $order->details()->value('id');
        $this->post(route('orders.closing.store', $order), ['version' => $order->version, 'reason' => '', 'lines' => [$detailId => ['quantity' => '']]])
            ->assertSessionHasErrors(['reason', 'lines']);
        $this->post(route('orders.closing.store', $order), ['version' => $order->version, 'reason' => '不要', 'lines' => [$detailId => ['quantity' => '2']]])
            ->assertSessionHas('status', '1 行を打ち切りました。');
        $this->get(route('orders.show', $order))->assertOk()->assertSee('打ち切りの履歴')->assertSee('不要');
    }

    // 打ち切りで外す順：期限が空のロット → 期限の遠いロット（期限の近いロットを残す）
    public function test_closing_releases_no_expiry_lot_first(): void
    {
        $water = $this->makeProduct('P0002', 'ミネラルウォーター', lotManaged: true);
        $near = $this->makeLot($water, 'W-NEAR', '2026-12-10');
        $far = $this->makeLot($water, 'W-FAR', '2027-06-30');
        $none = $this->makeLot($water, 'W-NONE', null);
        foreach ([$near, $far, $none] as $lot) {
            $this->receiveStock($this->warehouse, $water, $lot, '2');
        }
        // 1つ追加で出荷して出荷を始めるため、別の在庫（近いロット）を1つ多く用意する。
        $this->receiveStock($this->warehouse, $water, $near, '1');
        $order = $this->makeOrder([[$water, $this->warehouse, '7']]);
        app(OrderAllocator::class)->allocate($order, 1);

        $order->refresh();
        $nearAllocation = InventoryAllocation::query()->whereHas('inventory', fn ($q) => $q->where('lot_id', $near->id))->firstOrFail();
        $shipment = app(ShipmentInstructor::class)->create($order, $this->warehouse->id, [
            'planned_shipment_date' => '2026-11-24', 'lines' => [$nearAllocation->id => ['quantity' => '1']],
        ], $order->version, $this->user->id);
        app(ShipmentConfirmer::class)->confirm($shipment, null, '2026-11-24', null, $this->user->id);

        // 受注残 6・引当 6（近 2・遠 2・空 2）。3 を打ち切る → 空 2 → 遠 1 の順に外す。
        app(OrderCloser::class)->close($order, [$order->details()->value('id') => ['quantity' => '3']], '理由', $order->refresh()->version, $this->user->id);

        $remaining = InventoryAllocation::query()->with('inventory.lot')->get()->mapWithKeys(fn ($a) => [$a->inventory->lot->lot_no => (string) $a->quantity])->sortKeys()->all();
        $this->assertSame(['W-FAR' => '1.00', 'W-NEAR' => '2.00'], $remaining);
        $this->assertAllocationTotalsAgree();
    }

    // 打ち切れるのは 受注残 − 指示中 まで。出荷済数0のまま全部打ち切るのは拒否
    public function test_closing_limits(): void
    {
        $this->receiveStock($this->warehouse, $this->paper, null, '10');
        $order = $this->makeOrder([[$this->paper, $this->warehouse, '5']]);
        app(OrderAllocator::class)->allocate($order, 1);
        $order->refresh();
        $allocationId = InventoryAllocation::query()->value('id');
        app(ShipmentInstructor::class)->create($order, $this->warehouse->id, [
            'planned_shipment_date' => '2026-11-24', 'lines' => [$allocationId => ['quantity' => '2']],
        ], $order->version, $this->user->id);
        $detailId = $order->details()->value('id');

        try {
            app(OrderCloser::class)->close($order, [$detailId => ['quantity' => '4']], '理由', $order->refresh()->version, $this->user->id);
            $this->fail('指示中の分まで打ち切れました。');
        } catch (FulfillmentException $exception) {
            $this->assertStringContainsString('打ち切れる数（3）を超えています', $exception->getMessage());
        }

        $this->assertSame('0.00', (string) $order->details()->value('closed_quantity'));
    }
}
