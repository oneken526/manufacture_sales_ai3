<?php

namespace App\Enums;

use App\Support\Decimal;
use InvalidArgumentException;

/**
 * 消費税計算の端数処理方式。得意先ごとに設定する（000のS3金額計算ルール）。
 *
 * 端数処理は行ごとではなく、税率ごとの合計に対して1回だけ適用する。
 * 丸めそのものはapply()が持ち、呼び出し側にmatchを書かせない（design.html S3）。
 * 金額の計算順序と適用箇所はApp\Services\AmountCalculatorが決める。
 */
enum RoundingMethod: int
{
    case Round = 1;
    case Floor = 2;
    case Ceil = 3;

    public function label(): string
    {
        return match ($this) {
            self::Round => '四捨五入',
            self::Floor => '切り捨て',
            self::Ceil => '切り上げ',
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
     * 金額を自方式で丸める。
     *
     * 浮動小数点を経由せず、文字列のままBCMathで丸める（design.html S3の実装上の注意）。
     * floatへ通すと丸め誤差が混入し、005請求・006帳票で同じ結果を再現できなくなる。
     *
     * $scaleは丸めた後に残す小数桁数。既定の0は消費税の端数処理（円未満を処理する）で、
     * 2を渡すと行金額を金額列の精度（DECIMAL(15,2)）へ丸める用途になる。
     *
     * マイナス金額は絶対値に対して処理し、符号を戻す（切り捨て＝0方向、切り上げ＝0から離れる方向、
     * 四捨五入＝0から離れる方向）。値引き行（単価マイナス）で税率グループの合計が負になった場合に、
     * 同額のプラス行と結果が鏡像になり打ち消し合うようにするため。
     */
    public function apply(string $amount, int $scale = 0): string
    {
        if ($scale < 0) {
            throw new InvalidArgumentException(sprintf('端数処理の小数桁数に負の値が渡されました: %d', $scale));
        }

        $normalized = Decimal::assert($amount, '金額');
        $isNegative = str_starts_with($normalized, '-');
        $absolute = $isNegative ? substr($normalized, 1) : $normalized;

        $rounded = match ($this) {
            self::Round => self::roundAbsolute($absolute, $scale),
            self::Floor => self::truncateAbsolute($absolute, $scale),
            self::Ceil => self::raiseAbsolute($absolute, $scale),
        };

        // 丸めた結果が0のときに「-0」を返さないよう、符号は0以外のときだけ戻す。
        if ($isNegative && bccomp($rounded, '0', $scale) !== 0) {
            return '-'.$rounded;
        }

        return $rounded;
    }

    /**
     * 絶対値を四捨五入する。丸める桁の1つ下へ5を足してから切り捨てると四捨五入になる。
     */
    private static function roundAbsolute(string $absolute, int $scale): string
    {
        return bcadd($absolute, '0.'.str_repeat('0', $scale).'5', $scale);
    }

    /**
     * 絶対値を切り捨てる。BCMathは指定した小数桁数を超える桁を丸めずに落とす。
     */
    private static function truncateAbsolute(string $absolute, int $scale): string
    {
        return bcadd($absolute, '0', $scale);
    }

    /**
     * 絶対値を切り上げる。切り捨てた値が元と変われば端数があったことになるため、最小単位を1つ足す。
     */
    private static function raiseAbsolute(string $absolute, int $scale): string
    {
        $truncated = self::truncateAbsolute($absolute, $scale);

        if (bccomp($truncated, $absolute, Decimal::places($absolute)) === 0) {
            return $truncated;
        }

        return bcadd($truncated, $scale === 0 ? '1' : '0.'.str_repeat('0', $scale - 1).'1', $scale);
    }
}
