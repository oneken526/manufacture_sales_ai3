<?php

namespace App\Models;

use App\Enums\InventoryDocumentStatus;
use App\Enums\LotExpiryStatus;
use App\Enums\ShipmentStatus;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasDocumentNumber;
use App\Models\Concerns\HasOptimisticLock;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * 出荷（ヘッダ）。出荷指示 → 出荷確定の2段階で、1つの出荷＝1受注×1倉庫（004b design.html S7 / D6・D16）。
 *
 * 在庫が動くのは確定のときだけ（在庫を動かすサービスの ship）。確定前の出荷指示は取り消すと論理削除
 * （明細は残す）。出荷確定の取り消しは、確定数を指示数とする出荷指示済に戻す（S8）。
 * 状態・数を変えるのは出荷のサービス（ShipmentInstructor・ShipmentConfirmer）だけ。
 */
class Shipment extends Model
{
    use BelongsToCompany, HasDocumentNumber, HasOptimisticLock, SoftDeletes;

    // すべてサーバーが1項目ずつ明示代入する（company_id・番号・状態・受注・倉庫・指示した人は画面から受け取らない）。
    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'planned_shipment_date' => 'date',
            'shipment_date' => 'date',
            'status' => ShipmentStatus::class,
            'confirmed_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    public static function documentNumberPrefix(): string
    {
        return 'SH';
    }

    public static function documentNumberColumn(): string
    {
        return 'shipment_no';
    }

    /**
     * 楽観ロックの1文UPDATEで書き込みを許可するカラム。
     *
     * 経路は出荷のサービスだけで、どれもロックした出荷の version で呼ぶ。
     *   出荷指示の修正     … planned_shipment_date・delivery_address_id・note
     *   出荷確定           … status・shipment_date・confirmed_by・confirmed_at
     *   出荷確定の取り消し … status・shipment_date・confirmed_by・confirmed_at（空に戻す）
     *   出荷指示の取り消し … deleted_by・deleted_at（論理削除）
     *
     * @return array<int, string>
     */
    protected function updatableWithVersion(): array
    {
        return [
            'planned_shipment_date',
            'delivery_address_id',
            'note',
            'status',
            'shipment_date',
            'confirmed_by',
            'confirmed_at',
            'deleted_by',
            'deleted_at',
        ];
    }

    public function isInstructed(): bool
    {
        return $this->status === ShipmentStatus::Instructed;
    }

    public function isShipped(): bool
    {
        return $this->status === ShipmentStatus::Shipped;
    }

    /**
     * 出荷指示済で、期限切れのロットの行を含むか（一覧・詳細のバッジ。今日で判定。details.inventory.lot.product を読み込んでおく）。
     * 出荷確定はこのままでは通らない（004b design.html S7 / D8）。
     */
    public function hasExpiredLot(): bool
    {
        return $this->isInstructed() && $this->details->contains(
            fn (ShipmentDetail $detail) => $detail->inventory?->lot?->expiryStatus() === LotExpiryStatus::Expired
        );
    }

    /**
     * 返品できる数が残っている明細があるか（出荷済のときだけ。出荷詳細の「＋ 返品」と返品の登録の画面を開ける条件。S9）。
     * 画面で使うときは details.returnDetails.returnSlip を読み込んでおく。
     */
    public function hasReturnableQuantity(): bool
    {
        return $this->isShipped() && $this->details->contains(
            fn (ShipmentDetail $detail) => bccomp($detail->returnableQuantity(), '0', 2) > 0
        );
    }

    /**
     * 取り消していない返品があるか。ある出荷は確定を取り消せない（先に返品を取り消す。S7）。
     */
    public function hasActiveReturns(): bool
    {
        return $this->returns()->where('status', InventoryDocumentStatus::Registered->value)->exists();
    }

    /**
     * 受注。完了・キャンセルになっても出荷は残るため、論理削除の受注も引ける形にしておく。
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class)->withTrashed();
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class)->withTrashed();
    }

    public function deliveryAddress(): BelongsTo
    {
        return $this->belongsTo(CustomerDeliveryAddress::class, 'delivery_address_id');
    }

    /**
     * 明細。company_id を持たないため、必ずこの関連（＝ヘッダ）を経由して取得する。
     */
    public function details(): HasMany
    {
        return $this->hasMany(ShipmentDetail::class)->orderBy('line_no');
    }

    /**
     * この出荷に対する返品。新しい順。
     */
    public function returns(): HasMany
    {
        return $this->hasMany(ReturnSlip::class)->orderByDesc('return_date')->orderByDesc('id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by')->withTrashed();
    }

    public function deletedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by')->withTrashed();
    }
}
