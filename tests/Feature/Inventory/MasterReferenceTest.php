<?php

namespace Tests\Feature\Inventory;

use App\Enums\PermissionCode;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\Warehouse;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Feature\Inventory\Concerns\CreatesInventoryFixtures;
use Tests\TestCase;

/**
 * 倉庫・商品の参照制限（004a design.html S9、coding_plan フェーズ7）。
 * 伝票から参照されていれば削除を拒否して「無効にする」へ案内し、コードを変えられない。在庫の行だけでも削除を拒否する。
 */
class MasterReferenceTest extends TestCase
{
    use CreatesInventoryFixtures, RefreshDatabase;

    private Warehouse $warehouse;

    private Product $paper;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-11-16 10:00:00');
        Carbon::setTestNow('2026-11-16 10:00:00');

        $this->setUpCompanyAndUser([
            PermissionCode::InventoryUpdate, PermissionCode::WarehouseUpdate, PermissionCode::WarehouseDelete,
            PermissionCode::ProductUpdate, PermissionCode::ProductDelete,
        ]);
        $this->warehouse = $this->makeWarehouse('WH0001', '本社倉庫');
        $this->paper = $this->makeProduct('P0003', 'コピー用紙');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_documents_block_deletion_and_code_changes(): void
    {
        $this->post(route('inventory-receipts.store'), [
            'receipt_date' => '2026-11-16', 'warehouse_id' => $this->warehouse->id, 'receipt_type' => 1,
            'details' => [['product_id' => $this->paper->id, 'quantity' => '1']],
        ])->assertSessionHasNoErrors();

        // 伝票の参照が先に出る（在庫の行の案内と重ならない）。件数が0の種類は並べない（1種類だけ残れば1種類の形）。
        $this->delete(route('warehouses.destroy', $this->warehouse))
            ->assertSessionHas('error', 'この倉庫には入庫が1件あるため削除できません。使わなくなった倉庫は削除ではなく「無効にする」を使ってください。');
        $this->delete(route('products.destroy', $this->paper))
            ->assertSessionHas('error', 'この商品には入庫明細が1件あるため削除できません。販売を終了する場合は削除ではなく「無効にする」を使ってください。');

        $this->put(route('warehouses.update', $this->warehouse), ['code' => 'WH0099', 'name' => '本社倉庫', 'warehouse_type' => 1])
            ->assertSessionHasErrors(['code' => '伝票（入庫・在庫調整・移動・棚卸・受注・出荷・返品）から参照されているため、倉庫コードは変更できません。']);
        $this->put(route('products.update', $this->paper), [
            'code' => 'P0099', 'name' => 'コピー用紙', 'unit' => '個', 'tax_category' => 1,
        ])->assertSessionHasErrors(['code' => '伝票（見積・受注・入庫・在庫調整・移動・棚卸）から参照されているため、商品コードは変更できません。']);

        $this->assertNull($this->warehouse->refresh()->deleted_at);
        $this->assertNull($this->paper->refresh()->deleted_at);
    }

    public function test_inventory_rows_alone_block_deletion_with_the_same_guidance(): void
    {
        // 002 で削除された在庫の行（数0）も数える（在庫の行は消さない。004a D12）。
        $inventory = new Inventory;
        $inventory->forceFill([
            'company_id' => $this->companyId, 'product_id' => $this->paper->id, 'warehouse_id' => $this->warehouse->id,
            'actual_quantity' => '0.00', 'allocated_quantity' => '0.00',
        ])->save();
        $inventory->delete();

        $this->delete(route('warehouses.destroy', $this->warehouse))
            ->assertSessionHas('error', 'この倉庫には在庫レコードが1件あるため削除できません。使わなくなった倉庫は削除ではなく「無効にする」を使ってください。');
        $this->delete(route('products.destroy', $this->paper))
            ->assertSessionHas('error', 'この商品には在庫レコードが1件あるため削除できません。販売を終了する場合は削除ではなく「無効にする」を使ってください。');

        // 伝票の参照が無ければコードは変えられる。
        $this->put(route('warehouses.update', $this->warehouse), ['code' => 'WH0099', 'name' => '本社倉庫', 'warehouse_type' => 1])
            ->assertSessionHasNoErrors();
        $this->assertSame('WH0099', $this->warehouse->refresh()->code);
    }
}
