<?php

namespace App\Models;

use App\Models\Concerns\HasActiveFlag;
use App\Models\Concerns\HasHistoryLog;
use App\Models\Concerns\HasMasterCode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * 会社マスタ。マルチ会社の起点そのものであるため、companiesだけはcompany_id列を持たず
 * BelongsToCompanyも適用しない。
 *
 * 参照範囲の制御はCompanyController内でのみ行う（company.manage_allを持たないユーザーには
 * 自社1件へ絞り込む）。この例外を他のマスタへ波及させないこと。
 */
class Company extends Model
{
    use HasActiveFlag, HasHistoryLog, HasMasterCode, SoftDeletes;

    // is_group_company・is_activeは意図的にfillableへ含めない（チェックボックス由来の値は
    // コントローラーで明示的に代入する）。
    protected $fillable = [
        'code',
        'name',
    ];

    protected function casts(): array
    {
        return [
            'is_group_company' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public static function masterCodePrefix(): string
    {
        return 'CO';
    }

    public function offices(): HasMany
    {
        return $this->hasMany(Office::class);
    }

    public function warehouses(): HasMany
    {
        return $this->hasMany(Warehouse::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    protected function historyTable(): string
    {
        return 'h_companies';
    }

    protected function historyForeignKey(): array
    {
        return ['company_id' => $this->getKey()];
    }

    protected function historySnapshot(): array
    {
        return [
            'code' => $this->code,
            'name' => $this->name,
            'is_group_company' => $this->is_group_company,
            'is_active' => $this->is_active,
        ];
    }
}
