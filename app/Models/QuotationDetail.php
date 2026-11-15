<?php

namespace App\Models;

use App\Enums\DetailType;
use App\Enums\TaxCategory;
use App\Models\Concerns\IsDocumentDetail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 見積明細。
 *
 * company_id列を持たないためBelongsToCompanyを適用できない。必ず親の見積を経由して取得する
 * （002の納品先と同じ扱い。design.html 横断注意）。
 *
 * 商品名・単位・税区分・税率・単価は保存時点の値を固定保存する（D4）。商品マスタの改称や
 * 税率改定が過去の見積書の印字内容と消費税額を変えないようにするため、表示・再計算の際に
 * 商品マスタを参照し直さない。
 *
 * 区分（detail_type）が商品以外の行は商品を持たない（product_idがNULL）。値引き行は単価を
 * マイナスにして伝票全体への値引きを表し、備考行は金額を持たない説明行になる（D13）。
 */
class QuotationDetail extends Model
{
    use IsDocumentDetail;

    /*
     * quotation_id・line_no・product_name・unit・amount・tax_category・tax_rateは
     * 意図的にfillableへ含めない。いずれも入力値ではなく、区分に応じてサーバーが決めて
     * 書き込む値のため（design_quotation.html「保存時に更新するカラム」）。
     */
    protected $fillable = [
        'detail_type',
        'product_id',
        'quantity',
        'unit_price',
        'discount_amount',
    ];

    protected function casts(): array
    {
        return [
            'detail_type' => DetailType::class,
            'tax_category' => TaxCategory::class,
            // decimalキャストは文字列を返す。BCMathへそのまま渡すためfloatへ変換しない（S3）。
            'quantity' => 'decimal:2',
            'unit_price' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'amount' => 'decimal:2',
            'tax_rate' => 'decimal:4',
            'line_no' => 'integer',
        ];
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    /**
     * 商品。値引き行・備考行はNULLになる。
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
