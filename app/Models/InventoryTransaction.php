<?php

namespace App\Models;

use App\Enums\InventoryReferenceType;
use App\Enums\InventoryTransactionType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 在庫の入出庫履歴。
 *
 * 追記専用（イミュータブル）。既存レコードの更新・削除は行わず、訂正が必要な場合は
 * 相殺するレコードを追加する。そのためupdated_at・deleted_atを持たない。
 *
 * company_id列を持たないため、必ず在庫レコード（Inventory::transactions()）を経由して取得すること。
 * 直接このモデルをクエリすると他社のデータに届いてしまう。
 *
 * 002では読み取りのみ。レコードを作るのは004（出荷・在庫引当）以降。
 * 在庫推移レポート（010）はこの履歴から再現するため、記録漏れはレポートの不整合に直結する。
 */
class InventoryTransaction extends Model
{
    /** 追記専用のため更新日時は持たない。 */
    public const UPDATED_AT = null;

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'transaction_type' => InventoryTransactionType::class,
            'quantity' => 'decimal:2',
            'reference_type' => InventoryReferenceType::class,
            'occurred_at' => 'datetime',
        ];
    }

    public function inventory(): BelongsTo
    {
        return $this->belongsTo(Inventory::class);
    }
}
