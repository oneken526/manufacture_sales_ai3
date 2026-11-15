<?php

namespace App\Enums;

/**
 * 商品の消費税区分。
 *
 * 税率の数値そのものはここに持たせず config('tax.rates') で管理する。税率改定があっても
 * この区分コードは変えずに済むようにするため（docs/db/products.html の想定）。
 *
 * インボイス制度に対応するため、金額計算では税率ごとに値引後の行金額を合計し、
 * 税率ごとの合計に対して消費税を1回だけ計算する（000のS3金額計算ルール）。計算の実装は003。
 */
enum TaxCategory: int
{
    case Standard = 1;
    case Reduced = 2;

    /**
     * 税率（例: 0.10）。設定値に無い場合は0を返す。
     */
    public function rate(): float
    {
        return (float) config("tax.rates.{$this->value}", 0);
    }

    /**
     * 明細へ焼き付ける税率を十進表記の文字列で返す（例: "0.1000"）。
     *
     * 金額計算はBCMathで文字列のまま行うため、float のままでは丸め誤差の経路が残る
     * （design.html S3「浮動小数点で金額計算をしない」）。明細のtax_rate列（DECIMAL(5,4)）の
     * 桁に合わせて文字列化し、保存から計算まで一度もfloatを経由させないために003で追加した。
     */
    public function rateAsString(): string
    {
        return number_format($this->rate(), 4, '.', '');
    }

    /**
     * 税率を含む表示名（例: 標準税率(10%)）。税率は設定値から組み立てるため、
     * 税率改定時にこのラベルも自動で追随する。
     */
    public function label(): string
    {
        $name = match ($this) {
            self::Standard => '標準税率',
            self::Reduced => '軽減税率',
        };

        return sprintf('%s(%s%%)', $name, rtrim(rtrim(number_format($this->rate() * 100, 1), '0'), '.'));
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
}
