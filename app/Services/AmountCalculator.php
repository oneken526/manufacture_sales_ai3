<?php

namespace App\Services;

use App\Enums\RoundingMethod;
use App\Enums\TaxCategory;
use App\Support\Decimal;
use InvalidArgumentException;

/**
 * 伝票の金額計算（design.html S3 / 000のS3）。
 *
 * 見積・受注・005請求が同じ計算を必要とするため、コントローラーやモデルに書かず1箇所へ置く。
 * ここで確立した計算は005請求・006帳票でも同じ結果を再現する必要があるため、計算順序を変えない。
 *
 * 計算順序（design.html S3の5段）:
 *   1. 行金額          … 数量 × 単価 ＋ 行値引き額（0以下。税抜）を、得意先の端数処理方式で円単位へ丸める
 *                        （行値引きは値引き行の単価と同じくマイナスで持つ。2026-11-01 ユーザー判断）
 *                        （2026-11-01 ユーザー判断。2026-10-05 の「小数2桁へ丸める」を改訂）
 *   2. 税率ごとの集計   … 明細が保持する税区分・税率でグルーピングして行金額を合計する
 *                        （商品マスタを参照し直さない）。値引き行（税区分・税率を持たない行）は
 *                        グループに入れず、値引きの合計を税率ごとの合計の金額比で按分して各グループから引く
 *                        （2026-11-01 ユーザー判断。D2）。按分の端数は、金額の小さい税率を円単位で0の方向へ
 *                        切り捨て、残りを金額の最も大きい税率へ寄せる（同じ金額なら税区分の昇順の先頭）
 *   3. 税率ごとの消費税 … 税率ごとの合計金額に対して1回だけ計算する（行ごとに積み上げない）
 *   4. 端数処理        … 税率ごとの消費税額に対して1回だけ丸める（得意先の端数処理方式）
 *   5. ヘッダへの保存   … 税抜合計・消費税額・税込合計を返す（D1）
 *
 * 浮動小数点を使わない。decimal:2キャストが返す文字列をそのままBCMathで扱う（design.html S3）。
 * floatへ通すと丸め誤差が混入し、過去伝票の再計算で保存済みの金額と一致しなくなる。
 *
 * 税率は明細に焼き付けた値を渡す（D4）。税率改定後に過去伝票を再計算しても保存済みの
 * 消費税額と同じ値が再現されるようにするため、config/tax.phpを参照し直さない。
 * 新規明細へ焼き付ける現行税率の取得（TaxCategory::rate()）は保存処理側の責務。
 */
class AmountCalculator
{
    /**
     * 金額の文字列の小数桁数。金額列（DECIMAL(15,2)）へそのまま渡せる形にそろえる桁。
     *
     * 計算で出る金額は行金額・消費税とも円単位のため、小数部は .00 になる。単価・値引き行の単価は
     * 小数2桁まで持てるため、金額列の桁は2のまま変えない。
     */
    public const AMOUNT_SCALE = 2;

    /**
     * 行金額の端数処理の単位。0は円未満の端数を処理することを表す（2026-11-01 ユーザー判断）。
     *
     * 行金額を円へ丸めてから集計するため、保存された明細金額の合計とヘッダの税抜合計が常に一致し、
     * 明細・税抜合計・税込合計に円未満の金額が残らない。
     */
    public const LINE_AMOUNT_SCALE = 0;

    /**
     * 消費税の端数処理の単位。0は円未満の端数を処理することを表す。
     */
    public const TAX_SCALE = 0;

    /**
     * 行金額（数量 × 単価 ＋ 行値引き額、税抜）を求める。
     *
     * 行値引き額は0以下（マイナス）で渡す。値引き行の単価と同じく、値引きはマイナスで持つ（2026-11-01 ユーザー判断）。
     *
     * 数量・単価がともに小数2桁まで持てるため積は最大4桁の小数になる。得意先の端数処理方式で
     * 円単位へ丸める（2026-11-01 ユーザー判断。日本円の販売管理では行ごとに円へ丸めるのが一般的で、
     * インボイス制度が「税率ごとに1回」と決めているのは消費税の端数処理だけのため）。
     * マイナス（値引き行）は絶対値に対して丸めて符号を戻す（端数処理方式の決まりのまま）。
     * 戻り値は金額列へ渡せるよう小数2桁の文字列（例 499.00）にそろえる。
     */
    public function lineAmount(
        string $quantity,
        string $unitPrice,
        string $discountAmount,
        RoundingMethod $rounding
    ): string {
        $quantity = Decimal::assert($quantity, '数量');
        $unitPrice = Decimal::assert($unitPrice, '単価');
        $discountAmount = Decimal::assert($discountAmount, '行値引き額');

        // 積を切り捨てずに保持できる桁数で計算する。
        $scale = max(
            Decimal::places($quantity) + Decimal::places($unitPrice),
            Decimal::places($discountAmount)
        );

        $gross = bcmul($quantity, $unitPrice, $scale);

        return self::toAmount($rounding->apply(bcadd($gross, $discountAmount, $scale), self::LINE_AMOUNT_SCALE));
    }

    /**
     * 伝票の金額を計算する。
     *
     * $linesの各要素は明細1行で、次のキーを持つ。
     *   quantity        … 数量
     *   unit_price      … 単価（値引き行はマイナスで表す。D2）
     *   discount_amount … 行値引き額（0以下のマイナス。省略時は0）
     *   tax_category    … 税区分（TaxCategoryまたはその値）。値引き行は null
     *   tax_rate        … 適用税率（0.10 = 10%。明細に焼き付けた値）。値引き行は null
     *
     * 税区分と税率がどちらも null の行を「按分する値引き」として扱う。行金額は lines で返すが、
     * 税率ごとの集計には直接入れず、値引きの合計を税率ごとに按分してから各グループへ入れる。
     *
     * 戻り値は次の形。金額は全てAMOUNT_SCALE桁の文字列で、decimal:2の列へそのまま渡せる。
     *   subtotal  … 税抜合計（行金額の総合計）
     *   tax       … 消費税額（税率ごとの消費税額の合計）
     *   total     … 税込合計（税抜合計＋消費税額）
     *   lines     … 行金額。$linesと同じキーで返すため、明細との対応付けに使える
     *   breakdown … 税率ごとの内訳（画面の金額サマリ・006の適格請求書で使う）。
     *               税区分・税率の昇順で、各要素はtax_category / tax_rate / subtotal / discount / taxを持つ。
     *               subtotal は按分した値引きを引いたあとの額（適格請求書の「税率ごとの対価の額」）、
     *               discount はそのグループへ按分した値引きの額（0以下）
     *
     * @param  array<array-key, array<string, mixed>>  $lines
     * @return array{
     *     subtotal: string,
     *     tax: string,
     *     total: string,
     *     lines: array<array-key, string>,
     *     breakdown: array<int, array{tax_category: TaxCategory, tax_rate: string, subtotal: string, discount: string, tax: string}>
     * }
     *
     * @throws InvalidArgumentException 按分する値引きがあるのに商品の行が1行も無いとき
     */
    public function calculate(array $lines, RoundingMethod $rounding): array
    {
        $lineAmounts = [];
        $groups = [];
        $discountTotal = '0';

        foreach ($lines as $key => $line) {
            $amount = $this->lineAmount(
                (string) ($line['quantity'] ?? ''),
                (string) ($line['unit_price'] ?? ''),
                (string) ($line['discount_amount'] ?? '0'),
                $rounding
            );

            $lineAmounts[$key] = $amount;

            // 値引き行は税率ごとの集計へ直接入れず、合計してから1回で按分する（値引き行が複数あっても同じ結果にするため）。
            if (self::isAllocatedDiscount($line)) {
                $discountTotal = bcadd($discountTotal, $amount, self::AMOUNT_SCALE);

                continue;
            }

            $taxCategory = self::resolveTaxCategory($line['tax_category'] ?? null);
            $taxRate = self::normalizeRate($line['tax_rate'] ?? null);

            // 税区分と税率の組でグルーピングする。税率改定後は同じ税区分で異なる税率の明細が
            // 1伝票に並び得るため、税区分だけでは分けられない。
            $groupKey = $taxCategory->value.'/'.$taxRate;

            if (! isset($groups[$groupKey])) {
                $groups[$groupKey] = [
                    'tax_category' => $taxCategory,
                    'tax_rate' => $taxRate,
                    'subtotal' => '0',
                ];
            }

            $groups[$groupKey]['subtotal'] = bcadd($groups[$groupKey]['subtotal'], $amount, self::AMOUNT_SCALE);
        }

        // 表示順を固定する（税区分の昇順＝標準税率→軽減税率、同一税区分なら税率の昇順）。
        uasort($groups, fn (array $a, array $b): int => ($a['tax_category']->value <=> $b['tax_category']->value)
            ?: bccomp($a['tax_rate'], $b['tax_rate'], 10));

        $allocations = self::allocateDiscount($groups, $discountTotal);

        $subtotal = '0';
        $tax = '0';
        $breakdown = [];

        foreach ($groups as $groupKey => $group) {
            // 按分した値引きを引いてから、税率ごとの合計に対して消費税を1回だけ計算し、端数処理も1回だけ適用する。
            $discount = $allocations[$groupKey] ?? '0';
            $groupSubtotal = bcadd($group['subtotal'], $discount, self::AMOUNT_SCALE);
            $groupTaxScale = Decimal::places($groupSubtotal) + Decimal::places($group['tax_rate']);
            $groupTax = $rounding->apply(
                bcmul($groupSubtotal, $group['tax_rate'], $groupTaxScale),
                self::TAX_SCALE
            );

            $subtotal = bcadd($subtotal, $groupSubtotal, self::AMOUNT_SCALE);
            $tax = bcadd($tax, $groupTax, self::TAX_SCALE);

            $breakdown[] = [
                'tax_category' => $group['tax_category'],
                'tax_rate' => $group['tax_rate'],
                'subtotal' => self::toAmount($groupSubtotal),
                'discount' => self::toAmount($discount),
                'tax' => self::toAmount($groupTax),
            ];
        }

        return [
            'subtotal' => self::toAmount($subtotal),
            'tax' => self::toAmount($tax),
            'total' => bcadd($subtotal, $tax, self::AMOUNT_SCALE),
            'lines' => $lineAmounts,
            'breakdown' => $breakdown,
        ];
    }

    /**
     * 値引きの合計を、税率ごとの合計（行値引きのあと）の金額比で按分する（2026-11-01 ユーザー判断。D2）。
     *
     * 金額の大きい順（同じ金額なら税区分の昇順、さらに税率の昇順）に並べ、先頭以外は
     * 「値引きの合計 × グループの合計 ÷ 商品の合計」を円単位で0の方向へ切り捨てる。先頭には残りを全て入れるため、
     * 値引きに円未満があっても按分した額の合計は値引きの合計に必ず一致する。
     * 商品の合計が0以下のときは比が決まらないため、全額を先頭へ入れる（0で割らない）。
     *
     * @param  array<string, array{tax_category: TaxCategory, tax_rate: string, subtotal: string}>  $groups
     * @return array<string, string> グループのキーごとの按分額（0以下）。値引きが無ければ空
     */
    private static function allocateDiscount(array $groups, string $discountTotal): array
    {
        if (bccomp($discountTotal, '0', self::AMOUNT_SCALE) === 0) {
            return [];
        }

        if ($groups === []) {
            throw new InvalidArgumentException('按分する値引きがありますが、商品の明細がありません。');
        }

        $order = array_keys($groups);
        usort($order, fn (string $a, string $b): int => bccomp($groups[$b]['subtotal'], $groups[$a]['subtotal'], self::AMOUNT_SCALE)
            ?: ($groups[$a]['tax_category']->value <=> $groups[$b]['tax_category']->value)
            ?: bccomp($groups[$a]['tax_rate'], $groups[$b]['tax_rate'], 10));

        $productTotal = '0';

        foreach ($groups as $group) {
            $productTotal = bcadd($productTotal, $group['subtotal'], self::AMOUNT_SCALE);
        }

        $head = array_shift($order);
        $allocations = [];
        $rest = $discountTotal;

        if (bccomp($productTotal, '0', self::AMOUNT_SCALE) > 0) {
            foreach ($order as $groupKey) {
                // bcdiv は指定した桁より下を切り捨てる（0の方向）ため、scale 0 でそのまま円単位の切り捨てになる。
                $share = bcdiv(
                    bcmul($discountTotal, $groups[$groupKey]['subtotal'], self::AMOUNT_SCALE * 2),
                    $productTotal,
                    self::TAX_SCALE
                );
                $allocations[$groupKey] = $share;
                $rest = bcsub($rest, $share, self::AMOUNT_SCALE);
            }
        }

        $allocations[$head] = $rest;

        return $allocations;
    }

    /**
     * 按分する値引き（値引き行）か。税区分と税率がどちらも無い行をそう扱う（D2）。
     *
     * 片方だけ無い行は渡し間違いのため、ここでは値引きとせず、税区分・税率の解決で例外にする。
     *
     * @param  array<string, mixed>  $line
     */
    private static function isAllocatedDiscount(array $line): bool
    {
        return ($line['tax_category'] ?? null) === null && ($line['tax_rate'] ?? null) === null;
    }

    /**
     * 金額列へ渡せる桁数の文字列へ揃える。
     */
    private static function toAmount(string $value): string
    {
        return bcadd($value, '0', self::AMOUNT_SCALE);
    }

    /**
     * 税区分をTaxCategoryへ解決する。モデルのキャスト済みの値と生の数値コードの両方を受け取る。
     */
    private static function resolveTaxCategory(mixed $taxCategory): TaxCategory
    {
        if ($taxCategory instanceof TaxCategory) {
            return $taxCategory;
        }

        if (is_int($taxCategory) || (is_string($taxCategory) && ctype_digit($taxCategory))) {
            return TaxCategory::tryFrom((int) $taxCategory)
                ?? throw new InvalidArgumentException(sprintf('明細の税区分が不正です: %s', $taxCategory));
        }

        throw new InvalidArgumentException('明細の税区分が渡されていません。');
    }

    /**
     * 税率をBCMathで扱える十進表記へ揃える。
     *
     * TaxCategory::rate()がfloatを返すため、floatを受け取った場合は文字列化を経由する。
     * 金額と違い税率は設定値由来の固定値のため、ここでの変換で誤差が生じる桁は扱わない。
     */
    private static function normalizeRate(mixed $rate): string
    {
        if (is_float($rate)) {
            $formatted = rtrim(rtrim(sprintf('%.10F', $rate), '0'), '.');

            return $formatted === '' || $formatted === '-' ? '0' : $formatted;
        }

        if (is_int($rate)) {
            return (string) $rate;
        }

        if (! is_string($rate)) {
            throw new InvalidArgumentException('明細の税率が渡されていません。');
        }

        return Decimal::assert($rate, '税率');
    }
}
