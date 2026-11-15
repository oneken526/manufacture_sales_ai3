<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasActiveFlag;
use App\Models\Concerns\HasHistoryLog;
use App\Models\Concerns\HasMasterCode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * 倉庫マスタ。在庫数量は「商品×倉庫」単位でinventoriesが持つ（002のフェーズ5で作成）。
 *
 * 残存在庫がある倉庫は無効化・削除できないという制限があるが、inventoriesテーブルが
 * 存在するフェーズ5で有効化する。
 */
class Warehouse extends Model
{
    use BelongsToCompany, HasActiveFlag, HasHistoryLog, HasMasterCode, SoftDeletes;

    // company_id・office_id・is_activeは意図的にfillableへ含めない。
    // office_idは他社の拠点IDを指定されないよう、FormRequest側でも選択肢を検証する。
    protected $fillable = [
        'code',
        'name',
    ];

    protected function casts(): array
    {
        return [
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
            'is_active' => $this->is_active,
        ];
    }
}
