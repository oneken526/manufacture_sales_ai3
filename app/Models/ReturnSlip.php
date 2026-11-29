<?php

namespace App\Models;

use App\Enums\InventoryDocumentStatus;
use App\Enums\ReturnReason;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasDocumentNumber;
use App\Models\Concerns\HasOptimisticLock;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 返品（ヘッダ。テーブル returns）。登録した時点で在庫に入る1段階の伝票で、1つの出荷に対して登録する
 * （004b design.html S9 / D10）。クラス名は PHP の予約語 return を避けて ReturnSlip にした。
 *
 * 登録したあとは直さない。間違えたら取り消して登録し直す（状態で表し、削除しない）。元の受注は変えない。
 * 状態は 004a の入庫・在庫調整と同じ InventoryDocumentStatus（1 登録済・2 取消済）。
 */
class ReturnSlip extends Model
{
    use BelongsToCompany, HasDocumentNumber, HasOptimisticLock;

    protected $table = 'returns';

    // すべてサーバーが1項目ずつ明示代入する。
    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'return_date' => 'date',
            'reason' => ReturnReason::class,
            'status' => InventoryDocumentStatus::class,
            'cancelled_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    public static function documentNumberPrefix(): string
    {
        return 'RT';
    }

    public static function documentNumberColumn(): string
    {
        return 'return_no';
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
     * 取り消せる状態か（登録済のときだけ）。棚卸の決まり・在庫の数による拒否は別に確かめる（S9）。
     */
    public function isCancellable(): bool
    {
        return $this->status === InventoryDocumentStatus::Registered;
    }

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class)->withTrashed();
    }

    /**
     * 明細。company_id を持たないため、必ずこの関連（＝ヘッダ）を経由して取得する。
     */
    public function details(): HasMany
    {
        return $this->hasMany(ReturnSlipDetail::class, 'return_id')->orderBy('line_no');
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
