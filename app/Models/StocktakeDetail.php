<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 棚卸表の行（004a design_stocktake.html）。
 *
 * book_quantity（帳簿の数）は開始のときの実在庫の写し。数える人が帳簿の数につられないよう、実施中は入力の画面・
 * 詳細に出さない（hidden にも入れない。D9）。company_id を持たないため、必ず棚卸（Stocktake::details()）を経由して取得する。
 */
class StocktakeDetail extends Model
{
    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'book_quantity' => 'decimal:2',
            'counted_quantity' => 'decimal:2',
            'is_added' => 'boolean',
            'counted_at' => 'datetime',
        ];
    }

    /**
     * 差（数えた数 − 帳簿の数）。未入力は null。
     */
    public function difference(): ?string
    {
        return $this->counted_quantity === null ? null : bcsub((string) $this->counted_quantity, (string) $this->book_quantity, 2);
    }

    public function stocktake(): BelongsTo
    {
        return $this->belongsTo(Stocktake::class);
    }

    public function inventory(): BelongsTo
    {
        return $this->belongsTo(Inventory::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function lot(): BelongsTo
    {
        return $this->belongsTo(Lot::class);
    }

    public function countedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'counted_by')->withTrashed();
    }
}
