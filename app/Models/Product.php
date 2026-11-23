<?php

namespace App\Models;

use App\Enums\TaxCategory;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasActiveFlag;
use App\Models\Concerns\HasHistoryLog;
use App\Models\Concerns\HasMasterCode;
use App\Models\Concerns\ReferencedByDocuments;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * 商品マスタ。伝票明細から商品コードで参照される。
 *
 * 標準単価（standard_price）はあくまで基準値で、実際の販売単価は価格マスタ（prices）が
 * 優先する。単価決定ロジックは必ずpricesを先に参照すること（spec S5、実装は003）。
 *
 * 販売終了は物理削除ではなくis_activeをfalseにして表現する。過去の伝票が参照し続けるため。
 */
class Product extends Model
{
    use BelongsToCompany, HasActiveFlag, HasHistoryLog, HasMasterCode, ReferencedByDocuments, SoftDeletes;

    // company_id・tax_category・is_sold_by_weight・is_active・ロット管理の3列は意図的にfillableへ含めない。
    protected $fillable = [
        'code',
        'name',
        'spec',
        'unit',
        'standard_price',
        'cost_price',
        'category',
    ];

    /**
     * DB の既定値と同じ初期値（004a）。代入せずに作ったときも、変更の履歴（h_products）に正しい値を残すため。
     */
    protected $attributes = [
        'is_lot_managed' => false,
        'expiry_required' => false,
    ];

    protected function casts(): array
    {
        return [
            'standard_price' => 'decimal:2',
            'cost_price' => 'decimal:2',
            'tax_category' => TaxCategory::class,
            // 量り売りの商品だけ、伝票明細の数量に小数を入力できる（2026-11-01 ユーザー判断）。
            'is_sold_by_weight' => 'boolean',
            // ロット管理の設定（004a design.html S5）。ロット管理する商品は在庫を「商品×倉庫×ロット」で持つ。
            'is_lot_managed' => 'boolean',
            'expiry_required' => 'boolean',
            'expiry_warning_days' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public static function masterCodePrefix(): string
    {
        return 'P';
    }

    /**
     * 商品カテゴリの既存の登録値。カテゴリマスタを持たない代わりに、入力補完と検索の
     * 選択肢として使い、表記ゆれを抑える。自社分のみが対象になる（グローバルスコープ）。
     *
     * @return array<int, string>
     */
    public static function categoryOptions(): array
    {
        return static::query()
            ->whereNotNull('category')
            ->where('category', '!=', '')
            ->distinct()
            ->orderBy('category')
            ->pluck('category')
            ->all();
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * この商品に設定された価格。得意先別・全得意先共通・期間違いのレコードが複数ぶら下がる。
     */
    public function prices(): HasMany
    {
        return $this->hasMany(Price::class);
    }

    /**
     * この商品の在庫レコード（商品×倉庫）。
     *
     * 在庫が残っている商品は削除できない（価格と違い、在庫は数量という実体を持つため
     * カスケード削除しない。review RQ-8）。
     */
    public function inventories(): HasMany
    {
        return $this->hasMany(Inventory::class);
    }

    /**
     * 在庫の記録（在庫の行）があるか。削除済みの行も数える（004a design.html S5）。
     * ある商品はロット管理を切り替えられない。編集画面の出し分けと入力チェックの両方で使う。
     */
    public function hasInventoryRecords(): bool
    {
        return $this->inventories()->withTrashed()->exists();
    }

    /**
     * この商品のロット（ロット管理する商品だけが持つ。004a）。
     */
    public function lots(): HasMany
    {
        return $this->hasMany(Lot::class);
    }

    /**
     * この商品を参照している見積明細（003で追加）。
     */
    public function quotationDetails(): HasMany
    {
        return $this->hasMany(QuotationDetail::class);
    }

    /**
     * この商品を参照している受注明細（003で追加）。
     */
    public function orderDetails(): HasMany
    {
        return $this->hasMany(OrderDetail::class);
    }

    /**
     * この商品を参照している伝票明細（design.html S9①）。削除の拒否とコード変更の制限で使う。
     * 明細はソフトデリートを持たず、親の伝票を削除しても行が残るため、削除済み伝票の明細も数えられる。
     * 004a で入庫・在庫調整・移動・棚卸の明細を足した（004a design.html S9。取り消した伝票の明細も数える）。
     *
     * @return array<string, \Illuminate\Contracts\Database\Query\Builder>
     */
    public function documentReferences(): array
    {
        return [
            '見積明細' => $this->quotationDetails(),
            '受注明細' => $this->orderDetails(),
            '入庫明細' => $this->hasMany(InventoryReceiptDetail::class),
            '在庫調整明細' => $this->hasMany(InventoryAdjustmentDetail::class),
            '移動明細' => $this->hasMany(InventoryTransferDetail::class),
            '棚卸表' => $this->hasMany(StocktakeDetail::class),
        ];
    }

    protected function historyTable(): string
    {
        return 'h_products';
    }

    protected function historyForeignKey(): array
    {
        return ['product_id' => $this->getKey()];
    }

    protected function historySnapshot(): array
    {
        return [
            'company_id' => $this->company_id,
            'code' => $this->code,
            'name' => $this->name,
            'spec' => $this->spec,
            'unit' => $this->unit,
            'standard_price' => $this->standard_price,
            'cost_price' => $this->cost_price,
            'tax_category' => $this->tax_category?->value,
            'is_sold_by_weight' => $this->is_sold_by_weight,
            'is_lot_managed' => $this->is_lot_managed,
            'expiry_required' => $this->expiry_required,
            'expiry_warning_days' => $this->expiry_warning_days,
            'category' => $this->category,
            'is_active' => $this->is_active,
        ];
    }
}
