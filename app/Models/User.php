<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasActiveFlag;
use App\Models\Concerns\HasHistoryLog;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

// company_id と is_active は意図的にfillableへ含めない。リクエスト由来の一括代入で
// 他社への所属や有効/無効を書き換えられるのを防ぐため、明示的に代入する。
#[Fillable(['name', 'email', 'password', 'is_staff', 'office_id'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use BelongsToCompany, HasActiveFlag, HasFactory, HasHistoryLog, Notifiable, SoftDeletes;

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
     * 伝票の担当者セレクトに出す候補（003 issues Q1の決定A）。
     *
     * 「有効な担当者 ＋ 編集時は無効化された現在値」を返す。選択肢を有効なものだけに絞ると、
     * 担当者が後から無効化（退職）された見積を開いたときにその担当者が選択肢から消え、
     * 更新できなくなるため（002の5マスタと同じ考え方）。
     *
     * HasActiveFlagのscopeSelectable()はis_activeと現在値だけを扱い担当者フラグの条件を
     * 持たないため、それを内側で使いつつis_staffの条件を足してこのスコープへ閉じ込める。
     * 「有効 または 現在値」というOR条件を呼び出し側に書かせると括り方を誤りやすく、
     * 誤ると担当者フラグが立たないユーザーまで選択肢に出てしまう。
     *
     * 画面のセレクトボックスとサーバー側の検証が必ず同じ範囲になるよう、両方からこれを呼ぶこと
     * （002のレビューRQ-2で、画面は絞っているのに検証が全件を許容していた不整合が見つかっている）。
     *
     * 並び順はusersにコード列が無いため氏名順になる（他マスタはコード順）。
     */
    public function scopeSelectableStaff(Builder $query, ?int $currentId = null): Builder
    {
        return $query->selectable($currentId)->where('is_staff', true);
    }

    /**
     * 読み取り専用の関連。付与・剥奪はUserRole::grant()/revoke()を直接使う
     * （attach/detach/syncはモデルイベントを発火せずh_user_rolesに記録されないため使わない）。
     */
    /**
     * 所属拠点（002で追加）。未所属を許容するためNULL可。
     */
    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class);
    }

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
