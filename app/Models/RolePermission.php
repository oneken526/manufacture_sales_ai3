<?php

namespace App\Models;

use App\Models\Concerns\HasHistoryLog;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * role_permissions中間テーブルのピボットモデル。
 *
 * 付与・剥奪は必ずこのモデルのcreate()/delete()を直接使うこと。
 * Role::permissions()->attach()/detach()/sync()はEloquentのモデルイベントを
 * 発火しないため、h_role_permissionsへの記録が漏れる。
 */
class RolePermission extends Pivot
{
    use HasHistoryLog;

    public $incrementing = false;

    protected $table = 'role_permissions';

    // role_permissions/user_rolesはcreated_atのみを持ちupdated_at列が無いため、
    // UPDATED_ATをnullにしてcreated_atだけを自動設定させる。
    const UPDATED_AT = null;

    protected $fillable = [
        'role_id',
        'permission_id',
    ];

    /**
     * 権限を付与する（既に付与済みなら何もしない）。
     */
    public static function grant(int $roleId, int $permissionId): self
    {
        return static::firstOrCreate([
            'role_id' => $roleId,
            'permission_id' => $permissionId,
        ]);
    }

    /**
     * 権限を剥奪する（付与されていなければ何もしない）。
     */
    public static function revoke(int $roleId, int $permissionId): void
    {
        static::where('role_id', $roleId)
            ->where('permission_id', $permissionId)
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
            ->where('role_id', $this->getAttribute('role_id'))
            ->where('permission_id', $this->getAttribute('permission_id'))
            ->delete();

        $this->exists = false;

        $this->fireModelEvent('deleted', false);

        return $affected;
    }

    /**
     * h_role_permissionsは 1:granted / 2:revoked の2値のみ（更新は発生しない）。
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
        return 'h_role_permissions';
    }

    protected function historyForeignKey(): array
    {
        return [
            'role_id' => $this->role_id,
            'permission_id' => $this->permission_id,
        ];
    }

    protected function historySnapshot(): array
    {
        return [];
    }
}
