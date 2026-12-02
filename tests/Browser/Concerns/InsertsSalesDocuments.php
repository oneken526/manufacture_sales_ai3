<?php

namespace Tests\Browser\Concerns;

use App\Enums\RoundingMethod;
use App\Enums\TaxCategory;
use App\Services\AmountCalculator;
use Illuminate\Support\Facades\DB;

/**
 * Dusk の検証用のマスタ（得意先・納品先・商品と共通価格）と、見積・受注を DB へ直接用意する（画面を通さない）。
 *
 * 003 の QuotationOrderVerificationData に書いていたものを、004b の Dusk（FulfillmentVerificationData）でも使うため
 * 2026-11-29 に切り出した。コード・番号の付け方（ZZC3xx・ZZSO3… など）は呼ぶ側が決める。
 * 使う側は $ids（コード => ID）・$staffId（担当者）・$adminId（履歴の操作者）を入れておく。
 * $adminId は PreparesStockMovements にも同じ形で宣言してあり、両方を使うクラスでも1つのプロパティになる。
 */
trait InsertsSalesDocuments
{
    protected int $adminId;

    protected int $staffId;

    /** @var array<string, int> コード => ID（得意先・商品・納品先・倉庫・拠点・会社など） */
    protected array $ids = [];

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
     * $attributes でロット管理・量り売りなどの列を上書きする。
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function insertProduct(string $code, string $name, TaxCategory $tax, string $unit, ?string $price = null, array $attributes = []): int
    {
        $productId = DB::table('products')->insertGetId(array_merge([
            'company_id' => 1, 'code' => $code, 'name' => $name, 'unit' => $unit, 'tax_category' => $tax->value,
            'is_sold_by_weight' => false, 'is_lot_managed' => false, 'expiry_required' => false, 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ], $attributes));

        if ($price !== null) {
            DB::table('prices')->insert([
                'company_id' => 1, 'customer_id' => null, 'product_id' => $productId, 'unit_price' => $price,
                'valid_from' => '2026-01-01', 'valid_to' => null, 'priority' => 0,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $productId;
    }

    /**
     * 見積を用意する。$lines は [商品コード, 数量] の並び。番号は「ZZQ」で始め、正規の採番（Q＋年月＋連番）と混ぜない。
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
     * 受注を用意する。$statuses は履歴として積む遷移先の並び（[1, 2] なら 空→作成中→受注確定）。番号は「ZZSO」で始める。
     *
     * $lines は [商品コード, 数量] または [商品コード, 数量, その行の出荷倉庫のID]（3つ目を書かなければ $warehouseId）。
     * $attributes で受注のヘッダの列（納期・受注日など）を上書きする。
     *
     * @param  array<int, int>  $statuses
     * @param  array<int, array{0: string, 1: string, 2?: int|null}>  $lines
     * @param  array<string, mixed>  $attributes
     */
    protected function insertOrder(string $number, string $customerCode, array $statuses, array $lines, ?int $warehouseId = null, array $attributes = []): int
    {
        [$amounts, $details] = $this->calculateLines($lines);

        // 004b：既定の出荷倉庫と区分1の行の出荷倉庫（渡さなければ空。引当状況・出荷状況は列の既定値＝未引当・未出荷）。
        foreach (array_values($lines) as $index => $line) {
            $details[$index]['warehouse_id'] = array_key_exists(2, $line) ? $line[2] : $warehouseId;
        }

        $id = DB::table('orders')->insertGetId(array_merge([
            'company_id' => 1, 'order_no' => $number, 'customer_id' => $this->ids[$customerCode], 'staff_id' => $this->staffId,
            'warehouse_id' => $warehouseId,
            'order_date' => now()->toDateString(), 'delivery_date' => now()->addDays(14)->toDateString(), 'status' => end($statuses),
            'subtotal_amount' => $amounts['subtotal'], 'tax_amount' => $amounts['tax'], 'total_amount' => $amounts['total'],
            'version' => 1, 'created_at' => now(), 'updated_at' => now(),
        ], $attributes));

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

        foreach ($lines as $line) {
            [$code, $quantity] = $line;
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
