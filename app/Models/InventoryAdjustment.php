<?php

namespace App\Models;

use App\Enums\AdjustmentReason;
use App\Enums\InventoryDocumentStatus;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasDocumentNumber;
use App\Models\Concerns\HasOptimisticLock;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 在庫調整（ヘッダ）。理由を決まった区分から選ぶ1段階の伝票（004a design_adjustment.html / D7）。
 *
 * 移動の着荷確定で着いた数が少なかったときの差（移動差異）も、inventory_transfer_id 付きでここに入る。
 * 移動差異の調整は着荷確定と一体のため、単独では取り消せない。削除しないため SoftDeletes を使わない。
 */
class InventoryAdjustment extends Model
{
    use BelongsToCompany, HasDocumentNumber, HasOptimisticLock;

    // すべてサーバーが1項目ずつ明示代入する。
    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'adjustment_date' => 'date',
            'reason' => AdjustmentReason::class,
            'status' => InventoryDocumentStatus::class,
            'cancelled_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    public static function documentNumberPrefix(): string
    {
        return 'AD';
    }

    public static function documentNumberColumn(): string
    {
        return 'adjustment_no';
    }

    /**
     * 楽観ロックの1文UPDATEで書き込みを許可するカラム。経路は取り消しだけ。
     *
     * @return array<int, string>
     */
    protected function updatableWithVersion(): array
    {
        return ['status', 'cancelled_by', 'cancelled_at'];
    }

    /**
     * 移動の着荷確定で作った調整（移動差異）か。
     */
    public function isTransferShortage(): bool
    {
        return $this->inventory_transfer_id !== null;
    }

    /**
     * 取り消せる状態か（登録済で、移動差異でないとき）。棚卸の決まり・在庫の数による拒否は別に確かめる。
     */
    public function isCancellable(): bool
    {
        return $this->status === InventoryDocumentStatus::Registered && ! $this->isTransferShortage();
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class)->withTrashed();
    }

    public function transfer(): BelongsTo
    {
        return $this->belongsTo(InventoryTransfer::class, 'inventory_transfer_id');
    }

    /**
     * 明細。company_id を持たないため、必ずこの関連（＝ヘッダ）を経由して取得する。
     */
    public function details(): HasMany
    {
        return $this->hasMany(InventoryAdjustmentDetail::class)->orderBy('line_no');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by')->withTrashed();
    }
}
