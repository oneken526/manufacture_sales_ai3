<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 入庫明細（004a design_receipt.html）。
 *
 * company_id を持たないため、必ず入庫（InventoryReceipt::details()）を経由して取得する。
 * 伝票は登録後に直さないため、差分更新（DocumentDetailSync）は使わない。
 */
class InventoryReceiptDetail extends Model
{
    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:2',
        ];
    }

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(InventoryReceipt::class, 'inventory_receipt_id');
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
