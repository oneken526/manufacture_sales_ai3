<?php

namespace App\Models\Concerns;

use App\Enums\DetailType;

/**
 * 伝票明細（見積明細・受注明細）の共通定義（003 review RQ-2）。
 *
 * 明細の差分更新（App\Services\DocumentDetailSync）はfillableを通さず forceFill で書き込むため、
 * 呼び出し側が毎回1項目ずつ組み立てることだけに安全性を頼らないよう、書き込みを許可するカラムを
 * ここで宣言する。範囲外のキーが渡されたら差分更新は例外で止まる。
 *
 * 見積明細と受注明細は同じ構成のため、許可するカラムも同じ（design.html S3「明細の区分」）。
 * 明細の税区分の表示名も、見積詳細・受注詳細・変換画面で同じになるようここで1か所にまとめる。
 *
 * @mixin \Illuminate\Database\Eloquent\Model
 */
trait IsDocumentDetail
{
    /**
     * 差分更新で呼び出し側から書き込みを許可するカラム。
     *
     * 含めないもの:
     *   id・親の外部キー（quotation_id / order_id） … 差分更新が自分で決める
     *   line_no                                    … 画面の並び順から差分更新が振り直す
     *   shipped_quantity・invoiced_quantity        … 004の出荷・005の請求だけが更新する
     *   created_at・updated_at                     … Eloquentが決める
     *
     * @return array<int, string>
     */
    public static function writableDetailAttributes(): array
    {
        return [
            'detail_type',
            'product_id',
            'product_name',
            'unit',
            'quantity',
            'unit_price',
            'discount_amount',
            'amount',
            'tax_category',
            'tax_rate',
        ];
    }

    /**
     * 明細表の「税区分」の列に出す表示名。
     *
     * 値引き行は税区分を持たず、税率ごとの商品の合計の金額比で按分するため「按分」と出す
     * （2026-11-01 ユーザー判断。design.html S3・D2）。備考行は税区分を持たないため空にする。
     */
    public function taxCategoryLabel(): string
    {
        if ($this->detail_type === DetailType::Discount) {
            return '按分';
        }

        return $this->tax_category?->label() ?? '';
    }
}
