<?php

namespace App\Models;

use App\Enums\InventoryDocumentStatus;
use App\Enums\ReceiptType;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasDocumentNumber;
use App\Models\Concerns\HasOptimisticLock;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 入庫（ヘッダ）。登録した時点で在庫が増える1段階の伝票（004a design_receipt.html / D6）。
 *
 * 登録したあとは直さない。間違えたら取り消して登録し直す。削除しないため SoftDeletes を使わない。
 * 在庫の数は在庫を動かすサービス（StockMovementService）が動かす。
 */
class InventoryReceipt extends Model
{
    use BelongsToCompany, HasDocumentNumber, HasOptimisticLock;

    // すべてサーバーが1項目ずつ明示代入する（company_id・番号・状態・登録者は画面から受け取らない）。
    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'receipt_date' => 'date',
            'receipt_type' => ReceiptType::class,
            'status' => InventoryDocumentStatus::class,
            'cancelled_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    public static function documentNumberPrefix(): string
    {
        return 'RC';
    }

    public static function documentNumberColumn(): string
    {
        return 'receipt_no';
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
     * 取り消せる状態か（登録済のときだけ）。棚卸の決まり・在庫の数による拒否は別に確かめる（design.html S7）。
     */
    public function isCancellable(): bool
    {
        return $this->status === InventoryDocumentStatus::Registered;
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class)->withTrashed();
    }

    /**
     * 明細。company_id を持たないため、必ずこの関連（＝ヘッダ）を経由して取得する。
     */
    public function details(): HasMany
    {
        return $this->hasMany(InventoryReceiptDetail::class)->orderBy('line_no');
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
