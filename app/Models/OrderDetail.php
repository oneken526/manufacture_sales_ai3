<?php

namespace App\Models;

use App\Enums\DetailType;
use App\Enums\TaxCategory;
use App\Models\Concerns\IsDocumentDetail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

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
    use IsDocumentDetail {
        writableDetailAttributes as documentDetailAttributes;
    }

    /*
     * order_id・line_no・product_name・unit・amount・tax_category・tax_rateは意図的に
     * fillableへ含めない。区分に応じてサーバーが決めて書き込む値のため。
     * shipped_quantity・invoiced_quantityも004・005の処理が更新する値のため含めない。
     * 004b の allocated_quantity（引当数）・closed_quantity（打切数）も 004b の引当・出荷のサービスだけが更新する
     * ため含めない（004b design.html S2）。出荷倉庫（warehouse_id）は受注の入力で保存するため含める。
     */
    protected $fillable = [
        'detail_type',
        'product_id',
        'warehouse_id',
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
            'allocated_quantity' => 'decimal:2',
            'shipped_quantity' => 'decimal:2',
            'closed_quantity' => 'decimal:2',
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
     * 引き当てているか（004b）。引当数が0でない明細は、編集で削除・数量減少しない（安全のための確認。004b design.html S8）。
     */
    public function hasAllocated(): bool
    {
        return bccomp((string) $this->allocated_quantity, '0', 2) > 0;
    }

    /**
     * 請求が始まっているか。005以降で値が入る。
     */
    public function hasInvoiced(): bool
    {
        return bccomp((string) $this->invoiced_quantity, '0', 2) > 0;
    }

    /**
     * 差分更新で書き込みを許可するカラム。見積明細と同じ列に、受注明細だけが持つ出荷倉庫を足す（004b design.html S3）。
     * 引当数・打切数・出荷済数・請求済数は含めない（004b の引当・出荷のサービス、005 の請求だけが更新する）。
     *
     * @return array<int, string>
     */
    public static function writableDetailAttributes(): array
    {
        return [...self::documentDetailAttributes(), 'warehouse_id'];
    }

    /**
     * 受注残（出荷を待つ数）＝ 受注数 − 出荷済数 − 打切数（004b design.html S2）。区分2・3 は常に0。
     */
    public function remainingQuantity(): string
    {
        return bcsub(bcsub((string) $this->quantity, (string) $this->shipped_quantity, 2), (string) $this->closed_quantity, 2);
    }

    /**
     * 未引当数 ＝ 受注残 − 引当数（004b design.html S2）。
     */
    public function unallocatedQuantity(): string
    {
        return bcsub($this->remainingQuantity(), (string) $this->allocated_quantity, 2);
    }

    /**
     * 出荷指示中の数 ＝ 引当の行の instructed_quantity の合計（受注明細には列を持たない。004b design.html S2）。
     * 画面で使うときは allocations を先に読み込んでおく（with('details.allocations')）。
     */
    public function instructedQuantity(): string
    {
        return $this->allocations->reduce(
            fn (string $sum, InventoryAllocation $allocation) => bcadd($sum, (string) $allocation->instructed_quantity, 2),
            '0.00'
        );
    }

    /**
     * 外せる引当（指示していない分）の合計 ＝ 引当の行の quantity − instructed_quantity の合計（004b design.html S5）。
     * 画面で使うときは allocations を先に読み込んでおく。
     */
    public function releasableQuantity(): string
    {
        return $this->allocations->reduce(
            fn (string $sum, InventoryAllocation $allocation) => bcadd($sum, $allocation->uninstructed_quantity, 2),
            '0.00'
        );
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * 出荷倉庫（004b design.html S3）。区分2・3 の行は NULL。無効・削除した倉庫も表示できるよう withTrashed。
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class)->withTrashed();
    }

    /**
     * 引当の行（ロットごと。004b design.html S5）。
     */
    public function allocations(): HasMany
    {
        return $this->hasMany(InventoryAllocation::class)->orderBy('id');
    }

    /**
     * 打ち切りの記録（004b design.html S8）。
     */
    public function closings(): HasMany
    {
        return $this->hasMany(OrderDetailClosing::class)->orderBy('closed_at')->orderBy('id');
    }

    /**
     * 商品。値引き行・備考行はNULLになる。
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
