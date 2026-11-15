<?php

namespace App\Services;

use App\Enums\DetailType;
use App\Models\Customer;
use App\Models\Product;

/**
 * 入力フォームで入力中の明細から、金額（税抜合計・税率ごとの内訳・消費税額・税込合計）を試算する。
 *
 * 保存のときと同じ計算（DocumentDetailBuilder → AmountCalculator）を使い、計算を新しく書かない
 * （画面側に消費税・端数処理の計算を持たせない方針を保ったまま、入力中に税込の金額を見せるため。
 * 2026-10-15 ユーザー判断。design.html S3）。保存はしない。
 *
 * 入力途中の行（商品が未選択・数量や単価が数値でないなど）は計算から外す。値引き行は単価が数値なら含め、
 * 保存と同じく税率ごとに按分される。計算できる商品行が1行も無いときは、按分の先が無いため計算しない。
 * 入力の正しさは保存のときの入力チェックが確かめるため、ここではエラーにしない。
 * 得意先が決まらない（未選択・他社のID）ときは、端数処理の方式が決まらないので計算しない。
 */
class DocumentTotalsEstimator
{
    public function __construct(private readonly DocumentDetailBuilder $detailBuilder) {}

    /**
     * 試算した金額。計算できない（得意先が決まらない・計算できる商品行が無い）ときは null。
     *
     * lines は行金額（得意先の端数処理方式で円へ丸めた値）で、キーは入力の行の位置（画面の並びの0始まり）。
     * 画面の行の金額を保存と同じ値で出すために返す（2026-11-01 ユーザー判断）。計算から外した行は含めない。
     *
     * @param  array<array-key, mixed>  $details  明細の入力値（画面の並び）
     * @return array{subtotal: string, tax: string, total: string, breakdown: array<int, array<string, mixed>>, lines: array<int, string>}|null
     */
    public function estimate(Customer $customer, array $details): ?array
    {
        $rows = $this->computableRows($details);

        // 値引き行だけでは按分の先が無い（計算は例外になる）。保存でも商品行が必須のため、試算もしない。
        $hasProductRow = array_filter($rows, fn (array $row): bool => $row['detail_type'] === DetailType::Product->value) !== [];

        if (! $hasProductRow) {
            return null;
        }

        // build() は渡した順（0始まり）で行金額を返すため、入力の行の位置へ戻す。
        $positions = array_keys($rows);
        $amounts = $this->detailBuilder->build(array_values($rows), $customer->rounding_method)['amounts'];
        $lines = [];

        foreach ($amounts['lines'] as $index => $amount) {
            $lines[$positions[$index]] = $amount;
        }

        return [
            'subtotal' => $amounts['subtotal'],
            'tax' => $amounts['tax'],
            'total' => $amounts['total'],
            'breakdown' => $amounts['breakdown'],
            'lines' => $lines,
        ];
    }

    /**
     * 計算に渡せる行だけを残す。備考行は金額に関わらないため渡さない。
     *
     * キーは入力の行の位置（画面の並びの0始まり）。外した行の位置は欠番になる。
     *
     * @param  array<array-key, mixed>  $details
     * @return array<int, array<string, mixed>>
     */
    private function computableRows(array $details): array
    {
        $productIds = [];

        foreach ($details as $row) {
            if (is_array($row) && (int) ($row['detail_type'] ?? 0) === DetailType::Product->value && ctype_digit((string) ($row['product_id'] ?? ''))) {
                $productIds[] = (int) $row['product_id'];
            }
        }

        // 自社の商品だけ（会社による自動の絞り込み）。他社の商品IDを指す行は計算から外れる。
        $ownProductIds = $productIds === []
            ? []
            : Product::withTrashed()->whereIn('id', array_unique($productIds))->pluck('id')->all();

        $rows = [];

        foreach (array_values($details) as $position => $row) {
            if (! is_array($row)) {
                continue;
            }

            $type = DetailType::tryFrom((int) ($row['detail_type'] ?? 0));

            if ($type === DetailType::Product
                && in_array((int) ($row['product_id'] ?? 0), $ownProductIds, true)
                && $this->isNumber($row['quantity'] ?? null) && bccomp((string) $row['quantity'], '0', 4) > 0
                && $this->isNumber($row['unit_price'] ?? null)
                && ($this->isBlank($row['discount_amount'] ?? null) || $this->isNumber($row['discount_amount']))) {
                $rows[$position] = [
                    'detail_type' => $type->value,
                    'product_id' => (int) $row['product_id'],
                    'quantity' => trim((string) $row['quantity']),
                    'unit_price' => trim((string) $row['unit_price']),
                    'discount_amount' => $this->isBlank($row['discount_amount'] ?? null) ? null : trim((string) $row['discount_amount']),
                ];
            } elseif ($type === DetailType::Discount && $this->isNumber($row['unit_price'] ?? null)) {
                $rows[$position] = [
                    'detail_type' => $type->value,
                    'product_name' => (string) ($row['product_name'] ?? ''),
                    'unit_price' => trim((string) $row['unit_price']),
                ];
            }
        }

        return $rows;
    }

    /**
     * 十進表記の数値か（Decimal::assert と同じ規則。浮動小数点を通さない）。
     */
    private function isNumber(mixed $value): bool
    {
        return (is_string($value) || is_int($value)) && preg_match('/^-?\d+(\.\d+)?$/', trim((string) $value)) === 1;
    }

    private function isBlank(mixed $value): bool
    {
        return $value === null || trim((string) $value) === '';
    }
}
