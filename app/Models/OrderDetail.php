<?php

namespace App\Models;

use App\Enums\DetailType;
use App\Enums\TaxCategory;
use App\Models\Concerns\IsDocumentDetail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 受注明細。見積明細と同じ構成で、段階別数量（出荷済数・請求済数）を加えたもの。
 *
 * company_id列を持たないためBelongsToCompanyを適用できない。必ず親の受注を経由して取得する
 * （design.html 横断注意）。
 *
 * このテーブルのIDは004の出荷明細・在庫引当から参照される。編集時に明細を全削除して作り直すと
 * IDが変わり紐付けが失われるため、必ず差分更新する（App\Services\DocumentDetailSync。S6）。
 *
 * 区分が値引き・備考の行は在庫引当・出荷の対象外のため、出荷済数は常に0のままになる（D13）。
 */
class OrderDetail extends Model
{
    use IsDocumentDetail;

    /*
     * order_id・line_no・product_name・unit・amount・tax_category・tax_rateは意図的に
     * fillableへ含めない。区分に応じてサーバーが決めて書き込む値のため。
     * shipped_quantity・invoiced_quantityも004・005の処理が更新する値のため含めない。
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
            'shipped_quantity' => 'decimal:2',
            'invoiced_quantity' => 'decimal:2',
            'unit_price' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'amount' => 'decimal:2',
            'tax_rate' => 'decimal:4',
            'line_no' => 'integer',
        ];
    }

    /**
     * 出荷が始まっているか。003では常にfalseだが、削除・数量減少を拒否する判定は003で実装する
     * （実際に効くのは004以降。design.html S6）。
     */
    public function hasShipped(): bool
    {
        return bccomp((string) $this->shipped_quantity, '0', 2) > 0;
    }

    /**
     * 請求が始まっているか。005以降で値が入る。
     */
    public function hasInvoiced(): bool
    {
        return bccomp((string) $this->invoiced_quantity, '0', 2) > 0;
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * 商品。値引き行・備考行はNULLになる。
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
