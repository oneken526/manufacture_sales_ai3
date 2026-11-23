<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ロットの変更の履歴（h_lots）。ロット詳細の「変更の履歴」に出すための読み取り専用のモデル。
 *
 * 行を書くのは Lot の HasHistoryLog だけ。company_id は変更時点の写しで、このモデルは会社のスコープを持たないため、
 * 必ず Lot::histories() を経由して取得する。
 */
class LotHistory extends Model
{
    protected $table = 'h_lots';

    public $timestamps = false;

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'changed_at' => 'datetime',
            'expiry_date' => 'date',
            'manufactured_date' => 'date',
            'first_received_date' => 'date',
        ];
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by')->withTrashed();
    }
}
