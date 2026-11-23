<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * BCMathで扱う十進表記の文字列を検査するヘルパー。
 *
 * 金額は浮動小数点を経由せず、decimalキャストが返す文字列のままBCMathで計算する
 * （design.html S3）。その前提が崩れていないか（指数表記やfloat由来の値が混ざっていないか）を
 * 確かめる処理と、乗算で桁を落とさないために必要な小数桁数を求める処理を1箇所へ置く。
 *
 * App\Enums\RoundingMethodとApp\Services\AmountCalculatorの両方が必要とするため、
 * どちらかへ寄せずに切り出している。
 *
 * DBの集計結果を十進表記へ揃える処理と、金額を画面表示用に整形する処理もここに置く
 * （003 review RQ-5。どちらも float を経由させないための処理で、与信の計算と表示の複数箇所から使う）。
 */
class Decimal
{
    /**
     * BCMathが扱える十進表記かを確かめ、前後の空白を落として返す。
     *
     * 指数表記（1.0e3）・空文字・符号付きの「+」は受け取らない。floatを文字列化して渡す経路が
     * 混ざっていると、ここで開発者向けの例外として検出される。
     *
     * $name は例外メッセージへ出す項目名（「数量」「単価」など）。
     */
    public static function assert(string $value, string $name): string
    {
        $trimmed = trim($value);

        if (preg_match('/^-?\d+(\.\d+)?$/', $trimmed) !== 1) {
            throw new InvalidArgumentException(sprintf('%sに数値として扱えない値が渡されました: %s', $name, $value));
        }

        return $trimmed;
    }

    /**
     * 十進表記の小数桁数。乗算で桁を落とさない計算スケールを決めるのに使う。
     */
    public static function places(string $value): int
    {
        $position = strpos($value, '.');

        return $position === false ? 0 : strlen($value) - $position - 1;
    }

    /**
     * DBの集計結果（SUM）を、BCMathで扱える小数 $scale 桁の十進表記へ揃える（003 review RQ-5）。
     *
     * Laravelの sum() はDECIMAL列なら文字列を返し、該当行が無いと整数0を返す。NULLは0として扱う。
     * float を経由すると桁の大きい金額で誤差が入るため、文字列のままBCMathで桁をそろえる。
     * float はここへ渡さない（渡されたら前提が崩れているため例外にする）。
     */
    public static function fromAggregate(int|string|null $value, int $scale = 2): string
    {
        if ($value === null || $value === 0 || $value === '') {
            return bcadd('0', '0', $scale);
        }

        return bcadd(self::assert((string) $value, '集計値'), '0', $scale);
    }

    /**
     * 入力欄に入れる形に整える。末尾の0と小数点を取る（25.00 → 25、1.50 → 1.5、0.25 → 0.25、200.00 → 200）。
     *
     * DECIMAL列の値は小数2桁の文字列で返るため、そのまま入力欄へ入れると「25.00」と出る。
     * 数量・行値引き（1円単位の整数）を入力欄に入れるときに使う。float を経由すると桁の大きい値で誤差が入るため、文字列のまま整える。
     */
    public static function trimTrailingZeros(string $value): string
    {
        $value = self::assert($value, '数値');

        return str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;
    }

    /**
     * 金額を画面表示用に整形する（3桁区切り。003 review RQ-5）。
     *
     * 小数部が0なら省き（1234.00 → 1,234）、端数があれば小数2桁まで表示する（1234.50 → 1,234.50）。
     * number_format((float) ...) は float を経由するうえ小数を丸めて落とすため、記録した金額と
     * 画面の表示が食い違う（1234.50 が「1,235」と出る）。文字列のまま区切りを入れることで一致させる。
     */
    public static function formatAmount(string $amount): string
    {
        $value = bcadd(self::assert($amount, '金額'), '0', 2);
        $isNegative = bccomp($value, '0', 2) < 0;
        [$integer, $fraction] = explode('.', ltrim($value, '-'));

        $grouped = self::groupThousands($integer);
        $text = $fraction === '00' ? $grouped : $grouped.'.'.$fraction;

        return $isNegative ? '-'.$text : $text;
    }

    /**
     * 単価を画面表示用に整形する（3桁区切り・小数2桁を常に出す。2,980.00 ／ 333.33 ／ -2,000.00）。
     *
     * 単価は小数2桁まで持てる値のため、金額（formatAmount）と違い .00 を省かずに桁をそろえて見せる
     * （2026-11-01 ユーザー判断）。number_format((float) ...) は float を経由するため使わない。
     */
    public static function formatUnitPrice(string $unitPrice): string
    {
        return self::formatTwoPlaces($unitPrice, '単価');
    }

    /**
     * 在庫の数を画面表示用に整形する（3桁区切り・小数2桁を常に出す。1,200.00 ／ -3.00。004a）。
     *
     * 在庫一覧・在庫詳細の数は 002 から「小数2桁・右寄せ」で、量り売りの端数と桁をそろえて見せる。
     * 002 の画面は number_format((float) ...) で float を経由していたため、単価と同じ整形に寄せる。
     */
    public static function formatStock(string $quantity): string
    {
        return self::formatTwoPlaces($quantity, '在庫の数');
    }

    /**
     * 3桁区切り・小数2桁を常に出す整形（単価・在庫の数で共通）。
     */
    private static function formatTwoPlaces(string $number, string $name): string
    {
        $value = bcadd(self::assert($number, $name), '0', 2);
        $isNegative = bccomp($value, '0', 2) < 0;
        [$integer, $fraction] = explode('.', ltrim($value, '-'));

        $text = self::groupThousands($integer).'.'.$fraction;

        return $isNegative ? '-'.$text : $text;
    }

    /**
     * 数量を画面表示用に整形する。末尾の0を取り、整数部に3桁区切りを付ける
     * （25.00 → 25、1.50 → 1.5、1200.00 → 1,200、1200.50 → 1,200.5）。
     *
     * 金額（formatAmount）と違い、端数の末尾の0も取る。明細の数量・受注数・出荷済数・請求済数の表示に使う。
     * float を経由しないよう、文字列のまま整える（design.html S3）。
     */
    public static function formatQuantity(string $quantity): string
    {
        $value = self::trimTrailingZeros($quantity);
        $isNegative = str_starts_with($value, '-');
        [$integer, $fraction] = array_pad(explode('.', ltrim($value, '-'), 2), 2, '');

        $text = self::groupThousands($integer).($fraction === '' ? '' : '.'.$fraction);

        return $isNegative ? '-'.$text : $text;
    }

    /**
     * 整数部（符号なしの数字の並び）に3桁区切りのカンマを入れる。
     */
    private static function groupThousands(string $integer): string
    {
        return strrev(implode(',', str_split(strrev($integer), 3)));
    }
}
