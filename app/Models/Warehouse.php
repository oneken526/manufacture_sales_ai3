<?php

namespace App\Models;

use App\Enums\InventoryTransferStatus;
use App\Enums\StocktakeStatus;
use App\Enums\WarehouseType;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasActiveFlag;
use App\Models\Concerns\HasHistoryLog;
use App\Models\Concerns\HasMasterCode;
use App\Models\Concerns\ReferencedByDocuments;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * 倉庫マスタ。在庫数量は「商品×倉庫（×ロット）」単位でinventoriesが持つ（002のフェーズ5で作成、004a でロットを追加）。
 *
 * 残存在庫・移動中の在庫・実施中の棚卸がある倉庫は無効にできず、在庫の記録や伝票から参照されている倉庫は
 * 削除できない（002 で作り、004a で伝票の参照と移動中・棚卸中を足した。判定は WarehouseController）。
 */
class Warehouse extends Model
{
    use BelongsToCompany, HasActiveFlag, HasHistoryLog, HasMasterCode, ReferencedByDocuments, SoftDeletes;

    // company_id・office_id・warehouse_type・is_activeは意図的にfillableへ含めない。
    // office_idは他社の拠点IDを指定されないよう、FormRequest側でも選択肢を検証する。
    protected $fillable = [
        'code',
        'name',
    ];

    /**
     * DB の既定値と同じ初期値（1:通常。004a）。代入せずに作ったときも、変更の履歴（h_warehouses）に正しい値を残すため。
     */
    protected $attributes = [
        'warehouse_type' => 1,
    ];

    protected function casts(): array
    {
        return [
            // 1:通常 / 2:不良品（004a design.html S6）。
            'warehouse_type' => WarehouseType::class,
            'is_active' => 'boolean',
        ];
    }

    public static function masterCodePrefix(): string
    {
        return 'WH';
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class);
    }

    public function inventories(): HasMany
    {
        return $this->hasMany(Inventory::class);
    }

    /**
     * 出荷・引当に使える倉庫（通常の倉庫。不良品の倉庫を除く。004a D10・004b design.html S3）。
     *
     * 得意先・受注の出荷倉庫の選択肢、入庫の倉庫の選択肢がこの1つの条件を使う（不良品を除く条件を画面ごとに書かない）。
     * 有効・無効は見ない（選択肢では selectable() / selectableIncluding() と組み合わせる）。
     */
    public function scopeShippable(Builder $query): Builder
    {
        return $query->where($query->getModel()->getTable().'.warehouse_type', WarehouseType::Normal->value);
    }

    /**
     * 不良品の倉庫か。入庫の倉庫・004b の出荷倉庫に選べず、引当の対象にもならない（004a S6）。
     */
    public function isDefective(): bool
    {
        return $this->warehouse_type === WarehouseType::Defective;
    }

    /**
     * 在庫の記録（在庫の行）があるか。削除済みの行も数える（004a design.html S6）。
     * ある倉庫は区分を変えられない。編集画面の出し分けと入力チェックの両方で使う。
     */
    public function hasInventoryRecords(): bool
    {
        return $this->inventories()->withTrashed()->exists();
    }

    /**
     * この倉庫を参照している伝票（004a design.html S9・004b design.html S12）。削除の拒否とコード変更の制限で使う。
     * 4つの伝票は削除せず状態で取り消すため、取り消した伝票も数える。移動は移動元・移動先の両方。
     * 004b で出荷（論理削除した出荷指示も数える。伝票は残るため）・返品の明細・受注明細の出荷倉庫・受注ヘッダの既定の出荷倉庫を足した。
     * 得意先の既定の出荷倉庫はマスタどうしの参照のため数えない（倉庫の削除のときに空にする。WarehouseController）。
     *
     * @return array<string, \Illuminate\Contracts\Database\Query\Builder>
     */
    public function documentReferences(): array
    {
        return [
            '入庫' => $this->hasMany(InventoryReceipt::class),
            '在庫調整' => $this->hasMany(InventoryAdjustment::class),
            '移動（移動元）' => $this->hasMany(InventoryTransfer::class, 'from_warehouse_id'),
            '移動（移動先）' => $this->hasMany(InventoryTransfer::class, 'to_warehouse_id'),
            '棚卸' => $this->stocktakes(),
            '出荷' => $this->hasMany(Shipment::class)->withTrashed(),
            '返品の明細' => $this->hasMany(ReturnSlipDetail::class),
            '受注明細の出荷倉庫' => $this->hasMany(OrderDetail::class),
            '受注の既定の出荷倉庫' => $this->hasMany(Order::class)->withTrashed(),
        ];
    }

    public function stocktakes(): HasMany
    {
        return $this->hasMany(Stocktake::class);
    }

    /**
     * 実施中の棚卸（無ければ null）。1つの倉庫で実施中の棚卸は1つだけ（004a S8）。
     */
    public function inProgressStocktake(): ?Stocktake
    {
        return $this->stocktakes()->where('status', StocktakeStatus::InProgress->value)->first();
    }

    /**
     * 移動中の移動（この倉庫が移動元・移動先のどちらか）があるか（004a design.html S9）。ある倉庫は無効にできない。
     */
    public function hasTransfersInTransit(): bool
    {
        return InventoryTransfer::query()
            ->where('status', InventoryTransferStatus::InTransit->value)
            ->where(fn ($query) => $query->where('from_warehouse_id', $this->getKey())->orWhere('to_warehouse_id', $this->getKey()))
            ->exists();
    }

    /**
     * 実在庫数または引当残数が0でない在庫レコードが残っているか。
     * 残っている倉庫は無効化・削除できない（spec S1「倉庫マスタ」）。
     */
    public function hasRemainingStock(): bool
    {
        return $this->inventories()
            ->where(function ($query) {
                $query->where('actual_quantity', '!=', 0)
                    ->orWhere('allocated_quantity', '!=', 0);
            })
            ->exists();
    }

    protected function historyTable(): string
    {
        return 'h_warehouses';
    }

    protected function historyForeignKey(): array
    {
        return ['warehouse_id' => $this->getKey()];
    }

    protected function historySnapshot(): array
    {
        return [
            'company_id' => $this->company_id,
            'office_id' => $this->office_id,
            'code' => $this->code,
            'name' => $this->name,
            'warehouse_type' => $this->warehouse_type?->value,
            'is_active' => $this->is_active,
        ];
    }
}
