<?php

namespace App\Models;

use App\Enums\InventoryDocumentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 出荷明細（004b design.html S7）。引当の行（ロットごと）から作り、受注明細と在庫の行（倉庫×商品×ロット）を指す。
 *
 * 指示数（instructed_quantity）は指示のとき、確定数（quantity）は確定のときに入れる（確定前は空）。
 * company_id を持たないため、必ず出荷（Shipment::details()）を経由して取得する。
 */
class ShipmentDetail extends Model
{
    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'line_no' => 'integer',
            'instructed_quantity' => 'decimal:2',
            'quantity' => 'decimal:2',
        ];
    }

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class)->withTrashed();
    }

    public function orderDetail(): BelongsTo
    {
        return $this->belongsTo(OrderDetail::class);
    }

    public function inventory(): BelongsTo
    {
        return $this->belongsTo(Inventory::class)->withTrashed();
    }

    /**
     * この出荷明細に対する返品の明細（取り消した返品の明細も含む）。
     */
    public function returnDetails(): HasMany
    {
        return $this->hasMany(ReturnSlipDetail::class);
    }

    /**
     * 返品できる数 ＝ 確定数 − 取り消していない返品の合計（004b design.html S9。0未満にはしない）。
     */
    public function returnableQuantity(): string
    {
        $returnable = bcsub((string) $this->quantity, $this->returnedQuantity(), 2);

        return bccomp($returnable, '0', 2) > 0 ? $returnable : '0.00';
    }

    /**
     * 取り消していない返品の数の合計（小数2桁の文字列）。返品できる数 ＝ 確定数 − これ（S9）。
     */
    public function returnedQuantity(): string
    {
        // 画面で読み込み済み（with('details.returnDetails.returnSlip')）なら、問い合わせずに数える。
        if ($this->relationLoaded('returnDetails')) {
            return $this->returnDetails
                ->filter(fn (ReturnSlipDetail $detail) => $detail->returnSlip?->status === InventoryDocumentStatus::Registered)
                ->reduce(fn (string $sum, ReturnSlipDetail $detail) => bcadd($sum, (string) $detail->quantity, 2), '0.00');
        }

        $sum = $this->returnDetails()
            ->whereHas('returnSlip', fn ($query) => $query->where('status', InventoryDocumentStatus::Registered->value))
            ->sum('quantity');

        return bcadd((string) $sum, '0', 2);
    }
}
