<?php

namespace App\Support;

use App\Enums\DetailType;
use Illuminate\Support\MessageBag;

/**
 * 伝票の入力フォーム（見積・受注）へ渡す明細行の初期状態を組み立てる。
 *
 * 画面側のロジックをBladeへ書き散らさないための置き場所。見積と受注の入力フォームが同じ形の
 * 明細行を持つため、組み立てを1箇所に寄せている（CLAUDE.mdの重複防止方針）。
 *
 * 保存するカラムの組み立てはApp\Services\DocumentDetailBuilderが担う。ここは「画面へ戻す値」だけを扱う。
 */
class DocumentForm
{
    /**
     * 明細行の初期状態。入力エラー後の再表示（old）があればそれを優先し、無ければ保存済みの明細、
     * どちらも無ければ空の商品行1行を返す。
     *
     * @param  iterable<object>  $details  保存済みの明細（新規作成時は空）
     * @param  array<array-key, mixed>|null  $oldDetails  old('details')
     * @return array<int, array<string, mixed>>
     */
    public static function rows(iterable $details, ?array $oldDetails): array
    {
        if (is_array($oldDetails)) {
            return self::fromOldInput($oldDetails);
        }

        $rows = self::fromDetails($details);

        return $rows === [] ? [self::emptyProductRow(0)] : $rows;
    }

    /**
     * バリデーションエラーを行インデックスごとにまとめる（画面は行単位で出すため）。
     * まとめ方は価格のまとめての編集と同じため、RowErrors に置いている。
     *
     * @return array<int, array<int, string>>
     */
    public static function rowErrors(MessageBag $errors): array
    {
        return RowErrors::byRow($errors, 'details');
    }

    /**
     * 得意先のコンボボックスの選択肢。表示は「コード 名称」で、無効化された現在値には「（無効）」を付ける（OptionLabel）。
     *
     * 選択肢の範囲（有効なもの＋編集時の現在値）はコントローラーが決める。ここは画面へ渡す形を作るだけ。
     *
     * @param  iterable<object>  $customers
     * @return array<int, array{value: int, label: string}>
     */
    public static function customerOptions(iterable $customers): array
    {
        $options = [];

        foreach ($customers as $customer) {
            $options[] = [
                'value' => $customer->id,
                'label' => OptionLabel::of($customer),
            ];
        }

        return $options;
    }

    /**
     * 商品のコンボボックスの選択肢。商品を選んだときに単位・税区分を表示するため、それらも持たせる。
     *
     * @param  iterable<object>  $products
     * @return array<int, array{value: int, label: string, unit: string|null, taxLabel: string|null}>
     */
    public static function productOptions(iterable $products): array
    {
        $options = [];

        foreach ($products as $product) {
            $options[] = [
                'value' => $product->id,
                'label' => OptionLabel::of($product),
                'unit' => $product->unit,
                'taxLabel' => $product->tax_category?->label(),
            ];
        }

        return $options;
    }

    /**
     * 入力エラー後の再表示。送られてきた値をそのまま戻す（区分の判断もユーザーの入力に従う）。
     *
     * @param  array<array-key, mixed>  $oldDetails
     * @return array<int, array<string, mixed>>
     */
    private static function fromOldInput(array $oldDetails): array
    {
        $rows = [];

        foreach (array_values($oldDetails) as $index => $row) {
            if (! is_array($row)) {
                continue;
            }

            $rows[] = [
                'key' => $index,
                'id' => self::blankToNull($row['id'] ?? null),
                'detail_type' => (int) ($row['detail_type'] ?? DetailType::Product->value),
                'product_id' => self::blankToEmpty($row['product_id'] ?? null),
                'product_name' => (string) ($row['product_name'] ?? ''),
                'quantity' => (string) ($row['quantity'] ?? ''),
                'unit_price' => (string) ($row['unit_price'] ?? ''),
                'discount_amount' => (string) ($row['discount_amount'] ?? ''),
                // 受注だけが送る出荷倉庫（004b）。見積では送られないため空になる。
                'warehouse_id' => (string) ($row['warehouse_id'] ?? ''),
            ];
        }

        return $rows === [] ? [self::emptyProductRow(0)] : $rows;
    }

    /**
     * 保存済みの明細から。区分ごとに画面で使う項目だけを埋める（使わない項目は空にする）。
     *
     * @param  iterable<object>  $details
     * @return array<int, array<string, mixed>>
     */
    private static function fromDetails(iterable $details): array
    {
        $rows = [];
        $index = 0;

        foreach ($details as $detail) {
            $type = $detail->detail_type;

            $rows[] = [
                'key' => $index,
                'id' => $detail->id,
                'detail_type' => $type->value,
                'product_id' => $detail->product_id ?? '',
                'product_name' => $type === DetailType::Product ? '' : $detail->product_name,
                // 数量は末尾の0を取って入力欄に入れる（25.00 → 25、1.50 → 1.5。2026-10-15 ユーザー判断）。
                'quantity' => $type === DetailType::Product ? Decimal::trimTrailingZeros((string) $detail->quantity) : '',
                'unit_price' => $type === DetailType::Note ? '' : (string) $detail->unit_price,
                // 0の行値引きは空欄で見せる（0を打ち込ませない）。行値引きは1円単位の整数で入力するため、
                // 末尾の0を取って入力欄に入れる（200.00 → 200。2026-10-15 ユーザー判断）。
                'discount_amount' => $type === DetailType::Product && bccomp((string) $detail->discount_amount, '0', 2) !== 0
                    ? Decimal::trimTrailingZeros((string) $detail->discount_amount)
                    : '',
                // 受注明細の出荷倉庫（004b）。見積明細は列を持たないため空になる。
                'warehouse_id' => (string) ($detail->warehouse_id ?? ''),
            ];

            $index++;
        }

        return $rows;
    }

    /**
     * 新規作成時に1行だけ用意する空の商品行。
     *
     * @return array<string, mixed>
     */
    private static function emptyProductRow(int $key): array
    {
        return [
            'key' => $key,
            'id' => null,
            'detail_type' => DetailType::Product->value,
            'product_id' => '',
            'product_name' => '',
            'quantity' => '1',
            'unit_price' => '',
            'discount_amount' => '',
            'warehouse_id' => '',
        ];
    }

    private static function blankToNull(mixed $value): ?int
    {
        return $value === null || $value === '' ? null : (int) $value;
    }

    private static function blankToEmpty(mixed $value): int|string
    {
        return $value === null || $value === '' ? '' : (int) $value;
    }
}
