<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // 会社と最初の管理者ユーザーには相互の依存がある。
        //   - users.company_id は companies へのFK制約を持つため、会社が先に必要
        //   - h_companies.changed_by は users を参照するNOT NULL列のため、履歴には実行者が必要
        // そのため両方をrawインサートで作り、実行者が確定してから h_companies / h_users の
        // 初回スナップショットを手動で追記する（001の管理者ユーザーと同じ考え方）。
        $companyCode = 'CO0001';
        $companyName = '株式会社サンプル商事';

        $companyId = DB::table('companies')->insertGetId([
            'code' => $companyCode,
            'name' => $companyName,
            'is_group_company' => false,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $adminId = DB::table('users')->insertGetId([
            'company_id' => $companyId,
            'name' => 'システム管理者',
            'email' => 'admin@example.com',
            'password' => Hash::make('password'),
            'is_active' => true,
            'is_staff' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('h_companies')->insert([
            'company_id' => $companyId,
            'action' => 1, // created
            'changed_by' => $adminId,
            'changed_at' => now(),
            'code' => $companyCode,
            'name' => $companyName,
            'is_group_company' => false,
            'is_active' => true,
        ]);

        DB::table('h_users')->insert([
            'user_id' => $adminId,
            'action' => 1, // created
            'changed_by' => $adminId,
            'changed_at' => now(),
            'company_id' => $companyId,
            'name' => 'システム管理者',
            'email' => 'admin@example.com',
            'is_active' => true,
            'is_staff' => false,
        ]);

        $admin = User::findOrFail($adminId);

        // 以降はこの管理者を実行者としてログイン扱いにし、拠点・倉庫・権限・ロールの作成を
        // HasHistoryLogトレイト経由で記録させる。
        Auth::setUser($admin);

        $this->call([
            OrganizationSeeder::class,
            PermissionSeeder::class,
            RoleSeeder::class,
        ]);

        $systemAdminRole = Role::where('name', 'システム管理者')->whereNull('company_id')->firstOrFail();
        UserRole::grant($admin->id, $systemAdminRole->id);

        Auth::logout();
    }
}
