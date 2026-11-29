<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 打ち切りの記録（004b design.html S8）。受注明細の受注残を「もう出荷しない」と決めた数・理由・人・日時。
 *
 * 追記だけで更新・削除しない（打ち切りの取り消しは作らない）。作るのは打ち切りのサービス（OrderCloser）だけ。
 * company_id を持たないため、必ず受注明細（＝受注）を経由して取得する。
 */
class OrderDetailClosing extends Model
{
    /** closed_at が打ち切った日時を持つため、created_at・updated_at は持たない。 */
    public $timestamps = false;

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:2',
            'closed_at' => 'datetime',
        ];
    }

    public function orderDetail(): BelongsTo
    {
        return $this->belongsTo(OrderDetail::class);
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by')->withTrashed();
    }
}
