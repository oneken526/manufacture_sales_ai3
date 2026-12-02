<?php

namespace Tests\Feature\Fulfillment;

use App\Enums\OrderStatus;
use App\Enums\PermissionCode;
use App\Enums\ShipmentStatus;
use App\Models\InventoryAllocation;
use App\Models\Order;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\Warehouse;
use App\Services\Fulfillment\OrderAllocator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Feature\Fulfillment\Concerns\CreatesFulfillmentFixtures;
use Tests\TestCase;

/**
 * 出荷の画面の経路（受注詳細 → 出荷指示の登録 → 出荷詳細 → 修正 → 出荷確定 → 確定の取り消し → 出荷指示の取り消し。
 * 004b design_shipment.html）。権限・入力エラーの戻り先・完了の知らせを確かめる。
 */
class ShipmentScreenTest extends TestCase
{
    use CreatesFulfillmentFixtures, RefreshDatabase;

    private Warehouse $warehouse;

    private Product $paper;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-24 10:00:00');

        $this->setUpCompanyAndUser([
            PermissionCode::OrderView, PermissionCode::AllocationExecute, PermissionCode::InventoryView,
            PermissionCode::ShipmentView, PermissionCode::ShipmentInstruct, PermissionCode::ShipmentConfirm,
        ]);
        $this->warehouse = $this->makeWarehouse('WH0001', '本社倉庫');
        $this->customer = $this->makeCustomer('C0001', $this->warehouse);
        $this->paper = $this->makeProduct('P0001', 'コピー用紙');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_instruct_confirm_and_cancel_through_screens(): void
    {
        $this->receiveStock($this->warehouse, $this->paper, null, '10');
        $order = $this->makeOrder([[$this->paper, $this->warehouse, '5']]);
        app(OrderAllocator::class)->allocate($order, 1);
        $order->refresh();

        $this->get(route('orders.show', $order))->assertOk()->assertSee('＋ 出荷指示');
        $this->get(route('orders.shipments.create', $order))->assertOk()->assertSee('出荷指示の登録')->assertSee('2026-12-10');

        $allocationId = InventoryAllocation::query()->value('id');

        // 全行0は入力エラーで戻る。
        $this->post(route('orders.shipments.store', $order), [
            'warehouse_id' => $this->warehouse->id, 'planned_shipment_date' => '2026-11-25', 'version' => $order->version,
            'lines' => [$allocationId => ['quantity' => '0']],
        ])->assertSessionHasErrors('lines');

        $this->post(route('orders.shipments.store', $order), [
            'warehouse_id' => $this->warehouse->id, 'planned_shipment_date' => '2026-11-25', 'version' => $order->version,
            'lines' => [$allocationId => ['quantity' => '5']],
        ])->assertRedirect();

        $shipment = Shipment::query()->firstOrFail();
        $this->get(route('shipments.index'))->assertOk()->assertSee($shipment->shipment_no);
        $this->get(route('shipments.show', $shipment))->assertOk()->assertSee('出荷確定')->assertSee('修正');
        $this->get(route('shipments.edit', $shipment))->assertOk()->assertSee('出荷指示の修正');
        $this->get(route('orders.show', $order))->assertOk()->assertSee($shipment->shipment_no);

        $this->put(route('shipments.update', $shipment), [
            'planned_shipment_date' => '2026-11-24', 'version' => 1, 'lines' => [$allocationId => ['quantity' => '3']],
        ])->assertRedirect(route('shipments.show', $shipment));

        $detailId = $shipment->details()->value('id');
        $this->get(route('shipments.confirmation.create', $shipment))->assertOk()->assertSee('出荷日');

        // 指示数より多い確定数は入力エラー。
        $this->post(route('shipments.confirmation.store', $shipment), [
            'shipment_date' => '2026-11-24', 'version' => 2, 'lines' => [$detailId => ['quantity' => '4']],
        ])->assertSessionHasErrors("lines.{$detailId}.quantity");

        $this->post(route('shipments.confirmation.store', $shipment), [
            'shipment_date' => '2026-11-24', 'version' => 2, 'lines' => [$detailId => ['quantity' => '3']],
        ])->assertSessionHas('status', sprintf('出荷 %s を確定しました。', $shipment->shipment_no));

        $this->assertSame(ShipmentStatus::Shipped, $shipment->refresh()->status);
        $this->get(route('shipments.show', $shipment))->assertOk()->assertSee('出荷確定を取り消す')->assertSee('返品した数');

        $this->post(route('shipments.confirmation-cancellation.store', $shipment), ['version' => $shipment->version])
            ->assertSessionHas('status');
        $this->assertSame(ShipmentStatus::Instructed, $shipment->refresh()->status);

        $this->delete(route('shipments.destroy', $shipment), ['version' => $shipment->version])
            ->assertRedirect(route('orders.show', $order));
        $this->assertSoftDeleted('shipments', ['id' => $shipment->id]);
        $this->get(route('shipments.show', $shipment))->assertNotFound();
        $this->assertSame(OrderStatus::Confirmed, Order::find($order->id)->status);
    }

    // 指示できる数の超過・量り売りでない小数・期限切れのロットは、上部の帯ではなくその行の赤い文字で返す（確定・打ち切り・返品と同じ）
    public function test_instruction_errors_are_returned_on_the_line(): void
    {
        $water = $this->makeProduct('P0002', 'ミネラルウォーター', lotManaged: true, expiryRequired: true);
        $lot = $this->makeLot($water, 'W1', '2026-11-30');
        $this->receiveStock($this->warehouse, $this->paper, null, '10');
        $this->receiveStock($this->warehouse, $water, $lot, '5');
        $order = $this->makeOrder([[$this->paper, $this->warehouse, '5'], [$water, $this->warehouse, '3']]);
        app(OrderAllocator::class)->allocate($order, 1);
        $order->refresh();
        $paperId = InventoryAllocation::query()->whereHas('orderDetail', fn ($q) => $q->where('product_id', $this->paper->id))->value('id');
        $waterId = InventoryAllocation::query()->whereHas('orderDetail', fn ($q) => $q->where('product_id', $water->id))->value('id');
        $form = route('orders.shipments.create', [$order, 'warehouse_id' => $this->warehouse->id]);
        $send = fn (array $lines) => $this->from($form)->post(route('orders.shipments.store', $order), [
            'warehouse_id' => $this->warehouse->id, 'planned_shipment_date' => '2026-12-01', 'version' => $order->version, 'lines' => $lines,
        ]);

        $send([$paperId => ['quantity' => '6'], $waterId => ['quantity' => '3']])
            ->assertRedirect($form)
            ->assertSessionHasErrors(["lines.{$paperId}.quantity" => '指示数が、指示できる数（5）を超えています。'])
            ->assertSessionDoesntHaveErrors(["lines.{$waterId}.quantity"])
            ->assertSessionMissing('error');
        $send([$paperId => ['quantity' => '2.5']])
            ->assertSessionHasErrors(["lines.{$paperId}.quantity" => '量り売りでない商品は整数で入力してください。']);

        // 引当のあとにロットの期限が切れた。
        Carbon::setTestNow('2026-12-01 10:00:00');
        $send([$paperId => ['quantity' => '5'], $waterId => ['quantity' => '1']])
            ->assertSessionHasErrors(["lines.{$waterId}.quantity" => 'ミネラルウォーターのロット W1 は期限切れのため出荷できません。出荷指示を取り消し、引当を解除して引き当て直してください。'])
            ->assertSessionDoesntHaveErrors(["lines.{$paperId}.quantity"]);
        $this->assertSame(0, Shipment::count());

        // 修正でも同じ（指示できる数＝指示していない分＋この出荷の指示数）。
        $send([$paperId => ['quantity' => '3']])->assertRedirect();
        $shipment = Shipment::query()->firstOrFail();
        $this->from(route('shipments.edit', $shipment))->put(route('shipments.update', $shipment), [
            'planned_shipment_date' => '2026-12-01', 'version' => $shipment->version, 'lines' => [$paperId => ['quantity' => '6']],
        ])->assertRedirect(route('shipments.edit', $shipment))
            ->assertSessionHasErrors(["lines.{$paperId}.quantity" => '指示数が、指示できる数（5）を超えています。']);
        $this->assertSame('3.00', (string) $shipment->details()->value('instructed_quantity'));
    }

    public function test_confirm_requires_permission(): void
    {
        $viewer = \App\Models\User::withoutEvents(fn () => \App\Models\User::factory()->create(['company_id' => $this->companyId]));
        $this->grantPermissions($viewer, [PermissionCode::ShipmentView, PermissionCode::ShipmentInstruct]);

        $this->receiveStock($this->warehouse, $this->paper, null, '10');
        $order = $this->makeOrder([[$this->paper, $this->warehouse, '5']]);
        app(OrderAllocator::class)->allocate($order, 1);
        $order->refresh();
        $this->post(route('orders.shipments.store', $order), [
            'warehouse_id' => $this->warehouse->id, 'planned_shipment_date' => '2026-11-25', 'version' => $order->version,
            'lines' => [InventoryAllocation::query()->value('id') => ['quantity' => '5']],
        ]);
        $shipment = Shipment::query()->firstOrFail();

        $this->actingAs($viewer)->get(route('shipments.show', $shipment))->assertOk()->assertDontSee('出荷確定</a>', false);
        $this->actingAs($viewer)->get(route('shipments.confirmation.create', $shipment))->assertForbidden();
    }
}
