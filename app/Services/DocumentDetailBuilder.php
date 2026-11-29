<?php

namespace App\Services;

use App\Enums\DetailType;
use App\Enums\RoundingMethod;
use App\Models\Product;
use RuntimeException;

/**
 * 入力された明細から、保存する行の内容とヘッダの金額を組み立てる。
 *
 * 区分ごとに書き込む値が変わる（design.html S3「明細の区分」／D13）。
 *   商品行   … 商品マスタから品名・単位・税区分を写し、税率を焼き付ける
 *   値引き行 … 品名は入力値（任意。空なら空文字）。数量は1固定・行値引きは0固定で単価にマイナスを入れる。税区分と税率はNULLで、
 *              金額計算で税率ごとの合計の金額比に按分する（2026-11-01 ユーザー判断。D2）
 *   備考行   … 品名は入力値（任意。空なら空文字）。数量・単価・行値引き・金額は0、税区分と税率はNULL
 *
 * 見積・受注・見積からの変換が同じ組み立てを必要とするため、コントローラーへ書かずここへ置く
 * （CLAUDE.mdの重複防止方針）。金額の計算順序はAmountCalculatorが持ち、ここでは
 * 「どの行を課税対象として渡すか」と「どのカラムへ何を書くか」だけを決める。
 */
class DocumentDetailBuilder
{
    public function __construct(private readonly AmountCalculator $amountCalculator) {}

    /**
     * $inputs は画面の並び順に並べた明細の入力値。各要素は次のキーを持つ（区分により不要なものは無くてよい）。
     *   id / detail_type / product_id / product_name / quantity / unit_price / discount_amount
     *
     * 戻り値の rows はDocumentDetailSyncへそのまま渡せる形、amounts はAmountCalculatorの戻り値。
     *
     * $withWarehouse は受注のときだけ true にする（004b design.html S3）。行ごとの出荷倉庫（入力の warehouse_id）を
     * 商品行だけに書き、値引き行・備考行は空にする（受注明細だけが列を持つ。見積の保存は変えない）。
     *
     * @param  array<array-key, array<string, mixed>>  $inputs
     * @return array{rows: array<int, array{id: int|null, attributes: array<string, mixed>}>, amounts: array<string, mixed>}
     */
    public function build(array $inputs, RoundingMethod $rounding, bool $withWarehouse = false): array
    {
        $products = $this->loadProducts($inputs);
        $rows = [];
        $lines = [];

        foreach (array_values($inputs) as $index => $input) {
            $type = DetailType::from((int) $input['detail_type']);
            $attributes = ['detail_type' => $type];

            if ($type === DetailType::Product) {
                $productId = (int) $input['product_id'];
                $product = $products[$productId]
                    ?? throw new RuntimeException("明細が指す商品が見つかりません（商品ID: {$productId}）。");

                $attributes['product_id'] = $product->getKey();
                $attributes['product_name'] = $product->name;
                $attributes['unit'] = $product->unit;
                $attributes['tax_category'] = $product->tax_category;
                // floatを経由せず文字列で焼き付ける（design.html S3）。
                $attributes['tax_rate'] = $product->tax_category->rateAsString();
                $attributes['quantity'] = (string) $input['quantity'];
                $attributes['unit_price'] = (string) $input['unit_price'];
                $attributes['discount_amount'] = $this->numberOrZero($input['discount_amount'] ?? null);
            } elseif ($type === DetailType::Discount) {
                $attributes['product_id'] = null;
                // 品名は任意（2026-11-01 ユーザー判断）。列は NOT NULL のため、空（ConvertEmptyStringsToNull で null）は空文字で持つ。
                $attributes['product_name'] = (string) ($input['product_name'] ?? '');
                $attributes['unit'] = null;
                // 税区分・税率を持たない行を、金額計算が按分する値引きとして扱う。
                $attributes['tax_category'] = null;
                $attributes['tax_rate'] = null;
                $attributes['quantity'] = '1';
                $attributes['unit_price'] = (string) $input['unit_price'];
                $attributes['discount_amount'] = '0';
            } else {
                $attributes['product_id'] = null;
                $attributes['product_name'] = (string) ($input['product_name'] ?? '');
                $attributes['unit'] = null;
                $attributes['tax_category'] = null;
                $attributes['tax_rate'] = null;
                $attributes['quantity'] = '0';
                $attributes['unit_price'] = '0';
                $attributes['discount_amount'] = '0';
            }

            if ($withWarehouse) {
                $attributes['warehouse_id'] = $type === DetailType::Product ? $this->idOrNull($input['warehouse_id'] ?? null) : null;
            }

            // 金額計算へは課税対象の行だけを渡す。備考行を渡すと金額サマリに0円の内訳が増える。
            if ($type->isTaxable()) {
                $lines[$index] = [
                    'quantity' => $attributes['quantity'],
                    'unit_price' => $attributes['unit_price'],
                    'discount_amount' => $attributes['discount_amount'],
                    'tax_category' => $attributes['tax_category'],
                    'tax_rate' => $attributes['tax_rate'],
                ];
            }

            $rows[$index] = [
                'id' => $this->detailIdOrNull($input['id'] ?? null),
                'attributes' => $attributes,
            ];
        }

        $amounts = $this->amountCalculator->calculate($lines, $rounding);

        foreach ($rows as $index => $row) {
            // 備考行は金額計算へ渡していないため0になる。
            $rows[$index]['attributes']['amount'] = $amounts['lines'][$index] ?? '0.00';
        }

        return ['rows' => array_values($rows), 'amounts' => $amounts];
    }

    /**
     * 保存済みの明細から税率ごとの内訳を求める（画面の金額サマリ用）。
     *
     * 集計の方法をBladeへ書かず、保存時と同じ計算クラスを使う。備考行は課税対象外のため渡さない。
     *
     * @param  iterable<object>  $details  detail_type / quantity / unit_price / discount_amount / tax_category / tax_rate を持つ明細
     * @return array<int, array<string, mixed>>
     */
    public function breakdownOf(iterable $details, RoundingMethod $rounding): array
    {
        $lines = [];

        foreach ($details as $detail) {
            if (! $detail->detail_type->isTaxable()) {
                continue;
            }

            $lines[] = [
                'quantity' => $detail->quantity,
                'unit_price' => $detail->unit_price,
                'discount_amount' => $detail->discount_amount,
                'tax_category' => $detail->tax_category,
                'tax_rate' => $detail->tax_rate,
            ];
        }

        if ($lines === []) {
            return [];
        }

        return $this->amountCalculator->calculate($lines, $rounding)['breakdown'];
    }

    /**
     * 明細が指す商品をまとめて読み込む。
     *
     * 削除済みも対象にする。伝票から参照されている商品の削除制限はフェーズ5で追加するため、
     * それまでは削除済みの商品を参照した明細が存在し得る（取得できないと保存時に落ちる）。
     *
     * @param  array<array-key, array<string, mixed>>  $inputs
     * @return array<int, Product>
     */
    private function loadProducts(array $inputs): array
    {
        $ids = [];

        foreach ($inputs as $input) {
            if ((int) ($input['detail_type'] ?? 0) === DetailType::Product->value && ! empty($input['product_id'])) {
                $ids[] = (int) $input['product_id'];
            }
        }

        if ($ids === []) {
            return [];
        }

        return Product::withTrashed()->whereIn('id', array_unique($ids))->get()->keyBy('id')->all();
    }

    private function detailIdOrNull(mixed $value): ?int
    {
        return $this->idOrNull($value);
    }

    private function idOrNull(mixed $value): ?int
    {
        return $value === null || $value === '' ? null : (int) $value;
    }

    private function numberOrZero(mixed $value): string
    {
        return $value === null || $value === '' ? '0' : (string) $value;
    }
}
