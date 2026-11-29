<?php

namespace App\Services\Fulfillment;

use App\Models\Product;
use App\Support\Decimal;

/**
 * 引当・出荷・打ち切り・返品で入力する数の小数の決まり（004b design_shipment.html・design_order.html「打ち切り」・design_return.html）。
 *
 * 量り売りの商品は小数2桁まで、それ以外は整数（004a・003 と同じ決まり）。画面の入力チェック（FormRequest）と、
 * まとめて行う処理（サービス）が同じ判定を使う。
 */
final class QuantityRules
{
    /**
     * 数の形：0以上・小数2桁まで（マイナス・指数表記・先頭の「.」「+」・小数3桁以上は受け付けない）。
     * FormRequest の regex とサービスの確かめで同じものを使い、サービスを直接呼んだときに小数3桁目を黙って切り捨てないようにする。
     */
    public const PATTERN = '/^\d+(\.\d{1,2})?$/';

    public static function isWellFormed(mixed $quantity): bool
    {
        return is_scalar($quantity) && preg_match(self::PATTERN, (string) $quantity) === 1;
    }

    public static function isAllowed(?Product $product, string $quantity): bool
    {
        $places = Decimal::places($quantity);

        return $product?->is_sold_by_weight ? $places <= 2 : bccomp($quantity, bcadd($quantity, '0', 0), 2) === 0;
    }

    public static function message(?Product $product): string
    {
        // 文言は 003 の明細の数量と同じ形にそろえる（ValidatesDocumentDetails）。
        return $product?->is_sold_by_weight ? '小数2桁までで入力してください。' : '量り売りでない商品は整数で入力してください。';
    }
}
