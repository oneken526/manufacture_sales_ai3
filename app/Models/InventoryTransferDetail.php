<?php

namespace App\Models;

use App\Enums\AdjustmentReason;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 移動明細（004a design_transfer.html）。quantity は出した数（プラス）、arrived_quantity は着いた数（着荷確定で入る）。
 *
 * company_id を持たないため、必ず移動（InventoryTransfer::details()）を経由して取得する。
 */
class InventoryTransferDetail extends Model
{
    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:2',
            'arrived_quantity' => 'decimal:2',
            'shortage_reason' => AdjustmentReason::class,
        ];
    }

    /**
     * 出した数 − 着いた数（着荷確定前は null）。
     */
    public function shortageQuantity(): ?string
    {
        return $this->arrived_quantity === null ? null : bcsub((string) $this->quantity, (string) $this->arrived_quantity, 2);
    }

    public function transfer(): BelongsTo
    {
        return $this->belongsTo(InventoryTransfer::class, 'inventory_transfer_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function lot(): BelongsTo
    {
        return $this->belongsTo(Lot::class);
    }
}
