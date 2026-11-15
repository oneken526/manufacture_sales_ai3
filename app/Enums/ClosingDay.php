<?php

namespace App\Enums;

/**
 * 得意先の締め日。1〜28の日付指定と、月末（99）を扱う。
 *
 * 29〜31を許容しないのは、その日が存在しない月の扱い（前倒しか翌月繰越か）という分岐を
 * 005の締め請求バッチ全体で抱えることになるため。実務上の締め日は「20日」「25日」「月末」が
 * 大半で、28日までの固定日＋月末で足りる（spec S2 / issues D8）。
 *
 * 月末を0ではなく99にしているのは、0だと「未設定」と区別がつかないため。99なら日付として
 * 不正な値であることが明らかで、数値の昇順で並べたときに月末が最後に来る。
 *
 * 値が1〜28の連番であり、enumのcaseを28個並べると可読性を損なうため、他の数値コード列
 * （税区分・端数処理方式など）と異なりバックエナムではなく定数クラスとして定義する。
 * 「数値の意味を1箇所へ集約し、Bladeやコントローラーへ数値を直書きしない」という
 * 000の方針は同じく満たす。
 */
final class ClosingDay
{
    /** 月末を表す規約値。 */
    public const END_OF_MONTH = 99;

    /** 日付指定として許容する最大の日。 */
    public const MAX_DAY = 28;

    /**
     * セレクトボックス用の選択肢。
     *
     * @return array<int, string>
     */
    public static function options(): array
    {
        $options = [];

        for ($day = 1; $day <= self::MAX_DAY; $day++) {
            $options[$day] = "{$day}日";
        }

        $options[self::END_OF_MONTH] = '月末';

        return $options;
    }

    /**
     * 表示用ラベル。未設定はnullを返し、呼び出し側で表示を決める。
     */
    public static function label(?int $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return self::options()[$value] ?? null;
    }

    /**
     * バリデーションで許容する値の一覧。
     *
     * @return array<int, int>
     */
    public static function values(): array
    {
        return array_keys(self::options());
    }
}
