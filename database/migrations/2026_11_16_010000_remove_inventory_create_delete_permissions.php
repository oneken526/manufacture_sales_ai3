<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * inventory.create / inventory.delete を消す（004a design.html S11 / D11・D12）。
 *
 * 権限の初期データ投入（PermissionSeeder）はバックエナムの値を足すだけで、エナムから消した値の行を消さない。
 * DB に残ると、ロール画面・権限一覧に説明の無い権限が出るため、ここで消す。
 *
 * - role_permissions：2つの権限を指す行を物理削除する（付与を外す）。
 * - permissions：論理削除（deleted_at）にする。変更の履歴（h_permissions・h_role_permissions）が外部キーで
 *   この行を指しているため、物理削除はできない。Permission モデルは SoftDeletes を使うため、論理削除した行は
 *   権限一覧・ロール画面・権限の判定のどれにも出ない。
 *
 * inventory.update の行と付与は、このあと権限の初期データ投入（PermissionSeeder）→ ロールの初期データ投入（RoleSeeder）の順に
 * 流し直して行う（RoleSeeder は権限の行を探して付けるため、PermissionSeeder を先に流す。システム管理者への全権限の付与も RoleSeeder が行う）。
 * まっさらな DB（migrate:fresh）では、シーダーの前に流れるため消す行が無く、何もしない。
 */
return new class extends Migration
{
    private const REMOVED = ['inventory.create', 'inventory.delete'];

    public function up(): void
    {
        $permissionIds = DB::table('permissions')
            ->whereIn('name', self::REMOVED)
            ->whereNull('deleted_at')
            ->pluck('id');

        if ($permissionIds->isEmpty()) {
            return;
        }

        DB::table('role_permissions')->whereIn('permission_id', $permissionIds)->delete();

        DB::table('permissions')
            ->whereIn('id', $permissionIds)
            ->update(['deleted_at' => now(), 'updated_at' => now()]);
    }

    /**
     * 2つの権限の行を戻し、inventory.update を持つロールに付け直す（消す前は倉庫担当とシステム管理者が持っていた）。
     */
    public function down(): void
    {
        DB::table('permissions')
            ->whereIn('name', self::REMOVED)
            ->whereNotNull('deleted_at')
            ->update(['deleted_at' => null, 'updated_at' => now()]);

        $restoredIds = DB::table('permissions')->whereIn('name', self::REMOVED)->pluck('id');
        $updateId = DB::table('permissions')->where('name', 'inventory.update')->value('id');

        if ($updateId === null) {
            return;
        }

        $roleIds = DB::table('role_permissions')->where('permission_id', $updateId)->pluck('role_id');

        foreach ($roleIds as $roleId) {
            foreach ($restoredIds as $permissionId) {
                DB::table('role_permissions')->insertOrIgnore([
                    'role_id' => $roleId,
                    'permission_id' => $permissionId,
                    'created_at' => now(),
                ]);
            }
        }
    }
};
