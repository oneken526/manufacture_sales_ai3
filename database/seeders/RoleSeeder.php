<?php

namespace Database\Seeders;

use App\Enums\PermissionCode;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RolePermission;
use Illuminate\Database\Seeder;

/**
 * 初期ロールを作成する。具体的な権限割り当ては002以降の機能確定後に追加していく想定のため、
 * ここではシステム管理者に全権限（001時点で定義済みの権限コードのみ）を割り当てるに留める。
 * 実行前にAuth::setUser()等で実行者（changed_by）を設定しておくこと。
 */
class RoleSeeder extends Seeder
{
    public function run(): void
    {
        // 全社共通ロール（company_id = null）とする。会社固有ロールとして扱うべきかはspec Q1未確定のため、
        // フェーズ4（ロール管理画面）で方針が固まり次第、この初期値も見直す。
        $admin = Role::firstOrCreate(
            ['name' => 'システム管理者', 'company_id' => null],
            ['description' => '全機能にアクセス可能な管理者ロール']
        );

        foreach (PermissionCode::cases() as $code) {
            $permission = Permission::where('name', $code->value)->firstOrFail();
            RolePermission::grant($admin->id, $permission->id);
        }

        Role::firstOrCreate(
            ['name' => '営業担当', 'company_id' => null],
            ['description' => '一般の営業担当者ロール']
        );

        Role::firstOrCreate(
            ['name' => '営業マネージャー', 'company_id' => null],
            ['description' => '承認者を兼ねる営業マネージャーロール']
        );
    }
}
