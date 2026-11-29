<?php

namespace App\Models;

use App\Enums\DetailType;
use App\Enums\OrderAllocationStatus;
use App\Enums\OrderShipmentStatus;
use App\Enums\OrderStatus;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasDocumentNumber;
use App\Models\Concerns\HasOptimisticLock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;

/**
 * 受注（ヘッダ）。明細はorder_detailsが持つ。
 *
 * 伝票はh_*履歴テーブルを持たない。受注の追跡はorder_status_historiesが担い、ステータスを
 * 変える経路をApp\Services\OrderStatusServiceの1つに集約して記録漏れを防ぐ（design.html S4）。
 *
 * 確定済みの受注を編集するには、いったん「作成中へ戻す」を経由させる（D12）。受注確定のまま
 * 内容を書き換えられる設計にしないのは、変更履歴が残らず、与信チェックも通らなくなるため。
 */
class Order extends Model
{
    use BelongsToCompany, HasDocumentNumber, HasOptimisticLock, SoftDeletes;

    /*
     * company_id・order_no・quotation_id・status・金額3列・credit_exceeded_amount・versionは
     * 意図的にfillableへ含めない。いずれも画面からの入力ではなくサーバーが決めて書き込む値のため。
     * 004b の引当状況・出荷状況（allocation_status・shipment_status）も明細の数から決め直す値のため含めない。
     */
    protected $fillable = [
        'customer_id',
        'staff_id',
        'order_date',
        'delivery_date',
        'delivery_address_id',
        // 既定の出荷倉庫（004b design.html S3）。選択肢の検証は受注の FormRequest が行う。
        'warehouse_id',
    ];

    protected function casts(): array
    {
        return [
            'order_date' => 'date',
            'delivery_date' => 'date',
            'status' => OrderStatus::class,
            'allocation_status' => OrderAllocationStatus::class,
            'shipment_status' => OrderShipmentStatus::class,
            // decimalキャストは文字列を返す。floatへ通すと丸め誤差が混入するためそのまま扱う（S3）。
            'subtotal_amount' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'credit_exceeded_amount' => 'decimal:2',
            'version' => 'integer',
        ];
    }

    /**
     * 伝票番号の接頭辞（design.html S2 / D5）。
     */
    public static function documentNumberPrefix(): string
    {
        return 'SO';
    }

    /**
     * 伝票番号を保持するカラム名。
     */
    public static function documentNumberColumn(): string
    {
        return 'order_no';
    }

    /**
     * 楽観ロックの1文UPDATEで書き込みを許可するカラム（003 review RQ-2）。
     *
     * 呼び出し経路は3つで、どれもこの範囲に収まる。
     *   編集保存（OrderController::update）       … 得意先・担当者・受注日・納期・納品先・出荷倉庫・金額3列
     *   ステータス変更（OrderStatusService）     … status・credit_exceeded_amount（受注確定時の与信超過額）
     *   進み具合の決め直し（OrderProgress）       … allocation_status・shipment_status（004b）
     * 決め直しは、受注をロックした操作の最後にロック後の今の version で呼ぶ。004b の引当・出荷の操作は
     * この更新で受注の version を＋1する（受注の数・状況が変わる操作は version を進める。004b design.html S11）。
     * company_id・order_no・quotation_id・version は含めない。
     *
     * @return array<int, string>
     */
    protected function updatableWithVersion(): array
    {
        return [
            'customer_id',
            'staff_id',
            'order_date',
            'delivery_date',
            'delivery_address_id',
            'warehouse_id',
            'subtotal_amount',
            'tax_amount',
            'total_amount',
            'status',
            'credit_exceeded_amount',
            'allocation_status',
            'shipment_status',
        ];
    }

    /**
     * 出荷が始まったか（004b design.html S2）：取り消していない出荷（出荷指示済・出荷済）が1件でもある、または区分1のどれかの行の
     * 出荷済数が0でない。受注詳細のボタンの条件・作成中へ戻す／キャンセル（OrderReverter）・打ち切り（OrderCloser）が同じものを使う。
     * DB の今の値で確かめる（ロックした受注で呼べばロック後の値になる）。
     */
    public function hasShipmentStarted(): bool
    {
        return $this->shipments()->exists()
            || $this->details()
                ->where('detail_type', DetailType::Product->value)
                ->where('shipped_quantity', '>', 0)
                ->exists();
    }

    /**
     * この受注の出荷に対する返品（新しい順。取り消した出荷指示の返品は無い。004b design_order.html「受注詳細」）。
     */
    public function returnSlips(): HasManyThrough
    {
        return $this->hasManyThrough(ReturnSlip::class, Shipment::class, 'order_id', 'shipment_id')
            ->orderByDesc('returns.return_date')
            ->orderByDesc('returns.id');
    }

    /**
     * 打ち切りの記録（新しい順。004b design.html S8）。
     */
    public function detailClosings(): HasManyThrough
    {
        return $this->hasManyThrough(OrderDetailClosing::class, OrderDetail::class)
            ->orderByDesc('order_detail_closings.closed_at')
            ->orderByDesc('order_detail_closings.id');
    }

    /**
     * 区分1の明細（読み込み済みの details から。画面のボタンの条件に使う）。
     *
     * @return Collection<int, OrderDetail>
     */
    public function productDetails(): Collection
    {
        return $this->details->filter(fn (OrderDetail $detail) => $detail->detail_type === DetailType::Product)->values();
    }

    /**
     * 未引当の数が残っている区分1の行があるか（受注詳細の「在庫引当」を出す条件。004b design_order.html）。
     */
    public function hasUnallocatedLines(): bool
    {
        return $this->productDetails()->contains(fn (OrderDetail $detail) => bccomp($detail->unallocatedQuantity(), '0', 2) > 0);
    }

    /**
     * 指示していない引当がある区分1の行（受注詳細の「引当解除」を出す条件。details.allocations を読み込んでおく）。
     *
     * @return Collection<int, OrderDetail>
     */
    public function detailsWithReleasableAllocation(): Collection
    {
        return $this->productDetails()->filter(fn (OrderDetail $detail) => bccomp($detail->releasableQuantity(), '0', 2) > 0)->values();
    }

    /**
     * 引当の行数・合計（区分1で引当数が0でない行。作成中へ戻す・キャンセルの確認の文に出す。details を読み込んでおく）。
     *
     * @return array{lines: int, total: string}
     */
    public function allocatedTotals(): array
    {
        $lines = $this->productDetails()->filter(fn (OrderDetail $detail) => bccomp((string) $detail->allocated_quantity, '0', 2) > 0);

        return [
            'lines' => $lines->count(),
            'total' => $lines->reduce(fn (string $sum, OrderDetail $detail) => bcadd($sum, (string) $detail->allocated_quantity, 2), '0.00'),
        ];
    }

    /**
     * 外せる引当（指示していない分）の行数・合計（引当解除の確認の文に出す。details.allocations を読み込んでおく）。
     *
     * @return array{lines: int, total: string}
     */
    public function releasableTotals(): array
    {
        $lines = $this->detailsWithReleasableAllocation();

        return [
            'lines' => $lines->count(),
            'total' => $lines->reduce(fn (string $sum, OrderDetail $detail) => bcadd($sum, $detail->releasableQuantity(), 2), '0.00'),
        ];
    }

    /**
     * 打ち切りの画面を開けない理由（開ければ null。004b design_order.html「打ち切り」）：受注確定・出荷が始まっている・
     * 受注残のある区分1の行がある。受注詳細のボタンの出し分け・打ち切りの画面・OrderCloser が同じ判定を使う（details を読み込んでおく）。
     */
    public function closingRejectReason(): ?string
    {
        if ($this->status !== OrderStatus::Confirmed) {
            return sprintf('「%s」の受注は打ち切れません。', $this->status->label());
        }

        if (! $this->hasShipmentStarted()) {
            return 'まだ出荷が始まっていない受注は、打ち切りではなくキャンセルしてください。';
        }

        if (! $this->productDetails()->contains(fn (OrderDetail $detail) => bccomp($detail->remainingQuantity(), '0', 2) > 0)) {
            return '受注残のある行がありません。';
        }

        return null;
    }

    /**
     * 指示していない引当がある倉庫のID（受注詳細の「＋ 出荷指示」を倉庫ごとに出す。details.allocations.inventory を読み込んでおく）。
     *
     * @return array<int, int>
     */
    public function instructableWarehouseIds(): array
    {
        return $this->productDetails()
            ->flatMap(fn (OrderDetail $detail) => $detail->allocations)
            ->filter(fn (InventoryAllocation $allocation) => bccomp($allocation->uninstructed_quantity, '0', 2) > 0)
            ->map(fn (InventoryAllocation $allocation) => (int) $allocation->inventory->warehouse_id)
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * 受注の入力で選べる出荷倉庫（004b design.html S3）：有効な通常の倉庫と、編集する受注がすでに持っている倉庫
     * （ヘッダ・明細。無効にしたあとでも選択肢に残す）。画面の選択肢と FormRequest の検証が同じ範囲を使う。
     */
    public static function shippingWarehouseOptions(?self $order): Builder
    {
        $currentIds = [];

        if ($order?->exists) {
            $currentIds = $order->details()->whereNotNull('warehouse_id')->pluck('warehouse_id')->all();

            if ($order->warehouse_id !== null) {
                $currentIds[] = $order->warehouse_id;
            }
        }

        return Warehouse::query()
            ->shippable()
            ->selectableIncluding(array_values(array_unique(array_map('intval', $currentIds))))
            ->orderBy('code');
    }

    /**
     * 出荷倉庫が入っていない区分1の行の行番号（004b design.html S3）。受注確定はこれが空のときだけできる。
     *
     * @return array<int, int>
     */
    public function lineNosWithoutWarehouse(): array
    {
        return $this->details()
            ->where('detail_type', DetailType::Product->value)
            ->whereNull('warehouse_id')
            ->orderBy('line_no')
            ->pluck('line_no')
            ->map(fn ($lineNo) => (int) $lineNo)
            ->all();
    }

    /**
     * 編集できるか。作成中のときだけ（D12）。
     *
     * 受注確定のときは編集ボタンを出さず「内容を変更するには作成中へ戻してください」と案内する。
     * 詳細画面の出し分けとサーバー側の拒否で同じ判定を使うため、条件をここへ置く。
     */
    public function isEditable(): bool
    {
        return $this->status === OrderStatus::Draft;
    }

    /**
     * 削除できるか。作成中のときだけ。確定後は削除ではなくキャンセルを使う（伝票として残すため）。
     */
    public function isDeletable(): bool
    {
        return $this->status === OrderStatus::Draft;
    }

    /**
     * 与信限度額を超えて確定されたか。一覧の警告バッジと「与信超過のみ」の抽出に使う（D8）。
     */
    public function hasCreditExceeded(): bool
    {
        return $this->credit_exceeded_amount !== null;
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * 変換元の見積。直接受注はNULL。
     */
    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * 既定の出荷倉庫（004b design.html S3）。区分1の行の出荷倉庫の初期値。無効・削除した倉庫も表示できるよう withTrashed。
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class)->withTrashed();
    }

    /**
     * この受注の出荷（004b）。取り消した出荷指示（論理削除）は含まない。新しい順。
     */
    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class)->orderByDesc('id');
    }

    /**
     * 納品先。customer_delivery_addressesはcompany_idを持たないため、選択肢の取得と検証は
     * 必ず親の得意先を経由する（002の納品先と同じ扱い）。
     */
    public function deliveryAddress(): BelongsTo
    {
        return $this->belongsTo(CustomerDeliveryAddress::class, 'delivery_address_id');
    }

    /**
     * 担当者（usersのうちis_staffがtrueの行）。
     */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'staff_id');
    }

    /**
     * 受注明細。表示順（line_no）で並べる。
     */
    public function details(): HasMany
    {
        return $this->hasMany(OrderDetail::class)->orderBy('line_no');
    }

    /**
     * ステータス変更履歴。画面では変更日時の降順で見せる（追記のみ・更新しない）。
     */
    public function statusHistories(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->orderByDesc('changed_at')->orderByDesc('id');
    }
}
