<?php

namespace Tests\Browser\Concerns;

use App\Enums\RoundingMethod;
use App\Enums\TaxCategory;
use App\Services\AmountCalculator;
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
 */
trait QuotationOrderVerificationData
{
    protected int $adminId;

    protected int $staffId;

    /** @var array<string, int> コード => ID（得意先・商品・納品先・倉庫・拠点・会社） */
    protected array $ids = [];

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

    protected function insertCustomer(string $code, string $name, ?string $creditLimit = null, ?int $defaultWarehouseId = null): int
    {
        return DB::table('customers')->insertGetId([
            'company_id' => 1, 'code' => $code, 'name' => $name, 'rounding_method' => RoundingMethod::Round->value,
            'credit_limit' => $creditLimit, 'default_warehouse_id' => $defaultWarehouseId, 'is_group_company' => false, 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    protected function insertDeliveryAddress(int $customerId, string $name, bool $isDefault): int
    {
        return DB::table('customer_delivery_addresses')->insertGetId([
            'customer_id' => $customerId, 'name' => $name, 'address' => '東京都テスト区1-1-1', 'is_default' => $isDefault,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * 商品と、全得意先共通の価格（明細で商品を選んだときに単価が入るようにするため）を作る。
     */
    protected function insertProduct(string $code, string $name, TaxCategory $tax, string $unit, ?string $price = null): int
    {
        $productId = DB::table('products')->insertGetId([
            'company_id' => 1, 'code' => $code, 'name' => $name, 'unit' => $unit, 'tax_category' => $tax->value,
            'is_sold_by_weight' => false, 'is_lot_managed' => false, 'expiry_required' => false, 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        if ($price !== null) {
            DB::table('prices')->insert([
                'company_id' => 1, 'customer_id' => null, 'product_id' => $productId, 'unit_price' => $price,
                'valid_from' => '2026-01-01', 'valid_to' => null, 'priority' => 0,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $productId;
    }

    // ───────────── 伝票の用意（画面を通さず DB へ直接） ─────────────

    /**
     * 見積を用意する。$lines は [商品コード, 数量] の並び。番号は「ZZQ3」で始め、正規の採番（Q＋年月＋連番）と混ぜない。
     *
     * @param  array<int, array{0: string, 1: string}>  $lines
     */
    protected function insertQuotation(string $number, string $customerCode, int $status, array $lines): int
    {
        [$amounts, $details] = $this->calculateLines($lines);
        $presented = $status === 1 ? [] : ['presented_date' => now()->toDateString(), 'revision_no' => 1];

        $id = DB::table('quotations')->insertGetId(array_merge([
            'company_id' => 1, 'quotation_no' => $number, 'customer_id' => $this->ids[$customerCode], 'staff_id' => $this->staffId,
            'quotation_date' => now()->toDateString(), 'valid_until' => now()->addDays(30)->toDateString(), 'status' => $status,
            'subtotal_amount' => $amounts['subtotal'], 'tax_amount' => $amounts['tax'], 'total_amount' => $amounts['total'],
            'revision_no' => 0, 'version' => 1, 'created_at' => now(), 'updated_at' => now(),
        ], $presented));

        $this->insertDetails('quotation_details', 'quotation_id', $id, $details);

        return $id;
    }

    /**
     * 受注を用意する。$statuses は履歴として積む遷移先の並び（[1, 2] なら 空→作成中→受注確定）。番号は「ZZSO3」で始める。
     *
     * @param  array<int, int>  $statuses
     * @param  array<int, array{0: string, 1: string}>  $lines
     */
    protected function insertOrder(string $number, string $customerCode, array $statuses, array $lines, ?int $warehouseId = null): int
    {
        [$amounts, $details] = $this->calculateLines($lines);

        // 004b：既定の出荷倉庫と区分1の行の出荷倉庫（渡さなければ空。引当状況・出荷状況は列の既定値＝未引当・未出荷）。
        $details = array_map(fn (array $detail) => $detail + ['warehouse_id' => $warehouseId], $details);

        $id = DB::table('orders')->insertGetId([
            'company_id' => 1, 'order_no' => $number, 'customer_id' => $this->ids[$customerCode], 'staff_id' => $this->staffId,
            'warehouse_id' => $warehouseId,
            'order_date' => now()->toDateString(), 'delivery_date' => now()->addDays(14)->toDateString(), 'status' => end($statuses),
            'subtotal_amount' => $amounts['subtotal'], 'tax_amount' => $amounts['tax'], 'total_amount' => $amounts['total'],
            'version' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->insertDetails('order_details', 'order_id', $id, $details);

        $from = null;

        foreach (array_values($statuses) as $offset => $to) {
            DB::table('order_status_histories')->insert([
                'order_id' => $id, 'from_status' => $from, 'to_status' => $to, 'changed_by' => $this->adminId,
                'changed_at' => now()->subMinutes(count($statuses) - $offset),
            ]);
            $from = $to;
        }

        return $id;
    }

    /**
     * 商品行の値を商品マスタ・共通価格から組み立て、本物の金額計算クラスで金額を計算する（画面から登録した場合と同じ値にするため）。
     *
     * @param  array<int, array{0: string, 1: string}>  $lines
     * @return array{0: array<string, mixed>, 1: array<int, array<string, mixed>>}
     */
    private function calculateLines(array $lines): array
    {
        $details = [];

        foreach ($lines as [$code, $quantity]) {
            $product = DB::table('products')->where('id', $this->ids[$code])->first();
            $tax = TaxCategory::from((int) $product->tax_category);
            $details[] = [
                'detail_type' => 1, 'product_id' => $product->id, 'product_name' => $product->name, 'unit' => $product->unit,
                'quantity' => $quantity,
                'unit_price' => (string) DB::table('prices')->where('product_id', $product->id)->whereNull('customer_id')->value('unit_price'),
                'discount_amount' => '0', 'tax_category' => $tax->value, 'tax_rate' => $tax->rateAsString(),
            ];
        }

        $amounts = app(AmountCalculator::class)->calculate($details, RoundingMethod::Round);

        foreach ($details as $key => $detail) {
            $details[$key]['amount'] = $amounts['lines'][$key];
        }

        return [$amounts, $details];
    }

    /**
     * @param  array<int, array<string, mixed>>  $details
     */
    private function insertDetails(string $table, string $foreignKey, int $headerId, array $details): void
    {
        foreach (array_values($details) as $index => $detail) {
            DB::table($table)->insert(array_merge($detail, [
                $foreignKey => $headerId, 'line_no' => $index + 1, 'created_at' => now(), 'updated_at' => now(),
            ]));
        }
    }
}
