<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 在庫調整明細（004a design_adjustment.html）。quantity は符号付き（増＝＋、減＝−）。
 *
 * company_id を持たないため、必ず在庫調整（InventoryAdjustment::details()）を経由して取得する。
 */
class InventoryAdjustmentDetail extends Model
{
    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:2',
        ];
    }

    public function adjustment(): BelongsTo
    {
        return $this->belongsTo(InventoryAdjustment::class, 'inventory_adjustment_id');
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
