<?php

namespace App\Support;

use App\Models\Inventory;
use App\Models\Lot;
use App\Services\Inventory\StockLine;
use Illuminate\Support\MessageBag;

/**
 * 在庫伝票（入庫・在庫調整・移動）の入力フォームへ渡す明細行の初期状態と選択肢を組み立てる（004a design.html S1）。
 *
 * 販売明細の DocumentForm は単価・税の列が前提のため使わない。在庫伝票の3画面が同じ形の行を持つため、
 * 組み立てをここに寄せる。伝票ごとの列の違い（入庫：ロット番号と期限／調整：ロットの選択と増減／移動：ロットの選択）は
 * $fields（行が持つ項目と初期値）で切り替える。
 */
class StockDocumentForm
{
    /** 入庫の行が持つ項目と初期値。 */
    public const RECEIPT_FIELDS = [
        'product_id' => '',
        'lot_no' => '',
        'expiry_date' => '',
        'manufactured_date' => '',
        'quantity' => '',
    ];

    /** 在庫調整の行が持つ項目と初期値（増減の初期値は「減」。design_adjustment.html）。 */
    public const ADJUSTMENT_FIELDS = [
        'product_id' => '',
        'lot_id' => '',
        'direction' => 'decrease',
        'quantity' => '',
    ];

    /** 移動の出庫の行が持つ項目と初期値。 */
    public const TRANSFER_FIELDS = [
        'product_id' => '',
        'lot_id' => '',
        'quantity' => '',
    ];

    /**
     * 明細行の初期状態。入力エラー後の再表示（old）があればそれを優先し、無ければ $initialRows（在庫詳細から
     * 開いたときの1行目など）、どちらも無ければ空の1行を返す。行のキー（key）は送ったときの位置と同じ番号にする
     * （行ごとのエラーを位置で引くため。RowErrors）。
     *
     * @param  array<string, string>  $fields  行が持つ項目と初期値
     * @param  array<array-key, mixed>|null  $oldDetails  old('details')
     * @param  array<int, array<string, mixed>>  $initialRows
     * @return array<int, array<string, mixed>>
     */
    public static function rows(array $fields, ?array $oldDetails, array $initialRows = []): array
    {
        $source = is_array($oldDetails) ? array_values($oldDetails) : $initialRows;
        $rows = [];

        foreach ($source as $index => $row) {
            if (! is_array($row)) {
                continue;
            }

            $rows[] = self::row($fields, $index, $row);
        }

        return $rows === [] ? [self::row($fields, 0, [])] : $rows;
    }

    /**
     * 行ごとのエラー（行の位置 => メッセージの配列）。
     *
     * @return array<int, array<int, string>>
     */
    public static function rowErrors(MessageBag $errors): array
    {
        return RowErrors::byRow($errors, 'details');
    }

    /**
     * 商品のコンボボックスの選択肢。行の欄の出し分け（ロット管理の有無）と単位の表示に使う項目も持たせる。
     *
     * @param  iterable<object>  $products
     * @return array<int, array<string, mixed>>
     */
    public static function productOptions(iterable $products): array
    {
        $options = [];

        foreach ($products as $product) {
            $options[] = [
                'value' => $product->id,
                'label' => OptionLabel::of($product),
                'unit' => $product->unit,
                'lotManaged' => (bool) $product->is_lot_managed,
                'expiryRequired' => (bool) $product->expiry_required,
            ];
        }

        return $options;
    }

    /**
     * 商品ごとの既存のロットの選択肢（商品ID => [{ value, lotNo, expiry }]）。ロット管理する商品だけ。
     * 期限の近い順（期限の無いロットは最後、同じなら最初の入庫日の順）に並べる。画面はこの中から、
     * 選んだ倉庫に在庫のあるロットを先に並べ直す（stockDocumentForm.lotOptionsFor）。
     *
     * @param  iterable<object>  $products
     * @return array<int, array<int, array{value: int, lotNo: string, expiry: string|null}>>
     */
    public static function lotOptions(iterable $products): array
    {
        $productIds = collect($products)->filter(fn ($product) => $product->is_lot_managed)->pluck('id')->all();

        if ($productIds === []) {
            return [];
        }

        $options = [];

        $lots = Lot::query()
            ->whereIn('product_id', $productIds)
            ->orderByRaw('expiry_date IS NULL')
            ->orderBy('expiry_date')
            ->orderBy('first_received_date')
            ->orderBy('id')
            ->get();

        foreach ($lots as $lot) {
            $options[$lot->product_id][] = [
                'value' => $lot->id,
                'lotNo' => $lot->lot_no,
                'expiry' => $lot->expiry_date?->format('Y-m-d'),
            ];
        }

        return $options;
    }

    /**
     * 画面に参考として出す「現在の数」（倉庫・商品・ロットのキー => 実在庫と有効在庫）。自社の在庫の行すべて。
     * 画面内の参考だけで、減らせるかどうかは保存のときにロックしたあとの値で改めて確かめる（design.html S2）。
     *
     * @return array<string, array{actual: string, available: string}>
     */
    public static function stockSnapshot(): array
    {
        return Inventory::query()
            ->get(['id', 'warehouse_id', 'product_id', 'lot_id', 'actual_quantity', 'allocated_quantity'])
            ->mapWithKeys(fn (Inventory $inventory) => [
                StockLine::keyOf($inventory->warehouse_id, $inventory->product_id, $inventory->lot_id) => [
                    'actual' => Decimal::trimTrailingZeros((string) $inventory->actual_quantity),
                    'available' => Decimal::trimTrailingZeros($inventory->available_quantity),
                ],
            ])
            ->all();
    }

    /**
     * 伝票の明細の行ごとの在庫の行の ID（明細から在庫詳細へのリンクに使う）。1回の問い合わせで引く。
     *
     * @param  iterable<object>  $details  product_id・lot_id を持つ明細
     * @return array<string, int> StockLine::keyOf() => 在庫ID
     */
    public static function inventoryIdsFor(int $warehouseId, iterable $details): array
    {
        $productIds = collect($details)->pluck('product_id')->unique()->values()->all();

        if ($productIds === []) {
            return [];
        }

        return Inventory::query()
            ->where('warehouse_id', $warehouseId)
            ->whereIn('product_id', $productIds)
            ->get(['id', 'warehouse_id', 'product_id', 'lot_id'])
            ->mapWithKeys(fn (Inventory $inventory) => [
                StockLine::keyOf($inventory->warehouse_id, $inventory->product_id, $inventory->lot_id) => $inventory->id,
            ])
            ->all();
    }

    /**
     * @param  array<string, string>  $fields
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private static function row(array $fields, int $key, array $row): array
    {
        $result = ['key' => $key];

        foreach ($fields as $field => $default) {
            $value = $row[$field] ?? null;
            $result[$field] = $value === null ? $default : (string) $value;
        }

        // 入庫のロット番号の照会結果（画面内のみ。保存はしない）。
        $result['lookup'] = null;

        return $result;
    }
}
