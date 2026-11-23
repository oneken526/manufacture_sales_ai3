<?php

namespace App\Http\Requests\InventoryReceipt;

use App\Enums\PermissionCode;
use App\Enums\ReceiptType;
use App\Enums\WarehouseType;
use App\Http\Requests\Concerns\ValidatesNewLotInput;
use App\Http\Requests\Concerns\ValidatesStockDetails;
use App\Models\Product;
use App\Models\Warehouse;
use App\Services\Inventory\LotResolver;
use App\Services\Inventory\StocktakeCutoff;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * 入庫の登録（004a design_receipt.html「入庫の登録」）。
 *
 * 明細の共通の規則は ValidatesStockDetails。入庫だけの規則（ロット番号の書式、期限の必須、
 * 登録済みのロットとの期限・製造日の食い違い）はここに置く。
 */
class StoreInventoryReceiptRequest extends FormRequest
{
    use ValidatesNewLotInput, ValidatesStockDetails;

    public function authorize(): bool
    {
        return (bool) $this->user()?->can(PermissionCode::InventoryUpdate->value);
    }

    /**
     * ロット番号の前後の空白を取り除き、空欄の任意項目は null にする。
     */
    protected function prepareForValidation(): void
    {
        if ($this->input('note') === '') {
            $this->merge(['note' => null]);
        }

        $details = $this->input('details');

        if (! is_array($details)) {
            return;
        }

        foreach ($details as $index => $row) {
            if (is_array($row)) {
                $details[$index] = self::normalizeNewLotInput($row);
            }
        }

        $this->merge(['details' => $details]);
    }

    /**
     * 選べる倉庫：自社の有効な通常の倉庫（不良品の倉庫には入庫しない。design.html S6）。
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Warehouse>
     */
    public static function selectableWarehouses()
    {
        return Warehouse::query()->where('is_active', true)->where('warehouse_type', WarehouseType::Normal->value)->orderBy('code')->get();
    }

    /**
     * 選べる商品：自社の有効な商品。
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Product>
     */
    public static function selectableProducts()
    {
        return Product::query()->where('is_active', true)->orderBy('code')->get();
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return array_merge([
            'receipt_date' => '入庫日',
            'warehouse_id' => '倉庫',
            'receipt_type' => '区分',
            'note' => '備考',
            'details.*.lot_no' => 'ロット番号',
            'details.*.expiry_date' => '賞味期限',
            'details.*.manufactured_date' => '製造日',
        ], $this->stockDetailAttributes());
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return array_merge([
            'receipt_date.before_or_equal' => '入庫日は今日以前の日付にしてください。',
            'details.*.lot_no.regex' => 'ロット番号は半角の英数字と - _ / . で入力してください。',
            'details.*.manufactured_date.before_or_equal' => '製造日は今日以前の日付にしてください。',
        ], $this->stockDetailMessages());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_merge([
            'receipt_date' => ['required', 'date', 'before_or_equal:today'],
            'warehouse_id' => ['required', 'integer', Rule::in(self::selectableWarehouses()->pluck('id')->all())],
            'receipt_type' => ['required', 'integer', Rule::in(ReceiptType::values())],
            'note' => ['nullable', 'string', 'max:500'],
            // ロット管理する商品の行だけが送る（しない商品の行は画面で無効にして送らない。送られても保存では使わない）。
            'details.*.lot_no' => ['nullable', 'string', 'max:'.LotResolver::LOT_NO_MAX_LENGTH, 'regex:'.LotResolver::LOT_NO_PATTERN],
            'details.*.expiry_date' => ['nullable', 'date'],
            'details.*.manufactured_date' => ['nullable', 'date', 'before_or_equal:today'],
        ], $this->stockDetailRules(self::selectableProducts()->pluck('id')->all()));
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                // ロット管理しない商品は ''、ロット番号が空の行は null（自動で別のロットになるため重複にしない）。
                $this->validateStockDetailRows($validator, function (array $row, Product $product): ?string {
                    if (! $product->is_lot_managed) {
                        return '';
                    }

                    $lotNo = $row['lot_no'] ?? null;

                    // ロット番号は大文字・小文字を区別せずに比べる。DB の照合順序（utf8mb4_unicode_ci）は区別しないため、
                    // 「abc」と「ABC」の2行を通すと同じロットに決まり、在庫を動かす処理で同じ在庫の行が2回になる（2026-11-23）。
                    return is_string($lotNo) && $lotNo !== '' ? strtolower($lotNo) : null;
                });

                $this->validateLots($validator);
                $this->validateCutoff($validator);
            },
        ];
    }

    /**
     * ロットの規則（design.html S5。ValidatesNewLotInput。棚卸で足した行と同じ規則）。
     */
    private function validateLots(Validator $validator): void
    {
        $products = $this->stockDetailProducts();

        foreach ((array) $this->input('details', []) as $index => $row) {
            $product = is_array($row) ? $products->get((int) ($row['product_id'] ?? 0)) : null;

            if ($product !== null && $product->is_lot_managed) {
                $this->validateNewLotRow($validator, "details.{$index}", $row, $product);
            }
        }
    }

    /**
     * 入庫日は、その倉庫で最後に確定した棚卸の棚卸日以降（design.html S7）。
     */
    private function validateCutoff(Validator $validator): void
    {
        if ($validator->errors()->hasAny(['receipt_date', 'warehouse_id'])) {
            return;
        }

        $warehouse = Warehouse::query()->find($this->input('warehouse_id'));
        $error = $warehouse === null ? null : StocktakeCutoff::dateError($warehouse, (string) $this->input('receipt_date'));

        if ($error !== null) {
            $validator->errors()->add('receipt_date', $error);
        }
    }
}
