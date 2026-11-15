<?php

namespace App\Models;

use App\Models\Concerns\HasHistoryLog;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * user_roles中間テーブルのピボットモデル。
 *
 * 付与・剥奪は必ずこのモデルのcreate()/delete()を直接使うこと。
 * User::roles()->attach()/detach()/sync()はEloquentのモデルイベントを
 * 発火しないため、h_user_rolesへの記録が漏れる。
 */
class UserRole extends Pivot
{
    use HasHistoryLog;

    public $incrementing = false;

    protected $table = 'user_roles';

    // role_permissions/user_rolesはcreated_atのみを持ちupdated_at列が無いため、
    // UPDATED_ATをnullにしてcreated_atだけを自動設定させる。
    const UPDATED_AT = null;

    protected $fillable = [
        'user_id',
        'role_id',
    ];

    /**
     * ロールを付与する（既に付与済みなら何もしない）。
     */
    public static function grant(int $userId, int $roleId): self
    {
        return static::firstOrCreate([
            'user_id' => $userId,
            'role_id' => $roleId,
        ]);
    }

    /**
     * ロールを剥奪する（付与されていなければ何もしない）。
     */
    public static function revoke(int $userId, int $roleId): void
    {
        static::where('user_id', $userId)
            ->where('role_id', $roleId)
            ->get()
            ->each(fn (self $pivot) => $pivot->delete());
    }

    /**
     * Pivotの標準delete()は、リレーション経由（attach等）で生成された
     * インスタンスが持つ$foreignKey/$relatedKeyに依存しており、
     * static::where(...)->get()で直接取得した本モデルには効かない
     * （deletedイベントだけ発火して行が消えない）。そのため複合キーで
     * 明示的に削除するようoverrideする。
     */
    public function delete(): int
    {
        if ($this->fireModelEvent('deleting') === false) {
            return 0;
        }

        $affected = $this->newQueryWithoutRelationships()
            ->where('user_id', $this->getAttribute('user_id'))
            ->where('role_id', $this->getAttribute('role_id'))
            ->delete();

        $this->exists = false;

        $this->fireModelEvent('deleted', false);

        return $affected;
    }

    /**
     * h_user_rolesは 1:granted / 2:revoked の2値のみ（更新は発生しない）。
     */
    protected function historyActionCode(string $event): ?int
    {
        return match ($event) {
            'created' => 1,
            'deleted' => 2,
            default => null,
        };
    }

    protected function historyTable(): string
    {
        return 'h_user_roles';
    }

    protected function historyForeignKey(): array
    {
        return [
            'user_id' => $this->user_id,
            'role_id' => $this->role_id,
        ];
    }

    protected function historySnapshot(): array
    {
        return [];
    }
}
