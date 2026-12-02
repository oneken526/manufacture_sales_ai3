<?php

namespace Tests\Feature\Fulfillment;

use App\Enums\OrderStatus;
use App\Enums\PermissionCode;
use App\Enums\ReturnCondition;
use App\Enums\ReturnReason;
use App\Exceptions\FulfillmentException;
use App\Models\InventoryAllocation;
use App\Models\Order;
use App\Models\Product;
use App\Models\ReturnSlip;
use App\Models\Shipment;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Fulfillment\OrderAllocator;
use App\Services\Fulfillment\OrderCloser;
use App\Services\Fulfillment\ReturnRecorder;
use App\Services\Fulfillment\ShipmentConfirmer;
use App\Services\Fulfillment\ShipmentInstructor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Fulfillment\Concerns\CreatesFulfillmentFixtures;
use Tests\TestCase;

/**
 * 競合（画面を開いたあとに別の人が更新した）の戻り先・改ざんされた送信・他社の伝票（004b design.html S11、レビュー R5）。
 *
 * 競合は入力を戻さず詳細画面へ戻す（003 と同じ）。改ざん（別の受注の引当・別の出荷の明細）は拒否する。他社の伝票は 404。
 */
class ConflictAndTamperingTest extends TestCase
{
    use CreatesFulfillmentFixtures, RefreshDatabase;

    private Warehouse $warehouse;

    private Product $paper;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-24 10:00:00');

        $this->setUpCompanyAndUser([
            PermissionCode::OrderView, PermissionCode::OrderUpdate, PermissionCode::AllocationExecute,
            PermissionCode::ShipmentView, PermissionCode::ShipmentInstruct, PermissionCode::ShipmentConfirm,
            PermissionCode::ReturnView, PermissionCode::ReturnCreate,
        ]);
        $this->warehouse = $this->makeWarehouse('WH0001', '本社倉庫');
        $this->customer = $this->makeCustomer('C0001', $this->warehouse);
        $this->paper = $this->makeProduct('P0001', 'コピー用紙');
        $this->receiveStock($this->warehouse, $this->paper, null, '50');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function allocatedOrder(string $quantity = '5'): Order
    {
        $order = $this->makeOrder([[$this->paper, $this->warehouse, $quantity]]);
        app(OrderAllocator::class)->allocate($order, 1);

        return $order->refresh();
    }

    private function instructed(Order $order, string $quantity): Shipment
    {
        $allocationId = InventoryAllocation::query()->where('order_detail_id', $order->details()->value('id'))->value('id');

        return app(ShipmentInstructor::class)->create($order, $this->warehouse->id, [
            'planned_shipment_date' => '2026-11-24', 'lines' => [$allocationId => ['quantity' => $quantity]],
        ], $order->version, $this->user->id);
    }

    public function test_conflict_on_shipment_instruction_returns_to_order_detail_without_input(): void
    {
        $order = $this->allocatedOrder();
        $allocationId = InventoryAllocation::query()->value('id');

        $response = $this->post(route('orders.shipments.store', $order), [
            'warehouse_id' => $this->warehouse->id, 'planned_shipment_date' => '2026-11-25', 'version' => $order->version - 1,
            'lines' => [$allocationId => ['quantity' => '5']],
        ]);

        $response->assertRedirect(route('orders.show', $order))->assertSessionHas('error', Order::CONFLICT_MESSAGE);
        $this->assertFalse(session()->hasOldInput());
        $this->assertSame(0, Shipment::count());
    }

    public function test_conflict_on_shipment_update_and_confirmation_returns_to_shipment_detail(): void
    {
        $order = $this->allocatedOrder();
        $shipment = $this->instructed($order, '3');
        $allocationId = InventoryAllocation::query()->value('id');

        $this->put(route('shipments.update', $shipment), [
            'planned_shipment_date' => '2026-11-25', 'version' => $shipment->version + 5, 'lines' => [$allocationId => ['quantity' => '2']],
        ])->assertRedirect(route('shipments.show', $shipment))->assertSessionHas('error', Order::CONFLICT_MESSAGE);
        $this->assertFalse(session()->hasOldInput());

        $detailId = $shipment->details()->value('id');
        $this->post(route('shipments.confirmation.store', $shipment), [
            'shipment_date' => '2026-11-24', 'version' => $shipment->version + 5, 'lines' => [$detailId => ['quantity' => '3']],
        ])->assertRedirect(route('shipments.show', $shipment))->assertSessionHas('error', Order::CONFLICT_MESSAGE);
        $this->assertFalse(session()->hasOldInput());

        // 競合でない誤り（指示できる数の超過など）は、入力を残して元の画面へ戻し、その行の赤い文字にする。
        $this->from(route('shipments.edit', $shipment))->put(route('shipments.update', $shipment), [
            'planned_shipment_date' => '2026-11-25', 'version' => $shipment->version, 'lines' => [$allocationId => ['quantity' => '9']],
        ])->assertRedirect(route('shipments.edit', $shipment))
            ->assertSessionHasErrors(["lines.{$allocationId}.quantity" => '指示数が、指示できる数（5）を超えています。']);
        $this->assertTrue(session()->hasOldInput());
    }

    public function test_conflict_on_closing_returns_to_order_detail(): void
    {
        $order = $this->allocatedOrder();
        $shipment = $this->instructed($order, '2');
        app(ShipmentConfirmer::class)->confirm($shipment, null, '2026-11-24', null, $this->user->id);
        $order->refresh();

        $this->post(route('orders.closing.store', $order), [
            'version' => $order->version - 1, 'reason' => '不要', 'lines' => [$order->details()->value('id') => ['quantity' => '1']],
        ])->assertRedirect(route('orders.show', $order))->assertSessionHas('error', Order::CONFLICT_MESSAGE);
        $this->assertFalse(session()->hasOldInput());
        $this->assertSame('0.00', (string) $order->details()->value('closed_quantity'));
    }

    public function test_tampered_lines_are_rejected(): void
    {
        $order = $this->allocatedOrder();
        $other = $this->allocatedOrder('3');
        $otherAllocationId = InventoryAllocation::query()->where('order_detail_id', $other->details()->value('id'))->value('id');

        // 出荷指示：別の受注の引当の行のID。
        $this->post(route('orders.shipments.store', $order), [
            'warehouse_id' => $this->warehouse->id, 'planned_shipment_date' => '2026-11-25', 'version' => $order->version,
            'lines' => [$otherAllocationId => ['quantity' => '3']],
        ])->assertSessionHas('error', 'この受注・この倉庫の引当ではない行が送られました。画面を開き直してください。 何も登録していません。');
        $this->assertSame(0, Shipment::count());

        // 返品：別の出荷の明細のID。
        $shipment = $this->instructed($order, '5');
        $otherShipment = $this->instructed($other, '3');
        app(ShipmentConfirmer::class)->bulkConfirm([$shipment->id, $otherShipment->id], '2026-11-24', $this->user->id);

        $this->post(route('shipments.returns.store', $shipment), [
            'return_date' => '2026-11-24', 'reason' => ReturnReason::WrongItem->value,
            'lines' => [$otherShipment->details()->value('id') => ['quantity' => '1', 'condition' => ReturnCondition::Good->value, 'warehouse_id' => $this->warehouse->id]],
        ])->assertSessionHasErrors(['lines' => 'この出荷の明細ではない行が送られました。']);
    }

    public function test_other_company_documents_are_not_found(): void
    {
        $order = $this->allocatedOrder();
        $shipment = $this->instructed($order, '2');

        // 別の会社のユーザーで開く（会社の絞り込みで見つからない＝404）。
        $otherCompanyId = DB::table('companies')->insertGetId([
            'code' => 'CO0002', 'name' => '別会社株式会社', 'is_group_company' => false, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $outsider = User::withoutEvents(fn () => User::factory()->create(['company_id' => $otherCompanyId]));
        $previousCompany = $this->companyId;
        $this->companyId = $otherCompanyId;
        $this->grantPermissions($outsider, [PermissionCode::OrderView, PermissionCode::AllocationExecute, PermissionCode::ShipmentView, PermissionCode::ShipmentConfirm]);
        $this->companyId = $previousCompany;

        $this->actingAs($outsider);
        $this->get(route('orders.show', $order))->assertNotFound();
        $this->post(route('orders.allocation.store', $order), ['version' => $order->version])->assertNotFound();
        $this->get(route('shipments.show', $shipment))->assertNotFound();
        $this->post(route('shipments.confirmation.store', $shipment), ['version' => 1, 'shipment_date' => '2026-11-24'])->assertNotFound();

        // まとめて確定に他社の出荷のIDを混ぜても、理由を付けて飛ばす（確定しない）。
        $result = app(ShipmentConfirmer::class)->bulkConfirm([$shipment->id], '2026-11-24', $outsider->id);
        $this->assertSame([], $result['confirmed']);
        $this->assertSame('出荷が見つかりません。', $result['failed'][0]['message']);
        $this->assertSame(OrderStatus::Confirmed, Order::withoutGlobalScopes()->find($order->id)->status);
    }

    /**
     * サービスを直接呼んだときも、小数3桁の数を黙って切り捨てずに拒否する（FormRequest と同じ形 QuantityRules::PATTERN）。
     */
    public function test_services_reject_three_decimal_quantities_instead_of_truncating(): void
    {
        $order = $this->allocatedOrder();
        $allocationId = InventoryAllocation::query()->value('id');

        $this->assertRejected('指示数は0以上の数（小数2桁まで）で入力してください。', fn () => app(ShipmentInstructor::class)->create($order, $this->warehouse->id, [
            'planned_shipment_date' => '2026-11-24', 'lines' => [$allocationId => ['quantity' => '3.001']],
        ], $order->version, $this->user->id));
        // ロック後の確かめで止まったとき（画面を開いたあとに引当が動いた）は、行が分かる形で上部の帯に返す。
        $this->assertRejected('行 1（コピー用紙）：指示数が、指示できる数（5）を超えています。画面を開き直してください。', fn () => app(ShipmentInstructor::class)->create($order, $this->warehouse->id, [
            'planned_shipment_date' => '2026-11-24', 'lines' => [$allocationId => ['quantity' => '6']],
        ], $order->version, $this->user->id));
        $this->assertSame(0, Shipment::count());

        $shipment = $this->instructed($order->refresh(), '3');
        $detailId = $shipment->details()->value('id');
        $this->assertRejected('行 1 の確定数は0以上の数（小数2桁まで）で入力してください。', fn () => app(ShipmentConfirmer::class)
            ->confirm($shipment, [$detailId => ['quantity' => '1.234']], '2026-11-24', $shipment->version, $this->user->id));
        $this->assertNull($shipment->refresh()->shipment_date);

        app(ShipmentConfirmer::class)->confirm($shipment, null, '2026-11-24', null, $this->user->id);
        $order->refresh();
        $orderDetailId = $order->details()->value('id');
        $this->assertRejected('打ち切る数は0より大きい数（小数2桁まで）で入力してください。', fn () => app(OrderCloser::class)
            ->close($order, [$orderDetailId => ['quantity' => '1.234']], '不要', $order->version, $this->user->id));
        $this->assertSame('0.00', (string) $order->details()->value('closed_quantity'));

        // 返品：「0.001」も 0 と見なして飛ばさず、形のエラーにする。
        foreach (['1.234', '0.001'] as $quantity) {
            $this->assertRejected('行 1（コピー用紙）：返品する数は0より大きい数（小数2桁まで）で入力してください。', fn () => app(ReturnRecorder::class)->register($shipment, [
                'return_date' => '2026-11-24', 'reason' => ReturnReason::WrongItem->value,
                'lines' => [$detailId => ['quantity' => $quantity, 'condition' => ReturnCondition::Good->value, 'warehouse_id' => $this->warehouse->id]],
            ], $this->user->id));
        }
        $this->assertSame(0, ReturnSlip::count());
    }

    private function assertRejected(string $message, \Closure $call): void
    {
        try {
            $call();
            $this->fail('小数3桁の数が通りました：'.$message);
        } catch (FulfillmentException $exception) {
            $this->assertSame($message, $exception->getMessage());
        }
    }
}
