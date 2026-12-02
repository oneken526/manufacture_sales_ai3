<?php

namespace Tests\Feature;

use App\Enums\PermissionCode;
use App\Models\Permission;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * 権限のシーダーは、PermissionCode enum（コード側が正）を permissions へ同期する。
 * 無い行は作り、既にある行の説明もコードの値に合わせる（2026-12-02）。説明が同じ行は保存しない。
 */
class PermissionSeederTest extends TestCase
{
    use RefreshDatabase;

    private User $executor;

    protected function setUp(): void
    {
        parent::setUp();

        $companyId = DB::table('companies')->insertGetId([
            'code' => 'CO0001', 'name' => 'テスト株式会社', 'is_group_company' => false, 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->executor = User::withoutEvents(fn () => User::factory()->create(['company_id' => $companyId]));
        // シーダーは画面の外で動くため、変更の履歴の実行者は Auth::setUser() で決める。
        Auth::setUser($this->executor);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // 既にある行の説明が古いとき：コードの値に直り、h_permissions に更新の行が1行増える（実行者は Auth::setUser() の人）
    public function test_outdated_description_is_updated_with_history(): void
    {
        $this->seed(PermissionSeeder::class);
        $permission = Permission::query()->where('name', PermissionCode::OrderUpdate->value)->firstOrFail();
        // 004b より前の説明に戻す（履歴を残さないよう DB へ直接）。
        DB::table('permissions')->where('id', $permission->id)->update(['description' => '受注の更新・ステータス変更']);
        $histories = DB::table('h_permissions')->count();

        $this->seed(PermissionSeeder::class);

        $this->assertSame(PermissionCode::OrderUpdate->description(), $permission->refresh()->description);
        $this->assertSame($histories + 1, DB::table('h_permissions')->count(), '説明が変わった行だけ履歴が増える');
        $latest = DB::table('h_permissions')->orderByDesc('id')->first();
        $this->assertSame([$permission->id, 2, $this->executor->id, PermissionCode::OrderUpdate->description()],
            [(int) $latest->permission_id, (int) $latest->action, (int) $latest->changed_by, $latest->description]);
    }

    // すべて最新のとき：もう一度流しても、h_permissions の件数も updated_at も変わらない
    public function test_rerun_changes_nothing_when_all_descriptions_are_current(): void
    {
        Carbon::setTestNow('2026-12-01 10:00:00');
        $this->seed(PermissionSeeder::class);
        $before = [DB::table('h_permissions')->count(), DB::table('permissions')->orderBy('id')->pluck('updated_at', 'name')->all()];

        Carbon::setTestNow('2026-12-02 10:00:00');
        $this->seed(PermissionSeeder::class);

        $this->assertSame($before, [DB::table('h_permissions')->count(), DB::table('permissions')->orderBy('id')->pluck('updated_at', 'name')->all()]);
    }

    // 行が無いコード：今までどおり作られ、作成の履歴が1行残る
    public function test_missing_code_is_created(): void
    {
        $this->seed(PermissionSeeder::class);
        $permission = Permission::query()->where('name', PermissionCode::ReturnCreate->value)->firstOrFail();
        DB::table('h_permissions')->where('permission_id', $permission->id)->delete();
        DB::table('role_permissions')->where('permission_id', $permission->id)->delete();
        DB::table('permissions')->where('id', $permission->id)->delete();

        $this->seed(PermissionSeeder::class);

        $created = Permission::query()->where('name', PermissionCode::ReturnCreate->value)->firstOrFail();
        $this->assertSame(PermissionCode::ReturnCreate->description(), $created->description);
        $this->assertSame([[1, $this->executor->id]], DB::table('h_permissions')->where('permission_id', $created->id)->get()
            ->map(fn ($h) => [(int) $h->action, (int) $h->changed_by])->all());
        $this->assertSame(count(PermissionCode::cases()), Permission::query()->count());
    }
}
