<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasHistoryLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Role extends Model
{
    use BelongsToCompany, HasHistoryLog, SoftDeletes;

    /**
     * roles.company_idはNULL=全社共通ロールを許容するため、絞り込みは
     * 「自社 または 全社共通（NULL）」とする。自社分のみに絞ると初期ロールが一覧から消える。
     */
    protected static function companyScopeIncludesShared(): bool
    {
        return true;
    }

    // company_idは意図的にfillableへ含めない。リクエスト由来の一括代入で他社のIDを
    // 指定されるのを防ぐため、コントローラー・シーダーで明示的に代入する。
    protected $fillable = [
        'name',
        'description',
    ];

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
