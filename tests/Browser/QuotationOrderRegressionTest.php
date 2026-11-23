<?php

namespace Tests\Browser;

use App\Enums\TaxCategory;
use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use Tests\Browser\Concerns\LogsInAsAdmin;
use Tests\Browser\Concerns\QuotationOrderVerificationData;
use Tests\DuskTestCase;

/**
 * 003 見積・受注管理の Dusk 検証（B群のうち、004a の変更が関わる1件。2026-11-22 ユーザー判断で Dusk にした）。
 *
 * テストケース: docs/spec/003_quotation_order/changes/001_20261004/001_7_dusk_testcase_003_quotation_order.md
 * 「Dusk にしたケース（2026-11-22 追記）」の B-10 と対応する。検証用データはテストの中で作り、前後で物理削除する。
 */
class QuotationOrderRegressionTest extends DuskTestCase
{
    use LogsInAsAdmin, QuotationOrderVerificationData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpQuotationOrderVerificationData();
    }

    protected function tearDown(): void
    {
        $this->purgeQuotationOrderVerificationData();
        parent::tearDown();
    }

    /** B-10: 共通化した削除拒否4箇所（会社・拠点・倉庫・商品）のメッセージが従来どおり表示される */
    public function test_b10_deletion_rejection_messages(): void
    {
        // 会社: 拠点1件だけを持つ（ユーザー0件・倉庫0件）
        $companyId = DB::table('companies')->insertGetId([
            'code' => 'ZZCO399', 'name' => 'ZZ検証削除会社', 'is_group_company' => false, 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('offices')->insert([
            'company_id' => $companyId, 'code' => 'ZZO399', 'name' => 'ZZ検証削除会社の拠点', 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        // 拠点: ユーザー1件・倉庫1件が所属する。倉庫・商品は在庫の行1件でつながる
        $officeId = DB::table('offices')->insertGetId([
            'company_id' => 1, 'code' => 'ZZO398', 'name' => 'ZZ検証削除拠点', 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->insertUser('office', 'ZZ検証削除拠点の所属ユーザー', false, $officeId);
        $warehouseId = DB::table('warehouses')->insertGetId([
            'company_id' => 1, 'office_id' => $officeId, 'code' => 'ZZW399', 'name' => 'ZZ検証削除倉庫', 'warehouse_type' => 1,
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $productId = $this->insertProduct('ZZP399', 'ZZ検証削除商品', TaxCategory::Standard, '個');
        DB::table('inventories')->insert([
            'company_id' => 1, 'product_id' => $productId, 'warehouse_id' => $warehouseId,
            'actual_quantity' => 5, 'allocated_quantity' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->browse(function (Browser $browser) use ($companyId, $officeId, $warehouseId, $productId) {
            $this->login($browser);

            $browser->visit('/companies/'.$companyId)->press('削除')->acceptDialog()
                ->waitForText('この会社には拠点が1件あるため削除できません。');
            $browser->visit('/offices/'.$officeId)->press('削除')->acceptDialog()
                ->waitForText('この拠点にはユーザー1件・倉庫1件が紐づいているため削除できません。所属を変更してから削除してください。');
            $browser->visit('/warehouses/'.$warehouseId)->press('削除')->acceptDialog()
                ->waitForText('この倉庫には在庫レコードが1件あるため削除できません。使わなくなった倉庫は削除ではなく「無効にする」を使ってください。');
            $browser->visit('/products/'.$productId)->press('削除')->acceptDialog()
                ->waitForText('この商品には在庫レコードが1件あるため削除できません。販売を終了する場合は削除ではなく「無効にする」を使ってください。');

            foreach (['companies' => $companyId, 'offices' => $officeId, 'warehouses' => $warehouseId, 'products' => $productId] as $table => $id) {
                $this->assertNull(DB::table($table)->where('id', $id)->value('deleted_at'), $table);
            }
        });
    }
}
