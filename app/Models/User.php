<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasHistoryLog;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'company_id', 'is_active', 'is_staff', 'office_id'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use BelongsToCompany, HasFactory, HasHistoryLog, Notifiable, SoftDeletes;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'is_staff' => 'boolean',
        ];
    }

    /**
     * 読み取り専用の関連。付与・剥奪はUserRole::grant()/revoke()を直接使う
     * （attach/detach/syncはモデルイベントを発火せずh_user_rolesに記録されないため使わない）。
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_roles')
            ->using(UserRole::class);
    }

    /**
     * 付与された全ロールの権限を合算して判定する。
     */
    public function hasPermission(string $code): bool
    {
        return $this->roles()
            ->whereHas('permissions', fn ($query) => $query->where('name', $code))
            ->exists();
    }

    protected function historyTable(): string
    {
        return 'h_users';
    }

    protected function historyForeignKey(): array
    {
        return ['user_id' => $this->getKey()];
    }

    protected function historySnapshot(): array
    {
        // passwordはセキュリティ上の理由からスナップショット対象外とする（docs/db/users.html参照）。
        return [
            'company_id' => $this->company_id,
            'name' => $this->name,
            'email' => $this->email,
            'is_active' => $this->is_active,
            'is_staff' => $this->is_staff,
            'office_id' => $this->office_id,
        ];
    }
}
