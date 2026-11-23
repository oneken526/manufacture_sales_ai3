<?php

namespace App\Http\Requests\Stocktake;

use App\Enums\PermissionCode;
use App\Http\Requests\Concerns\ValidatesNewLotInput;
use App\Models\Lot;
use App\Models\Product;
use App\Models\Stocktake;
use App\Models\StocktakeDetail;
use App\Services\Inventory\LotResolver;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * 実数の入力の保存（004a design_stocktake.html「実数の入力」）。
 *
 * - rows[{行のID}][counted_quantity]：棚卸表の行の数えた数（空は未入力のまま）。表示している行だけが送られる
 * - added[n][…]：棚卸表に無く、数えて見つかった物の行（既存のロットを選ぶか、新しいロット番号と期限を入れる）
 * - removed[]：削除する足した行のID（もとからある行は消せない）
 *
 * 行のIDは、この棚卸の行のIDだけを受け付ける（他の棚卸の行を書き換えさせない）。
 */
class UpdateStocktakeCountRequest extends FormRequest
{
    use ValidatesNewLotInput;

    /** @var Collection<int, StocktakeDetail>|null */
    private ?Collection $detailCache = null;

    public function authorize(): bool
    {
        return (bool) $this->user()?->can(PermissionCode::InventoryUpdate->value);
    }

    private function stocktake(): ?Stocktake
    {
        $stocktake = $this->route('stocktake');

        return $stocktake instanceof Stocktake ? $stocktake : null;
    }

    /**
     * @return Collection<int, StocktakeDetail>
     */
    private function details(): Collection
    {
        return $this->detailCache ??= $this->stocktake()?->details()->with('product')->get()->keyBy('id') ?? collect();
    }

    protected function prepareForValidation(): void
    {
        $rows = $this->input('rows');

        if (is_array($rows)) {
            foreach ($rows as $id => $row) {
                if (is_array($row) && ($row['counted_quantity'] ?? null) === '') {
                    $rows[$id]['counted_quantity'] = null;
                }
            }

            $this->merge(['rows' => $rows]);
        }

        $added = $this->input('added');

        if (is_array($added)) {
            foreach ($added as $index => $row) {
                if (is_array($row)) {
                    $row = self::normalizeNewLotInput($row);
                    $row['lot_id'] = ($row['lot_id'] ?? '') === '' ? null : $row['lot_id'];
                    $added[$index] = $row;
                }
            }

            $this->merge(['added' => $added]);
        }
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'rows.*.counted_quantity' => '数えた数',
            'added.*.product_id' => '商品',
            'added.*.lot_id' => 'ロット',
            'added.*.lot_no' => 'ロット番号',
            'added.*.expiry_date' => '賞味期限',
            'added.*.manufactured_date' => '製造日',
            'added.*.counted_quantity' => '数えた数',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'rows.*.counted_quantity.decimal' => '数えた数は小数2桁までで入力してください。',
            'added.*.counted_quantity.decimal' => '数えた数は小数2桁までで入力してください。',
            'added.*.lot_no.regex' => 'ロット番号は半角の英数字と - _ / . で入力してください。',
            'added.*.manufactured_date.before_or_equal' => '製造日は今日以前の日付にしてください。',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $addedIds = $this->details()->where('is_added', true)->keys()->all();

        return [
            'rows' => ['nullable', 'array'],
            'rows.*' => ['array'],
            'rows.*.counted_quantity' => ['bail', 'nullable', 'numeric', 'decimal:0,2', 'max:9999999999999.99'],
            'removed' => ['nullable', 'array'],
            'removed.*' => ['integer', Rule::in($addedIds)],
            'added' => ['nullable', 'array', 'max:100'],
            'added.*' => ['array'],
            // 自社の商品（無効な商品も、見つかった物は数えて残す）。
            'added.*.product_id' => ['required', 'integer', Rule::in(Product::query()->pluck('id')->all())],
            'added.*.lot_id' => ['nullable', 'integer'],
            'added.*.lot_no' => ['nullable', 'string', 'max:'.LotResolver::LOT_NO_MAX_LENGTH, 'regex:'.LotResolver::LOT_NO_PATTERN],
            'added.*.expiry_date' => ['nullable', 'date'],
            'added.*.manufactured_date' => ['nullable', 'date', 'before_or_equal:today'],
            'added.*.counted_quantity' => ['bail', 'required', 'numeric', 'decimal:0,2', 'max:9999999999999.99'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $this->validateRows($validator);
                $this->validateAddedRows($validator);
            },
        ];
    }

    /**
     * 棚卸表の行：この棚卸の行だけ。数えた数は0以上、量り売りでない商品は整数。
     */
    private function validateRows(Validator $validator): void
    {
        $details = $this->details();

        foreach ((array) $this->input('rows', []) as $id => $row) {
            $detail = $details->get((int) $id);

            if ($detail === null || ! ctype_digit((string) $id)) {
                $validator->errors()->add('rows', 'この棚卸の行ではない行が送られました。');

                return;
            }

            $value = is_array($row) ? ($row['counted_quantity'] ?? null) : null;

            if ($value === null || $validator->errors()->has("rows.{$id}.counted_quantity")) {
                continue;
            }

            $this->validateCountedQuantity($validator, "rows.{$id}.counted_quantity", (string) $value, $detail->product, allowZero: true);
        }
    }

    /**
     * 足した行：数えた数は0より大きい。ロットの規則（既存のロットは選んだ商品のもの、新しいロットは入庫と同じ規則）。
     * 棚卸表にすでにある商品・ロットは足せない。足した行どうしの重複も認めない。
     */
    private function validateAddedRows(Validator $validator): void
    {
        $added = (array) $this->input('added', []);

        if ($added === []) {
            return;
        }

        $removed = array_map('intval', (array) $this->input('removed', []));
        $existingKeys = [];

        foreach ($this->details() as $detail) {
            if (! in_array($detail->id, $removed, true)) {
                $existingKeys[$detail->product_id.'|'.($detail->lot_id ?? 0)] = $detail->line_no;
            }
        }

        $products = Product::withTrashed()->whereIn('id', collect($added)->pluck('product_id')->filter()->all())->get()->keyBy('id');
        $lotIds = collect($added)->pluck('lot_id')->filter(fn ($id) => ctype_digit((string) $id))->map(fn ($id) => (int) $id)->all();
        $lots = $lotIds === [] ? collect() : Lot::query()->whereIn('id', $lotIds)->get()->keyBy('id');
        $addedKeys = [];

        foreach ($added as $index => $row) {
            $prefix = "added.{$index}";
            $product = is_array($row) ? $products->get((int) ($row['product_id'] ?? 0)) : null;

            if ($product === null || $validator->errors()->has("{$prefix}.product_id")) {
                continue;
            }

            if (! $validator->errors()->has("{$prefix}.counted_quantity")) {
                $this->validateCountedQuantity($validator, "{$prefix}.counted_quantity", (string) $row['counted_quantity'], $product, allowZero: false);
            }

            $lotKey = '0';

            if ($product->is_lot_managed) {
                if (! empty($row['lot_id'])) {
                    if ($lots->get((int) $row['lot_id'])?->product_id !== $product->getKey()) {
                        $validator->errors()->add("{$prefix}.lot_id", '選んだ商品のロットを選んでください。');

                        continue;
                    }

                    $lotKey = (string) (int) $row['lot_id'];
                } else {
                    $existing = $this->validateNewLotRow($validator, $prefix, $row, $product);
                    // 登録済みの番号なら既存のロット、未登録の番号は番号で、番号が空の行は自動で別のロットになるため重複にしない。
                    // 未登録の番号は大文字・小文字を区別せずに比べる（DB の照合順序が区別しないため。入庫と同じ。2026-11-23）。
                    $lotKey = $existing !== null ? (string) $existing->id : (($row['lot_no'] ?? null) === null ? null : 'new:'.strtolower($row['lot_no']));
                }
            }

            if ($lotKey === null) {
                continue;
            }

            $key = $product->getKey().'|'.$lotKey;

            if (isset($existingKeys[$key])) {
                $validator->errors()->add("{$prefix}.product_id", sprintf('この商品・ロットは棚卸表の %d 行目にあります。', $existingKeys[$key]));
            } elseif (isset($addedKeys[$key])) {
                $validator->errors()->add("{$prefix}.product_id", '同じ商品・ロットが複数の行にあります。');
            } else {
                $addedKeys[$key] = true;
            }
        }
    }

    private function validateCountedQuantity(Validator $validator, string $key, string $value, ?Product $product, bool $allowZero): void
    {
        $sign = bccomp($value, '0', 2);

        if ($sign < 0 || (! $allowZero && $sign === 0)) {
            $validator->errors()->add($key, $allowZero ? '数えた数は0以上で入力してください。' : '数えた数は0より大きい値を入力してください。');

            return;
        }

        if ($product !== null && ! $product->is_sold_by_weight && bccomp($value, bcadd($value, '0', 0), 2) !== 0) {
            $validator->errors()->add($key, '量り売りでない商品の数は整数で入力してください。');
        }
    }
}
