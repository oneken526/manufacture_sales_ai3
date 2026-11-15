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
 * 拠点マスタ。会社に属する事業所・店舗を表す。
 *
 * 拠点に紐づくユーザー・倉庫のcompany_idは、拠点自身のcompany_idと必ず一致させる
 * （所属会社は画面で選択させず、常にログインユーザーの会社を自動設定するため自然に一致する）。
 */
class Office extends Model
{
    use BelongsToCompany, HasActiveFlag, HasHistoryLog, HasMasterCode, SoftDeletes;

    // company_id・is_activeは意図的にfillableへ含めない。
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
        return 'OF';
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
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
        return 'h_offices';
    }

    protected function historyForeignKey(): array
    {
        return ['office_id' => $this->getKey()];
    }

    protected function historySnapshot(): array
    {
        return [
            'company_id' => $this->company_id,
            'code' => $this->code,
            'name' => $this->name,
            'is_active' => $this->is_active,
        ];
    }
}
