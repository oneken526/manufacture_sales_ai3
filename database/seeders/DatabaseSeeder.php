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
        // 最初の管理者ユーザーは、h_users.changed_by（NOT NULL, users.id参照）に
        // 自分自身以外の実行者がまだ存在しないため、Eloquentのイベント（HasHistoryLog）を
        // 経由せずrawインサートで作成し、そのうえで自分自身をchanged_byとしたh_usersの
        // 初回スナップショットを手動で1件だけ追記する。
        //
        // company_id=1は、002マスタ管理でcompaniesテーブルが作成されるまでの仮値。
        // 002実装時に、companiesのid=1相当の会社を用意するか、この値を実データに
        // 合わせて調整すること。
        $adminId = DB::table('users')->insertGetId([
            'company_id' => 1,
            'name' => 'システム管理者',
            'email' => 'admin@example.com',
            'password' => Hash::make('password'),
            'is_active' => true,
            'is_staff' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('h_users')->insert([
            'user_id' => $adminId,
            'action' => 1, // created
            'changed_by' => $adminId,
            'changed_at' => now(),
            'company_id' => 1,
            'name' => 'システム管理者',
            'email' => 'admin@example.com',
            'is_active' => true,
            'is_staff' => false,
        ]);

        $admin = User::findOrFail($adminId);

        // 以降はこの管理者を実行者としてログイン扱いにし、権限・ロールの作成を
        // HasHistoryLogトレイト経由で記録させる。
        Auth::setUser($admin);

        $this->call([
            PermissionSeeder::class,
            RoleSeeder::class,
        ]);

        $systemAdminRole = Role::where('name', 'システム管理者')->whereNull('company_id')->firstOrFail();
        UserRole::grant($admin->id, $systemAdminRole->id);

        Auth::logout();
    }
}
