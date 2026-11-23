<?php

namespace App\Http\Requests\InventoryAdjustment;

use App\Enums\AdjustmentReason;
use App\Enums\PermissionCode;
use App\Http\Requests\Concerns\ValidatesStockDetails;
use App\Models\Product;
use App\Models\Warehouse;
use App\Services\Inventory\AdjustmentRecorder;
use App\Services\Inventory\StocktakeCutoff;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * 在庫調整の登録（004a design_adjustment.html「在庫調整の登録」）。
 *
 * 明細の共通の規則は ValidatesStockDetails。理由ごとの増減の可否・「その他」の備考の必須は AdjustmentReason の判定を使う。
 * 減らせる数（有効在庫まで）は、保存のときに在庫を動かすサービスがロックしたあとの値で確かめる。
 */
class StoreInventoryAdjustmentRequest extends FormRequest
{
    use ValidatesStockDetails;

    public function authorize(): bool
    {
        return (bool) $this->user()?->can(PermissionCode::InventoryUpdate->value);
    }

    protected function prepareForValidation(): void
    {
        if ($this->input('note') === '') {
            $this->merge(['note' => null]);
        }
    }

    /**
     * 選べる倉庫：自社の有効な倉庫（通常・不良品の両方。design.html S6）。
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Warehouse>
     */
    public static function selectableWarehouses()
    {
        return Warehouse::query()->where('is_active', true)->orderBy('code')->get();
    }

    /**
     * 選べる商品：自社の商品（減らすときは無効な商品も可。片付けるため。増やす行は有効な商品だけ。design.html S7）。
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Product>
     */
    public static function selectableProducts()
    {
        return Product::query()->orderBy('code')->get();
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return array_merge([
            'adjustment_date' => '調整日',
            'warehouse_id' => '倉庫',
            'reason' => '理由',
            'note' => '備考',
            'details.*.lot_id' => 'ロット',
            'details.*.direction' => '増減',
        ], $this->stockDetailAttributes());
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return array_merge([
            'adjustment_date.before_or_equal' => '調整日は今日以前の日付にしてください。',
        ], $this->stockDetailMessages());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_merge([
            'adjustment_date' => ['required', 'date', 'before_or_equal:today'],
            'warehouse_id' => ['required', 'integer', Rule::in(self::selectableWarehouses()->pluck('id')->all())],
            'reason' => ['required', 'integer', Rule::in(AdjustmentReason::values())],
            'note' => ['nullable', 'string', 'max:500'],
            'details.*.lot_id' => ['nullable', 'integer'],
            'details.*.direction' => ['required', Rule::in([AdjustmentRecorder::DIRECTION_DECREASE, AdjustmentRecorder::DIRECTION_INCREASE])],
        ], $this->stockDetailRules(self::selectableProducts()->pluck('id')->all()));
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $this->validateStockDetailRows($validator, fn (array $row, Product $product) => self::selectedLotKey($row, $product));
                $this->validateSelectedLots($validator);
                $this->validateReasonRules($validator);
                $this->validateCutoff($validator);
            },
        ];
    }

    /**
     * 理由の決まり：「その他」は備考が必須。「減だけ」の理由では増やせない。増やす行は有効な商品だけ。
     */
    private function validateReasonRules(Validator $validator): void
    {
        $reason = AdjustmentReason::tryFrom((int) $this->input('reason'));

        if ($reason === null || $validator->errors()->has('reason')) {
            return;
        }

        if ($reason->requiresNote() && trim((string) $this->input('note')) === '') {
            $validator->errors()->add('note', '理由が「その他」のときは、備考を入力してください。');
        }

        $products = $this->stockDetailProducts();

        foreach ((array) $this->input('details', []) as $index => $row) {
            if (! is_array($row) || ($row['direction'] ?? null) !== AdjustmentRecorder::DIRECTION_INCREASE
                || $validator->errors()->has("details.{$index}.direction")) {
                continue;
            }

            if (! $reason->allowsIncrease()) {
                $validator->errors()->add("details.{$index}.direction", sprintf('理由「%s」では増やせません（減だけ）。', $reason->label()));

                continue;
            }

            $product = $products->get((int) ($row['product_id'] ?? 0));

            if ($product !== null && ! $product->is_active) {
                $validator->errors()->add("details.{$index}.direction", '無効な商品は増やせません（減らすことだけできます）。');
            }
        }
    }

    /**
     * 調整日は、その倉庫で最後に確定した棚卸の棚卸日以降（design.html S7）。
     */
    private function validateCutoff(Validator $validator): void
    {
        if ($validator->errors()->hasAny(['adjustment_date', 'warehouse_id'])) {
            return;
        }

        $warehouse = Warehouse::query()->find($this->input('warehouse_id'));
        $error = $warehouse === null ? null : StocktakeCutoff::dateError($warehouse, (string) $this->input('adjustment_date'));

        if ($error !== null) {
            $validator->errors()->add('adjustment_date', $error);
        }
    }
}
