<?php

namespace App\Models;

use App\Enums\InventoryTransferStatus;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasDocumentNumber;
use App\Models\Concerns\HasOptimisticLock;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 倉庫間移動（ヘッダ）。出庫 → 着荷確定の2段階（004a design_transfer.html / D8）。
 *
 * 出庫で移動元が減り、着荷確定で移動先に「出した数」が入る。着いた数が少なければ、差を移動差異の在庫調整として残す。
 * 状態は 1:移動中 → 2:着荷済。移動中のうちだけ 3:取消済 にできる。削除しないため SoftDeletes を使わない。
 */
class InventoryTransfer extends Model
{
    use BelongsToCompany, HasDocumentNumber, HasOptimisticLock;

    // すべてサーバーが1項目ずつ明示代入する。
    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'transfer_date' => 'date',
            'arrival_date' => 'date',
            'status' => InventoryTransferStatus::class,
            'cancelled_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    public static function documentNumberPrefix(): string
    {
        return 'TR';
    }

    public static function documentNumberColumn(): string
    {
        return 'transfer_no';
    }

    /**
     * 楽観ロックの1文UPDATEで書き込みを許可するカラム。経路は着荷確定と取り消し。
     *
     * @return array<int, string>
     */
    protected function updatableWithVersion(): array
    {
        return ['status', 'arrival_date', 'arrived_by', 'cancelled_by', 'cancelled_at'];
    }

    public function isInTransit(): bool
    {
        return $this->status === InventoryTransferStatus::InTransit;
    }

    public function fromWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'from_warehouse_id')->withTrashed();
    }

    public function toWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'to_warehouse_id')->withTrashed();
    }

    /**
     * 明細。company_id を持たないため、必ずこの関連（＝ヘッダ）を経由して取得する。
     */
    public function details(): HasMany
    {
        return $this->hasMany(InventoryTransferDetail::class)->orderBy('line_no');
    }

    /**
     * 着荷確定で作った移動差異の在庫調整（差の理由ごとに1枚。無ければ空）。
     */
    public function shortageAdjustments(): HasMany
    {
        return $this->hasMany(InventoryAdjustment::class)->orderBy('id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function arrivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'arrived_by')->withTrashed();
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by')->withTrashed();
    }
}
