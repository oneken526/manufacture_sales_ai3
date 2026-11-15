<?php

namespace App\Enums;

/**
 * 伝票明細の区分（design.html S3「明細の区分」／付録D13）。
 *
 * 見積書・受注確認書の明細表の1行ごとに付く区分で、見積・受注で同じ構成とする。
 * 消費税の税区分（TaxCategory）とは別の列として併存する。
 *
 * 伝票全体への値引きは専用の列を持たず、Discount（値引き）の行として表す。行に税区分が付くため、
 * 税率が混在していても値引きの按分が不要になる。値引き行・備考行は商品を選ばないため、
 * 商品マスタに「値引き」という商品を登録する必要はない。
 *
 * 区分の値は後から追加できる（列と違い既存データの移行を伴わない）。小計行・見出し行は
 * 備考行と帳票側の表現で足りるため003では持たない（D13の却下した案）。
 */
enum DetailType: int
{
    case Product = 1;
    case Discount = 2;
    case Note = 3;

    public function label(): string
    {
        return match ($this) {
            self::Product => '商品',
            self::Discount => '値引き',
            self::Note => '備考',
        };
    }

    /**
     * セレクトボックス用の選択肢。
     *
     * @return array<int, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }

    /**
     * バリデーションで許容する値の一覧。
     *
     * @return array<int, int>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * 商品の選択が必須か。商品行のみtrue。
     *
     * 値引き行・備考行は商品を持たないため、明細の product_id はNULLになる。
     */
    public function requiresProduct(): bool
    {
        return $this === self::Product;
    }

    /**
     * 金額計算の対象か。備考行のみ対象外。
     *
     * 備考行は税区分を持たないため、AmountCalculatorへ渡す前にこの判定で除外する。
     * 渡すと金額サマリに「標準10%対象 0円・消費税 0円」という意味のない内訳が増える。
     * 計算クラス側は区分を見ない（渡された行を計算する役割に限定する。design.html S3）。
     */
    public function isTaxable(): bool
    {
        return $this !== self::Note;
    }
}
