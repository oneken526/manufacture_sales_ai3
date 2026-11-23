<?php

namespace Tests\Browser;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use Tests\Browser\Concerns\InventoryVerificationData;
use Tests\Browser\Concerns\LogsInAsAdmin;
use Tests\DuskTestCase;

/**
 * 004a 在庫管理の Dusk 検証（B群：修正前から動作が変わっていないことの確認）。
 *
 * テストケース: docs/spec/004a_inventory_management/changes/001_20261116/001_7_dusk_testcase_004a_inventory_management.md
 * B-1〜B-3 と1対1で対応する（B-4〜B-6 は既存の Dusk テスト一式）。検証用データは ZZ の接頭辞で作り、前後で物理削除する。
 */
class InventoryManagementRegressionTest extends DuskTestCase
{
    use InventoryVerificationData, LogsInAsAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpInventoryVerificationData();
    }

    protected function tearDown(): void
    {
        $this->purgeInventoryVerificationData();
        parent::tearDown();
    }

    /** B-1: 商品マスタの登録・編集・削除が従来どおり動く */
    public function test_b1_product_crud_still_works(): void
    {
        $this->browse(function (Browser $browser) {
            $this->login($browser);

            $browser->visit('/products/create')
                ->type('code', 'ZZP490')->type('name', 'ZZ検証商品_従来')->type('spec', 'A4')->type('unit', '箱')
                ->type('standard_price', '1200')->select('tax_category', '1')->type('category', 'ZZ検証分類')
                ->check('is_sold_by_weight')
                ->press('保存する')->waitForText('商品を登録しました。')
                ->assertSee('ZZ検証商品_従来')->assertSee('しない');

            $productId = (int) DB::table('products')->where('code', 'ZZP490')->value('id');
            $row = DB::table('products')->where('id', $productId)->first();
            $this->assertSame([0, 0, null, 1], [(int) $row->is_lot_managed, (int) $row->expiry_required, $row->expiry_warning_days, (int) $row->is_sold_by_weight]);

            $browser->visit('/products/'.$productId.'/edit')->type('name', 'ZZ検証商品_従来2')->check('is_inactive')
                ->press('保存する')->waitForText('商品を更新しました。')->assertSee('ZZ検証商品_従来2')->assertSee('販売終了');

            $browser->press('削除')->acceptDialog()->waitForText('商品を削除しました。');
            $this->assertNotNull(DB::table('products')->where('id', $productId)->value('deleted_at'));
            $this->assertSame([1, 2, 3], DB::table('h_products')->where('product_id', $productId)->orderBy('id')->pluck('action')->map(fn ($v) => (int) $v)->all());

            // 見積・受注から参照される商品の削除は 003 の文のまま（開発データの商品）。
            $referenced = DB::table('quotation_details')->whereNotNull('product_id')->value('product_id');
            if ($referenced !== null) {
                $browser->visit('/products/'.$referenced)->press('削除')->acceptDialog()
                    ->waitForText('販売を終了する場合は削除ではなく「無効にする」を使ってください。');
                $this->assertNull(DB::table('products')->where('id', $referenced)->value('deleted_at'));
            }
        });
    }

    /** B-2: 倉庫マスタの登録・編集・削除・無効化が従来どおり動く */
    public function test_b2_warehouse_crud_still_works(): void
    {
        $this->prepareReceipt('ZZW401', [['ZZP402', '1']]);

        $this->browse(function (Browser $browser) {
            $this->login($browser);

            $browser->visit('/warehouses/create')
                ->assertRadioSelected('warehouse_type', '1')
                ->type('code', 'ZZW490')->type('name', 'ZZ検証倉庫_従来')
                ->press('保存する')->waitForText('倉庫を登録しました。')->assertSee('通常');

            $warehouseId = (int) DB::table('warehouses')->where('code', 'ZZW490')->value('id');
            $this->assertSame(1, (int) DB::table('warehouses')->where('id', $warehouseId)->value('warehouse_type'));

            $browser->visit('/warehouses/'.$warehouseId.'/edit')->type('name', 'ZZ検証倉庫_従来2')
                ->press('保存する')->waitForText('倉庫を更新しました。')->assertSee('ZZ検証倉庫_従来2');
            $browser->press('削除')->acceptDialog()->waitForText('倉庫を削除しました。');
            $this->assertNotNull(DB::table('warehouses')->where('id', $warehouseId)->value('deleted_at'));

            // 残存在庫がある倉庫の無効化は従来どおり拒否される。
            $browser->visit('/warehouses/'.$this->warehouses['ZZW401']->id.'/edit')->check('is_inactive')->press('保存する')
                ->waitForText('この倉庫には残存在庫があるため無効にできません。在庫を移動または出庫してから操作してください。');
            $this->assertSame(1, (int) DB::table('warehouses')->where('id', $this->warehouses['ZZW401']->id)->value('is_active'));
        });
    }

    /** B-3: 在庫一覧の従来の検索条件が従来どおり動く（開発データを参照するだけ） */
    public function test_b3_inventory_index_conventional_filters(): void
    {
        $product = DB::table('products')->where('code', 'P0001')->first();
        $warehouse = DB::table('warehouses')->where('code', 'WH0002')->first();

        if ($product === null || $warehouse === null) {
            $this->markTestSkipped('開発データ（P0001・WH0002）が無い。');
        }

        $this->browse(function (Browser $browser) use ($product, $warehouse) {
            $this->login($browser);
            $countRows = "return document.querySelectorAll('table tbody tr').length;";

            $browser->visit('/inventories?reset=1');
            $browser->visit('/inventories?product_id='.$product->id)->assertSeeIn('table', $product->name);
            $this->assertSame(
                DB::table('inventories')->whereNull('deleted_at')->where('product_id', $product->id)->where('actual_quantity', '!=', 0)->count(),
                $browser->script($countRows)[0]
            );

            $browser->visit('/inventories?warehouse_id='.$warehouse->id)->assertSeeIn('table', $warehouse->name);
            $this->assertSame(
                DB::table('inventories')->whereNull('deleted_at')->where('warehouse_id', $warehouse->id)->where('actual_quantity', '!=', 0)->count(),
                $browser->script($countRows)[0]
            );

            $browser->visit('/inventories?stock=in_stock&hide_zero=')->assertSeeIn('table', $product->name);
            $browser->visit('/inventories?stock=out_of_stock&hide_zero=&warehouse_id='.$this->warehouses['ZZW406']->id)
                ->assertSeeIn('table', '該当する在庫がありません。');
            $browser->visit('/inventories?stock=out_of_stock&hide_zero=')->assertSeeIn('table', 'クリアファイル');
        });
    }
}
