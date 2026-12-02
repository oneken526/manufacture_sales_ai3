<?php

namespace Tests\Browser\Concerns;

use App\Enums\RoundingMethod;
use App\Enums\TaxCategory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * 003 の Dusk テストの検証用データ（テストケース一覧「検証データ」。2026-11-22 に Dusk にした7件で使う分だけ）。
 *
 * テストの中で作り、テストの前後で物理削除する（004a の Dusk と同じ形）。003 のパターン定義書の手で使うシーダー
 * （CheckPattern\QuotationOrderPatternSeeder）とコードがぶつからないよう、コードは「ZZ＋種類＋3」で始める
 * （得意先 ZZC3xx・商品 ZZP3xx・倉庫 ZZW3xx・拠点 ZZO3xx・会社 ZZCO3xx、ユーザーのメールは zz-qo3-）。
 * 名称はテストケースの本文のまま（ZZ検証得意先_四捨五入 など）。
 * 見積・受注は、画面から登録したもの・DB へ直接用意したものとも、検証用の得意先にぶら下がるものを消す。
 * マスタ・見積・受注を DB へ直接用意する処理は InsertsSalesDocuments に切り出した（2026-11-29。004b の Dusk と共通）。
 * 004b の B-4（003 A-20 の Dusk）のため、得意先 ZZC302（ZZ検証得意先_切り捨て）を足した。
 */
trait QuotationOrderVerificationData
{
    use InsertsSalesDocuments;

    protected function setUpQuotationOrderVerificationData(): void
    {
        $this->purgeQuotationOrderVerificationData();

        $this->adminId = (int) DB::table('users')->where('email', 'admin@example.com')->value('id');
        $this->staffId = $this->insertUser('staff', 'ZZ検証担当', true);

        // 004b：受注確定には区分1の全行に出荷倉庫が要る（004b design.html S3）。見積から変換した受注を確定する A-1 のため、
        // 検証用の倉庫を得意先の既定の出荷倉庫にする（変換で受注のヘッダ・区分1の行に入る）。
        $this->ids['ZZW301'] = DB::table('warehouses')->insertGetId([
            'company_id' => 1, 'office_id' => null, 'code' => 'ZZW301', 'name' => 'ZZ検証出荷倉庫', 'warehouse_type' => 1,
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->ids['ZZC301'] = $this->insertCustomer('ZZC301', 'ZZ検証得意先_四捨五入', null, $this->ids['ZZW301']);
        $this->ids['ZZC302'] = $this->insertCustomer('ZZC302', 'ZZ検証得意先_切り捨て');
        DB::table('customers')->where('id', $this->ids['ZZC302'])->update(['rounding_method' => RoundingMethod::Floor->value]);
        $this->ids['ZZC304'] = $this->insertCustomer('ZZC304', 'ZZ検証得意先_与信A', '1000.00');
        $this->ids['ZZC306'] = $this->insertCustomer('ZZC306', 'ZZ検証得意先_参照なし');
        $this->ids['ZZC307'] = $this->insertCustomer('ZZC307', 'ZZ検証得意先_参照あり');

        $this->ids['addrA'] = $this->insertDeliveryAddress($this->ids['ZZC301'], 'ZZ検証納品先A', true);
        $this->ids['addrB'] = $this->insertDeliveryAddress($this->ids['ZZC301'], 'ZZ検証納品先B', false);
        $this->ids['addr4'] = $this->insertDeliveryAddress($this->ids['ZZC304'], 'ZZ検証納品先_与信A', true);

        $this->ids['ZZP301'] = $this->insertProduct('ZZP301', 'ZZ検証商品A', TaxCategory::Standard, '個', '333.33');
        $this->ids['ZZP302'] = $this->insertProduct('ZZP302', 'ZZ検証商品B', TaxCategory::Reduced, '袋', '1230.00');
        $this->ids['ZZP303'] = $this->insertProduct('ZZP303', 'ZZ検証商品C', TaxCategory::Standard, '個', '100.00');
        $this->ids['ZZP304'] = $this->insertProduct('ZZP304', 'ZZ検証商品_参照なし', TaxCategory::Standard, '個', '500.00');
        $this->ids['ZZP305'] = $this->insertProduct('ZZP305', 'ZZ検証商品_参照あり', TaxCategory::Standard, '個', '200.00');
    }

    /**
     * 検証用データを履歴ごと物理削除する。開発データには触らない。
     * 外部キーの向きに合わせ、伝票（履歴 → 明細 → ヘッダ）→ マスタの履歴 → マスタの子 → 親 の順に消す。
     */
    protected function purgeQuotationOrderVerificationData(): void
    {
        $none = [0];
        $customerIds = DB::table('customers')->where('code', 'like', 'ZZC3%')->pluck('id')->all() ?: $none;
        $productIds = DB::table('products')->where('code', 'like', 'ZZP3%')->pluck('id')->all() ?: $none;
        $warehouseIds = DB::table('warehouses')->where('code', 'like', 'ZZW3%')->pluck('id')->all() ?: $none;
        $officeIds = DB::table('offices')->where('code', 'like', 'ZZO3%')->pluck('id')->all() ?: $none;
        $companyIds = DB::table('companies')->where('code', 'like', 'ZZCO3%')->pluck('id')->all() ?: $none;
        $userIds = DB::table('users')->where('email', 'like', 'zz-qo3-%')->pluck('id')->all() ?: $none;

        $quotationIds = DB::table('quotations')->whereIn('customer_id', $customerIds)->pluck('id')->all() ?: $none;
        $orderIds = DB::table('orders')
            ->where(fn ($q) => $q->whereIn('customer_id', $customerIds)->orWhereIn('quotation_id', $quotationIds))
            ->pluck('id')->all() ?: $none;

        // 004b：受注にぶら下がる返品 → 出荷 → 引当の行・打ち切りの記録を、外部キーの向きに合わせて先に消す。
        $orderDetailIds = DB::table('order_details')->whereIn('order_id', $orderIds)->pluck('id')->all() ?: $none;
        $shipmentIds = DB::table('shipments')->whereIn('order_id', $orderIds)->pluck('id')->all() ?: $none;
        $returnIds = DB::table('returns')->whereIn('shipment_id', $shipmentIds)->pluck('id')->all() ?: $none;

        DB::table('return_details')->whereIn('return_id', $returnIds)->delete();
        DB::table('returns')->whereIn('id', $returnIds)->delete();
        DB::table('shipment_details')->whereIn('shipment_id', $shipmentIds)->delete();
        DB::table('shipments')->whereIn('id', $shipmentIds)->delete();
        DB::table('inventory_allocations')->whereIn('order_detail_id', $orderDetailIds)->delete();
        DB::table('order_detail_closings')->whereIn('order_detail_id', $orderDetailIds)->delete();
        DB::table('order_status_histories')->whereIn('order_id', $orderIds)->delete();
        DB::table('order_details')->whereIn('order_id', $orderIds)->delete();
        DB::table('orders')->whereIn('id', $orderIds)->delete();
        DB::table('quotation_details')->whereIn('quotation_id', $quotationIds)->delete();
        DB::table('quotations')->whereIn('id', $quotationIds)->delete();

        $priceIds = DB::table('prices')
            ->where(fn ($q) => $q->whereIn('product_id', $productIds)->orWhereIn('customer_id', $customerIds))
            ->pluck('id')->all() ?: $none;
        $addressIds = DB::table('customer_delivery_addresses')->whereIn('customer_id', $customerIds)->pluck('id')->all() ?: $none;
        $inventoryIds = DB::table('inventories')
            ->where(fn ($q) => $q->whereIn('product_id', $productIds)->orWhereIn('warehouse_id', $warehouseIds))
            ->pluck('id')->all() ?: $none;

        DB::table('h_prices')->whereIn('price_id', $priceIds)->delete();
        DB::table('h_customer_delivery_addresses')->whereIn('customer_delivery_address_id', $addressIds)->delete();
        DB::table('h_customers')->whereIn('customer_id', $customerIds)->delete();
        DB::table('h_products')->whereIn('product_id', $productIds)->delete();
        DB::table('h_warehouses')->whereIn('warehouse_id', $warehouseIds)->delete();
        DB::table('h_offices')->whereIn('office_id', $officeIds)->delete();
        DB::table('h_companies')->whereIn('company_id', $companyIds)->delete();
        DB::table('h_user_roles')->whereIn('user_id', $userIds)->delete();
        DB::table('h_users')->whereIn('user_id', $userIds)->delete();

        DB::table('inventory_transactions')->whereIn('inventory_id', $inventoryIds)->delete();
        DB::table('inventories')->whereIn('id', $inventoryIds)->delete();
        DB::table('prices')->whereIn('id', $priceIds)->delete();
        DB::table('customer_delivery_addresses')->whereIn('id', $addressIds)->delete();
        DB::table('customers')->whereIn('id', $customerIds)->delete();
        DB::table('products')->whereIn('id', $productIds)->delete();
        DB::table('warehouses')->whereIn('id', $warehouseIds)->delete();
        DB::table('user_roles')->whereIn('user_id', $userIds)->delete();
        DB::table('users')->whereIn('id', $userIds)->delete();
        DB::table('offices')->whereIn('id', $officeIds)->delete();
        DB::table('companies')->whereIn('id', $companyIds)->delete();
    }

    // ───────────── マスタの用意 ─────────────

    protected function insertUser(string $suffix, string $name, bool $isStaff, ?int $officeId = null): int
    {
        return DB::table('users')->insertGetId([
            'company_id' => 1, 'office_id' => $officeId, 'name' => $name, 'email' => "zz-qo3-{$suffix}@example.com",
            'password' => Hash::make('password'), 'is_active' => true, 'is_staff' => $isStaff,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
