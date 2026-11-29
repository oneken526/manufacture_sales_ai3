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
