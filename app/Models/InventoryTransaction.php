<?php

namespace App\Models;

use App\Enums\InventoryReferenceType;
use App\Enums\InventoryTransactionType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * 在庫の入出庫履歴（004a design.html S3）。
 *
 * 追記専用（イミュータブル）。既存レコードの更新・削除は行わない。そのためupdated_at・deleted_atを持たない。
 * quantity は「動かす数の増減」を符号付きで持つ（D13）。取り消しは同じ区分・同じ関連元で符号を逆にした行を
 * 追記し、reversal_of_id に取り消した元の行を入れる（元の行は書き換えない）。
 *
 * 行を書くのは在庫を動かすサービス（App\Services\Inventory\StockMovementService）だけ。
 *
 * company_id列を持たないため、必ず在庫レコード（Inventory::transactions()）を経由して取得すること。
 * 直接このモデルをクエリすると他社のデータに届いてしまう。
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

    /**
     * この行が取り消した元の行（取り消しの行だけが持つ）。
     */
    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_id');
    }

    /**
     * この行を取り消した行（取り消された行だけが持つ）。
     */
    public function reversedBy(): HasOne
    {
        return $this->hasOne(self::class, 'reversal_of_id');
    }

    /**
     * 取り消しの行か。
     */
    public function isReversal(): bool
    {
        return $this->reversal_of_id !== null;
    }
}
