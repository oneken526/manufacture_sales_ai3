<?php

namespace App\Models;

use App\Enums\StocktakeStatus;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasDocumentNumber;
use App\Models\Concerns\HasOptimisticLock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 実地棚卸（ヘッダ）。開始 → 実数の入力 → 差の確認 → 確定（004a design_stocktake.html / D9）。
 *
 * 実施中のあいだは、その倉庫の実物が動く操作を在庫を動かすサービスが止める（design.html S8）。
 * 確定した棚卸は、その倉庫の伝票の日付と取り消しの決まりの基準になる（design.html S7）。
 * 削除しない伝票のため SoftDeletes を使わない（取りやめは状態で表す）。
 */
class Stocktake extends Model
{
    use BelongsToCompany, HasDocumentNumber, HasOptimisticLock;

    // company_id・番号・状態・登録者などはサーバーが決めるため、fillable に含めない。
    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'stocktake_date' => 'date',
            'status' => StocktakeStatus::class,
            'confirmed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    public static function documentNumberPrefix(): string
    {
        return 'ST';
    }

    public static function documentNumberColumn(): string
    {
        return 'stocktake_no';
    }

    /**
     * 楽観ロックの1文UPDATEで書き込みを許可するカラム。確定と取りやめの2つの経路だけ。
     * 実数の保存は棚卸表の行だけを更新し、ヘッダの version を上げない（design_stocktake.html）。
     *
     * @return array<int, string>
     */
    protected function updatableWithVersion(): array
    {
        return [
            'status',
            'confirmed_by',
            'confirmed_at',
            'cancelled_by',
            'cancelled_at',
        ];
    }

    public function isInProgress(): bool
    {
        return $this->status === StocktakeStatus::InProgress;
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class)->withTrashed();
    }

    /**
     * 棚卸表の行。company_id を持たないため、必ずこの関連（＝ヘッダ）を経由して取得する。
     */
    public function details(): HasMany
    {
        return $this->hasMany(StocktakeDetail::class)->orderBy('line_no');
    }

    public function startedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by')->withTrashed();
    }

    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by')->withTrashed();
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by')->withTrashed();
    }

    /**
     * 一覧・詳細の進み具合（入力済の行数・全行数）と、確定済の「差のあった行数」を数える列を足す。
     */
    public function scopeWithProgress(Builder $query): Builder
    {
        return $query->withCount([
            'details as details_count',
            'details as counted_count' => fn (Builder $detail) => $detail->whereNotNull('counted_quantity'),
            'details as difference_count' => fn (Builder $detail) => $detail->whereColumn('counted_quantity', '!=', 'book_quantity'),
        ]);
    }

    public function scopeInProgress(Builder $query): Builder
    {
        return $query->where('status', StocktakeStatus::InProgress->value);
    }

    /**
     * その倉庫で最後に確定した棚卸（design_stocktake.html「テーブルと保存するカラム」の注記）。
     *
     * 状態が確定済の棚卸のうち棚卸日が最も新しいもの（同じ日なら確定日時が新しいもの）。
     * 伝票の日付の決まり（棚卸日以降）と取り消しの決まり（棚卸を開始する前に登録した伝票は不可）が使う。
     */
    public static function latestConfirmedFor(Warehouse $warehouse): ?self
    {
        return static::query()
            ->where('warehouse_id', $warehouse->getKey())
            ->where('status', StocktakeStatus::Confirmed->value)
            ->orderByDesc('stocktake_date')
            ->orderByDesc('confirmed_at')
            ->orderByDesc('id')
            ->first();
    }
}
