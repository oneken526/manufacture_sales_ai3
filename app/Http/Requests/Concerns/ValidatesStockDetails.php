<?php

namespace App\Http\Requests\Concerns;

use App\Models\Lot;
use App\Models\Product;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * 在庫伝票（入庫・在庫調整・移動）の明細の共通の検証（004a design.html S7「明細」・横断注意）。
 *
 * - 1伝票あたり1行以上・100行まで
 * - 商品は選択肢の範囲（自社の、伝票ごとに決まる範囲）の ID だけ
 * - 数は0より大きい・小数2桁まで・上限 9,999,999,999,999.99。量り売りでない商品は整数
 * - 同じ商品・同じロットの行を1伝票に2行以上入れない（在庫の行のロックと履歴が1行にまとまるようにするため）
 *
 * 販売明細の検証（ValidatesDocumentDetails）は単価・税の列が前提のため使わない（design.html S1）。
 * 伝票ごとの規則（入庫のロット番号の書式・期限の必須、調整の増減など）は各 FormRequest に置く。
 * 入力エラーは行ごとに出す（RowErrors。キーは details.{行}.{項目}）。
 *
 * @mixin \Illuminate\Foundation\Http\FormRequest
 */
trait ValidatesStockDetails
{
    /** 明細の行数の上限（S7）。 */
    protected int $maxStockDetailRows = 100;

    /** @var Collection<int, Product>|null */
    private ?Collection $stockDetailProductCache = null;

    /**
     * @param  array<int, int>  $selectableProductIds  選べる商品の ID（画面の選択肢と同じ範囲）
     * @return array<string, mixed>
     */
    protected function stockDetailRules(array $selectableProductIds): array
    {
        return [
            'details' => ['required', 'array', 'min:1', 'max:'.$this->maxStockDetailRows],
            'details.*' => ['array'],
            'details.*.product_id' => ['required', 'integer', Rule::in($selectableProductIds)],
            // 数値でない値に小数の桁のエラーを重ねないよう bail にする。0より大きいこと・整数かどうかは after で見る。
            'details.*.quantity' => ['bail', 'required', 'numeric', 'decimal:0,2', 'max:9999999999999.99'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function stockDetailAttributes(): array
    {
        return [
            'details' => '明細',
            'details.*.product_id' => '商品',
            'details.*.quantity' => '数',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function stockDetailMessages(): array
    {
        return [
            'details.required' => '明細を1行以上入力してください。',
            'details.min' => '明細を1行以上入力してください。',
            'details.max' => '明細は'.$this->maxStockDetailRows.'行までです。',
            'details.*.quantity.decimal' => '数は小数2桁までで入力してください。',
        ];
    }

    /**
     * 行ごとの数の規則と、同じ商品・ロットの重複を確かめる。
     *
     * $lotKeyOf は行のロットを見分けるキーを返す（ロット管理しない商品は ''、ロットが決まらない行は null）。
     * null の行は重複の確認から外す（入庫でロット番号が空の行は、自動で別のロットになるため）。
     *
     * @param  callable(array<string, mixed>, Product): (string|null)  $lotKeyOf
     */
    protected function validateStockDetailRows(Validator $validator, callable $lotKeyOf): void
    {
        $details = $this->input('details');

        if (! is_array($details)) {
            return;
        }

        $products = $this->stockDetailProducts();
        $firstRowOfKey = [];

        foreach ($details as $index => $row) {
            if (! is_array($row) || $validator->errors()->has("details.{$index}.product_id")) {
                continue;
            }

            $product = $products->get((int) ($row['product_id'] ?? 0));

            if ($product === null) {
                continue;
            }

            if (! $validator->errors()->has("details.{$index}.quantity")) {
                $quantity = (string) ($row['quantity'] ?? '0');

                if (bccomp($quantity, '0', 2) <= 0) {
                    $validator->errors()->add("details.{$index}.quantity", '数は0より大きい値を入力してください。');
                } elseif (! $product->is_sold_by_weight && bccomp($quantity, bcadd($quantity, '0', 0), 2) !== 0) {
                    // 小数部を切り捨てた値と比べて、小数があるかを BCMath で判定する（float を通さない）。
                    $validator->errors()->add("details.{$index}.quantity", '量り売りでない商品の数は整数で入力してください。');
                }
            }

            $lotKey = $lotKeyOf($row, $product);

            if ($lotKey === null) {
                continue;
            }

            $key = $product->getKey().'|'.$lotKey;

            if (isset($firstRowOfKey[$key])) {
                $validator->errors()->add("details.{$index}.product_id", '同じ商品・ロットが複数の行にあります。');
            } else {
                $firstRowOfKey[$key] = $index;
            }
        }
    }

    /**
     * 既存のロットを選ぶ明細（在庫調整・移動）のロットの規則（design.html S5・横断注意）。
     * - ロット管理する商品の行はロットが必須
     * - ロットは自社の、選んだ商品のロットであること（他の商品のロットIDを送られても受け付けない）
     * ロット管理しない商品の行のロットは画面で無効にして送らない（送られても保存では使わない）。
     *
     * 重複の確認に使うキー（ロットのID。ロット管理しない商品は ''）を返す関数として、validateStockDetailRows() へ渡せる。
     */
    protected function validateSelectedLots(Validator $validator): void
    {
        $details = $this->input('details');

        if (! is_array($details)) {
            return;
        }

        $products = $this->stockDetailProducts();
        $lotIds = collect($details)
            ->map(fn ($row) => is_array($row) ? ($row['lot_id'] ?? null) : null)
            ->filter(fn ($id) => ctype_digit((string) $id))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
        // 会社による絞り込みが効くため、他社のロットは見つからない。
        $lots = $lotIds === [] ? collect() : Lot::query()->whereIn('id', $lotIds)->get()->keyBy('id');

        foreach ($details as $index => $row) {
            if (! is_array($row) || $validator->errors()->has("details.{$index}.product_id")) {
                continue;
            }

            $product = $products->get((int) ($row['product_id'] ?? 0));

            if ($product === null || ! $product->is_lot_managed) {
                continue;
            }

            $lotId = $row['lot_id'] ?? null;

            if ($lotId === null || $lotId === '') {
                $validator->errors()->add("details.{$index}.lot_id", 'ロットを選んでください。');

                continue;
            }

            if ($lots->get((int) $lotId)?->product_id !== $product->getKey()) {
                $validator->errors()->add("details.{$index}.lot_id", '選んだ商品のロットを選んでください。');
            }
        }
    }

    /**
     * validateSelectedLots() を使う伝票の、重複の確認のキー（ロット管理しない商品は ''、ロットが空の行は null）。
     *
     * @param  array<string, mixed>  $row
     */
    protected static function selectedLotKey(array $row, Product $product): ?string
    {
        if (! $product->is_lot_managed) {
            return '';
        }

        $lotId = $row['lot_id'] ?? null;

        return ctype_digit((string) $lotId) ? (string) $lotId : null;
    }

    /**
     * 明細の商品（ID => 商品）。行ごとに読まないよう、まとめて1回で読み込む。削除済みも含める。
     *
     * @return Collection<int, Product>
     */
    protected function stockDetailProducts(): Collection
    {
        if ($this->stockDetailProductCache !== null) {
            return $this->stockDetailProductCache;
        }

        $ids = collect((array) $this->input('details', []))
            ->map(fn ($row) => is_array($row) ? ($row['product_id'] ?? null) : null)
            ->filter(fn ($id) => ctype_digit((string) $id))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        return $this->stockDetailProductCache = $ids === []
            ? collect()
            : Product::withTrashed()->whereIn('id', $ids)->get()->keyBy('id');
    }
}
