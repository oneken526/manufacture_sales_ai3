<?php

namespace Tests\Feature\Fulfillment;

use App\Enums\PermissionCode;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\Warehouse;
use App\Services\Fulfillment\OrderAllocator;
use App\Services\Fulfillment\ShipmentConfirmer;
use App\Services\Fulfillment\ShipmentInstructor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Feature\Fulfillment\Concerns\CreatesFulfillmentFixtures;
use Tests\TestCase;

/**
 * 在庫の画面の追加（有効在庫マイナス・引当中の受注・ロット詳細の出荷先）と、倉庫の参照制限（004b coding_plan フェーズ8）。
 */
class InventoryScreensAndReferencesTest extends TestCase
{
    use CreatesFulfillmentFixtures, RefreshDatabase;

    private Warehouse $warehouse;

    private Product $water;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-24 10:00:00');

        $this->setUpCompanyAndUser([
            PermissionCode::InventoryView, PermissionCode::OrderView, PermissionCode::ShipmentView,
            PermissionCode::WarehouseView, PermissionCode::WarehouseDelete,
        ]);
        $this->warehouse = $this->makeWarehouse('WH0001', '本社倉庫');
        $this->customer = $this->makeCustomer('C0001', $this->warehouse);
        $this->water = $this->makeProduct('P0002', 'ミネラルウォーター', lotManaged: true);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_negative_stock_band_allocations_and_lot_shipments(): void
    {
        $lot = $this->makeLot($this->water, 'W1', '2027-03-31');
        $this->receiveStock($this->warehouse, $this->water, $lot, '10');
        $order = $this->makeOrder([[$this->water, $this->warehouse, '8']]);
        app(OrderAllocator::class)->allocate($order, 1);

        app(ShipmentInstructor::class)->bulkCreate([$order->id], $this->warehouse->id, '2026-11-24', $this->user->id);
        $shipment = Shipment::query()->firstOrFail();
        app(ShipmentConfirmer::class)->confirm($shipment, $shipment->details()->get()->mapWithKeys(fn ($d) => [$d->id => ['quantity' => '3']])->all(), '2026-11-24', $shipment->version, $this->user->id);

        // 棚卸で実在庫が引当を下回った状態（実在庫 7・引当 5 → 実在庫 2）にする（テストの準備だけ）。
        $inventory = $this->stockOf($this->warehouse, $this->water, $lot);
        $inventory->actual_quantity = '2.00';
        $inventory->save();

        $this->get(route('inventories.index', ['stock' => 'negative']))->assertOk()->assertSee('W1');
        $this->get(route('inventories.index', ['stock' => 'in_stock']))->assertOk()->assertDontSee('W1</a>', false);
        $this->get(route('inventories.show', $inventory))->assertOk()
            ->assertSee('引当が実在庫を 3.00 個 超えています。')
            ->assertSee('引当中の受注')
            ->assertSee($order->order_no)
            ->assertSee('出荷による引当の消し込み')
            ->assertSee($shipment->shipment_no);
        $this->get(route('lots.show', $lot))->assertOk()->assertSee('出荷先')->assertSee($shipment->shipment_no);
    }

    public function test_warehouse_referenced_by_shipments_and_orders_cannot_be_deleted_and_customer_default_is_cleared(): void
    {
        $other = $this->makeWarehouse('WH0002', '大阪倉庫');
        $this->customer->default_warehouse_id = $other->id;
        $this->customer->save();
        $paper = $this->makeProduct('P0001', 'コピー用紙');
        $this->makeOrder([[$paper, $this->warehouse, '1']]);

        $this->delete(route('warehouses.destroy', $this->warehouse))
            ->assertSessionHas('error', 'この倉庫には受注明細の出荷倉庫が1件あるため削除できません。使わなくなった倉庫は削除ではなく「無効にする」を使ってください。');

        // 得意先の既定の出荷倉庫は削除の拒否に数えず、倉庫を削除したら空にする。
        $this->delete(route('warehouses.destroy', $other))->assertSessionHas('status');
        $this->assertNull($this->customer->refresh()->default_warehouse_id);
        $this->assertSoftDeleted('warehouses', ['id' => $other->id]);
    }
}
