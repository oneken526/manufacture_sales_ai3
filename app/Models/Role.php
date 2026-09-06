<?php

namespace App\Models;

use App\Models\Concerns\HasHistoryLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;

class Role extends Model
{
    use HasHistoryLog, SoftDeletes;

    protected $fillable = [
        'company_id',
        'name',
        'description',
    ];

    protected static function booted(): void
    {
        // roles.company_idはNULL=全社共通ロールを許容するため、通常モデルの
        // 「自社company_id一致」スコープ（BelongsToCompany）ではなく、
        // 「自社 または 全社共通（NULL）」を対象にする専用スコープを使う。
        static::addGlobalScope('company', function (Builder $builder) {
            if (Auth::check()) {
                $builder->where(function (Builder $query) {
                    $query->where('roles.company_id', Auth::user()->company_id)
                        ->orWhereNull('roles.company_id');
                });
            }
        });
    }

    /**
     * 読み取り専用の関連。付与・剥奪はRolePermission::create()/delete()を直接使う
     * （attach/detach/syncはモデルイベントを発火せずh_role_permissionsに記録されないため使わない）。
     */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'role_permissions')
            ->using(RolePermission::class);
    }

    /**
     * 読み取り専用の関連。付与・剥奪はUserRole::create()/delete()を直接使う
     * （attach/detach/syncはモデルイベントを発火せずh_user_rolesに記録されないため使わない）。
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_roles')
            ->using(UserRole::class);
    }

    protected function historyTable(): string
    {
        return 'h_roles';
    }

    protected function historyForeignKey(): array
    {
        return ['role_id' => $this->getKey()];
    }

    protected function historySnapshot(): array
    {
        return [
            'company_id' => $this->company_id,
            'name' => $this->name,
            'description' => $this->description,
        ];
    }
}
