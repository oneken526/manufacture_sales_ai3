<?php

namespace Tests\Browser;

use App\Enums\PermissionCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Dusk\Browser;
use Tests\Browser\Concerns\LogsInAsAdmin;
use Tests\DuskTestCase;

/**
 * 001 認証・権限基盤 フェーズ1〜4の動作確認。
 *
 * テストケースは docs/spec/001_auth_permission_base/changes/001_20260905/
 * 001_7_dusk_testcase_001_auth_permission_base.md を参照。
 * 各テストメソッドの先頭コメントに、対応するケース番号（A群・B群）を書いている。
 */
class AuthPermissionBaseTest extends DuskTestCase
{
    use LogsInAsAdmin;

    /** 検証用データを実データと区別するための印。後始末はこの印で行う。 */
    private const MARK = 'ZZ検証';

    private const MARK_EMAIL = 'zz-verify';

    /** A-15 で他社として使う、検証用の会社のコード（後始末はこのコードで行う）。 */
    private const MARK_COMPANY_CODE = 'ZZVERIFY-OTHER';

    protected function setUp(): void
    {
        parent::setUp();
        $this->purgeVerificationData();
    }

    protected function tearDown(): void
    {
        $this->purgeVerificationData();
        parent::tearDown();
    }

    // ─────────────────────────────── A群 ───────────────────────────────

    /** A-1: 一覧の「詳細」ボタンから詳細画面へ移動できる */
    public function test_a1_detail_button_opens_detail_screen(): void
    {
        $this->browse(function (Browser $browser) {
            $this->login($browser);

            $browser->visit('/users?reset=1')
                ->clickLink('詳細')
                ->waitForText('ユーザー詳細')
                ->assertSee('ユーザー詳細')
                ->assertSee($this->adminEmail)
                ->assertSee('編集');

            $browser->visit('/roles?reset=1')
                ->clickLink('詳細')
                ->waitForText('ロール詳細')
                ->assertSee('ロール詳細')
                ->assertSee('編集');
        });
    }

    /** A-2: 参照権限だけのユーザーは詳細までしか進めない */
    public function test_a2_view_only_user_cannot_open_edit_screen(): void
    {
        $roleId = $this->createRole(self::MARK.'参照のみ', 1);
        $this->grantPermission($roleId, 'user.view');
        $this->grantPermission($roleId, 'role.view');
        $userId = $this->createUser(self::MARK.'参照ユーザー', self::MARK_EMAIL.'-viewer@example.test');
        DB::table('user_roles')->insert(['user_id' => $userId, 'role_id' => $roleId, 'created_at' => now()]);

        $this->browse(function (Browser $browser) use ($userId) {
            $this->startFresh($browser)
                ->visit('/login')
                ->type('email', self::MARK_EMAIL.'-viewer@example.test')
                ->type('password', 'password')
                ->press('ログイン')
                ->waitForText('ようこそ');

            $browser->visit('/users/'.$userId)
                ->waitForText('ユーザー詳細')
                ->assertDontSee('編集')
                ->assertDontSee('削除');

            $browser->visit('/users/'.$userId.'/edit')
                ->waitForText('アクセス権限がありません')
                ->assertSee('アクセス権限がありません');
        });
    }

    /** A-3: ユーザー編集でエラーになっても、外したチェックが元に戻らない */
    public function test_a3_user_checkboxes_keep_unchecked_after_error(): void
    {
        $roleId = $this->createRole(self::MARK.'付与用', 1);
        $userId = $this->createUser(self::MARK.'チェック確認', self::MARK_EMAIL.'-chk@example.test', ['is_staff' => true]);
        DB::table('user_roles')->insert(['user_id' => $userId, 'role_id' => $roleId, 'created_at' => now()]);

        $this->browse(function (Browser $browser) use ($userId, $roleId) {
            $this->login($browser);

            $browser->visit('/users/'.$userId.'/edit')
                ->waitForText('ユーザー編集')
                ->assertChecked('is_staff')
                ->assertChecked('role_ids[]', (string) $roleId)
                // 担当者計上と割り当てロールのチェックを外し、メールを重複させてエラーを起こす
                ->uncheck('is_staff')
                ->uncheck('role_ids[]', (string) $roleId)
                ->type('email', $this->adminEmail)
                ->press('保存する')
                ->waitForText('既に使用されています')
                // 差し戻された画面でチェックが復活していないこと
                ->assertNotChecked('is_staff')
                ->assertNotChecked('role_ids[]', (string) $roleId);
        });
    }

    /** A-4: ロール編集でエラーになっても、外した権限チェックが元に戻らない */
    public function test_a4_role_permission_checkbox_keeps_unchecked_after_error(): void
    {
        $roleId = $this->createRole(self::MARK.'権限確認', 1);
        foreach (['user.view', 'user.create', 'user.update', 'user.delete'] as $code) {
            $this->grantPermission($roleId, $code);
        }

        $this->browse(function (Browser $browser) use ($roleId) {
            $this->login($browser);

            $browser->visit('/roles/'.$roleId.'/edit')
                ->waitForText('ロール編集')
                ->assertChecked('permissions[user][manage]')
                ->uncheck('permissions[user][manage]')
                ->type('name', '')
                ->press('保存する')
                ->waitForText('ロール名は必須項目です。')
                ->assertNotChecked('permissions[user][manage]');
        });
    }

    /** A-5: ロール新規作成画面の種別が「自社」と表示される */
    public function test_a5_new_role_shows_own_company_badge(): void
    {
        $this->browse(function (Browser $browser) {
            $this->login($browser);

            $browser->visit('/roles/create')
                ->waitForText('ロール新規登録')
                // 「全社共通」は下の注意書きにも出てくる語のため、見出し横のバッジだけを見る
                ->assertSeeIn('.justify-between > span', '自社')
                ->assertSee('新規作成するロールは常に自社のロールになります');
        });
    }

    /** A-6: 長すぎる氏名が保存前に弾かれる */
    public function test_a6_long_name_is_rejected(): void
    {
        $this->browse(function (Browser $browser) {
            $this->login($browser);

            $browser->visit('/users/create')
                ->waitForText('ユーザー新規登録')
                ->type('name', str_repeat('あ', 101))
                ->type('email', self::MARK_EMAIL.'-long@example.test')
                ->type('password', 'password123')
                ->type('password_confirmation', 'password123')
                ->press('保存する')
                ->waitForText('氏名は100文字以下で入力してください。')
                ->assertSee('氏名は100文字以下で入力してください。');
        });

        $this->assertDatabaseMissingEmail(self::MARK_EMAIL.'-long@example.test');
    }

    /** A-7: ロール名のエラーが正しい項目名で表示される */
    public function test_a7_role_name_error_uses_correct_label(): void
    {
        $this->browse(function (Browser $browser) {
            $this->login($browser);

            $browser->visit('/roles/create')
                ->waitForText('ロール新規登録')
                ->press('保存する')
                ->waitForText('ロール名は必須項目です。')
                ->assertSee('ロール名は必須項目です。')
                ->assertDontSee('氏名は必須項目です。');
        });
    }

    /** A-8: ログイン試行が続くと画面上に日本語の案内が出る */
    public function test_a8_login_throttle_shows_japanese_message(): void
    {
        $this->clearLoginThrottle();

        $this->browse(function (Browser $browser) {
            $this->startFresh($browser);

            for ($i = 1; $i <= 6; $i++) {
                $browser->visit('/login')
                    ->type('email', $this->adminEmail)
                    ->type('password', 'wrong-password')
                    ->press('ログイン')
                    ->waitForText('正しくありません');
            }

            $browser->visit('/login')
                ->type('email', $this->adminEmail)
                ->type('password', 'wrong-password')
                ->press('ログイン')
                ->waitForText('ログイン試行回数が上限を超えました')
                ->assertSee('ログイン試行回数が上限を超えました')
                ->assertDontSee('Too Many Requests');
        });

        $this->clearLoginThrottle();
    }

    /** A-9: 存在しないユーザーを開くと日本語のエラー画面が出る */
    public function test_a9_missing_user_shows_japanese_not_found(): void
    {
        $this->browse(function (Browser $browser) {
            $this->login($browser);

            $browser->visit('/users/999999')
                ->waitForText('ページが見つかりません')
                ->assertSee('ページが見つかりません')
                ->assertSee('トップへ戻る')
                ->assertDontSee('Not Found');
        });
    }

    /** A-10: ログイン後トップが他画面と同じ体裁で表示される */
    public function test_a10_home_uses_common_layout(): void
    {
        $this->browse(function (Browser $browser) {
            $this->login($browser);

            $browser->visit('/home')
                ->waitForText('ようこそ')
                ->assertSee('ユーザー管理')
                ->assertSee('ロール管理')
                ->assertSee('権限一覧')
                ->assertSee('ログアウト')
                ->assertSee('ログイン情報')
                ->assertSee($this->adminEmail);
        });
    }

    /** A-11: パスワードリセット申請の応答が登録有無で変わらない */
    public function test_a11_password_reset_response_is_uniform(): void
    {
        $this->clearLoginThrottle();

        $this->browse(function (Browser $browser) {
            $expected = '入力されたメールアドレスが登録されている場合';

            $this->startFresh($browser);

            $browser->visit('/forgot-password')
                ->type('email', $this->adminEmail)
                ->press('リセットリンクを送信')
                ->waitForText($expected)
                ->assertSee($expected)
                ->assertDontSee('見つかりません');

            $browser->visit('/forgot-password')
                ->type('email', self::MARK_EMAIL.'-nobody@example.test')
                ->press('リセットリンクを送信')
                ->waitForText($expected)
                ->assertSee($expected)
                ->assertDontSee('見つかりません');
        });

        $this->clearLoginThrottle();
    }

    /** A-12: 全社共通ロールは削除できないが編集はできる */
    public function test_a12_shared_role_cannot_be_deleted_but_can_be_edited(): void
    {
        $shared = DB::table('roles')->whereNull('deleted_at')->whereNull('company_id')->first();

        if (! $shared) {
            $this->markTestSkipped('全社共通ロールが存在しないため確認できない。');
        }

        $original = $shared->description;

        $this->browse(function (Browser $browser) use ($shared) {
            $this->login($browser);

            $browser->visit('/roles/'.$shared->id)
                ->waitForText('ロール詳細')
                ->assertSeeIn('.justify-between > span', '全社共通')
                ->assertSee('編集')
                // 「削除」は権限ラベルにも含まれる語のため、削除フォームが無いことで判定する
                ->assertMissing('#delete-role-form');

            $browser->visit('/roles/'.$shared->id.'/edit')
                ->waitForText('ロール編集')
                ->type('description', self::MARK.'用の説明')
                ->press('保存する')
                ->waitForText('ロールを更新しました。')
                ->assertSee(self::MARK.'用の説明');
        });

        // 後始末: 説明を元に戻す
        DB::table('roles')->where('id', $shared->id)->update(['description' => $original]);
    }

    /** A-13: 退職扱いにされたユーザーは次の操作でログアウトされる */
    public function test_a13_deactivated_user_session_is_invalidated(): void
    {
        $roleId = $this->createRole(self::MARK.'退職確認', 1);
        $this->grantPermission($roleId, 'user.view');
        $userId = $this->createUser(self::MARK.'退職対象', self::MARK_EMAIL.'-retire@example.test');
        DB::table('user_roles')->insert(['user_id' => $userId, 'role_id' => $roleId, 'created_at' => now()]);

        $this->browse(function (Browser $browser) use ($userId) {
            $this->startFresh($browser)
                ->visit('/login')
                ->type('email', self::MARK_EMAIL.'-retire@example.test')
                ->type('password', 'password')
                ->press('ログイン')
                ->waitForText('ようこそ');

            $browser->visit('/users?reset=1')->waitForText('ユーザー管理');

            // 別の管理者操作で退職扱いにする
            DB::table('users')->where('id', $userId)->update(['is_active' => false]);

            $browser->visit('/users?reset=1')
                ->waitForText('このアカウントは無効化されました')
                ->assertSee('このアカウントは無効化されました');
        });
    }

    /** A-14: 自分自身は削除も退職扱いもできない */
    public function test_a14_cannot_delete_or_retire_self(): void
    {
        $admin = $this->adminRecord();

        if (! $admin) {
            $this->markTestSkipped('初期管理者が存在しないため確認できない。');
        }

        $this->browse(function (Browser $browser) use ($admin) {
            $this->login($browser);

            $browser->visit('/users/'.$admin->id)
                ->waitForText('ユーザー詳細')
                ->assertSee('編集')
                ->assertDontSee('削除');

            $browser->visit('/users/'.$admin->id.'/edit')
                ->waitForText('ユーザー編集')
                ->assertDisabled('is_retired')
                ->assertSee('自分自身は退職扱いにできません');
        });
    }

    /** A-15: 他社のユーザーは一覧にも出ず、直接開くこともできない */
    public function test_a15_other_company_user_is_hidden(): void
    {
        // 他社は実在する会社でないと外部キーに止められるため、検証用の会社を作って使う（後始末で消す）。
        $otherCompanyId = $this->createOtherCompany();
        $otherId = $this->createUser(self::MARK.'他社ユーザー', self::MARK_EMAIL.'-other@example.test', ['company_id' => $otherCompanyId]);

        $this->browse(function (Browser $browser) use ($otherId) {
            $this->login($browser);

            $browser->visit('/users?reset=1')
                ->waitForText('ユーザー管理')
                ->assertDontSee(self::MARK.'他社ユーザー');

            $browser->visit('/users/'.$otherId)
                ->waitForText('ページが見つかりません')
                ->assertSee('ページが見つかりません');
        });
    }

    /** A-16: 権限を付与すると付与日時が記録される */
    public function test_a16_granted_permission_records_timestamp(): void
    {
        $roleId = $this->createRole(self::MARK.'日時確認', 1);

        $this->browse(function (Browser $browser) use ($roleId) {
            $this->login($browser);

            $browser->visit('/roles/'.$roleId.'/edit')
                ->waitForText('ロール編集')
                ->check('permissions[user][view]')
                ->press('保存する')
                ->waitForText('ロールを更新しました。')
                ->assertSee('参照');
        });

        $granted = DB::table('role_permissions')->where('role_id', $roleId)->first();

        $this->assertNotNull($granted, '権限が付与されていない。');
        $this->assertNotNull($granted->created_at, '付与日時が記録されていない。');
    }

    // ─────────────────────────────── B群 ───────────────────────────────

    /** B-1: ログインとログアウトが従来どおり行える */
    public function test_b1_login_and_logout(): void
    {
        $this->clearLoginThrottle();

        $this->browse(function (Browser $browser) {
            $this->login($browser)
                ->assertSee('ようこそ');

            $this->logout($browser);

            $browser->visit('/users?reset=1')
                ->waitForText('ログイン')
                ->assertPathIs('/login');
        });
    }

    /** B-2: パスワードリセットが申請から再設定まで完結する */
    public function test_b2_password_reset_flow(): void
    {
        $this->clearLoginThrottle();
        $email = self::MARK_EMAIL.'-reset@example.test';
        $this->createUser(self::MARK.'リセット対象', $email);

        $logSize = $this->mailLogSize();

        $this->browse(function (Browser $browser) use ($email, $logSize) {
            $this->startFresh($browser);

            $browser->visit('/forgot-password')
                ->type('email', $email)
                ->press('リセットリンクを送信')
                ->waitForText('登録されている場合');

            $url = $this->latestResetUrl($logSize);

            if ($url === null) {
                $this->markTestSkipped('リセットメールのURLをログから取得できなかった。');
            }

            $browser->visit($url)
                ->waitForText('パスワードの再設定')
                ->type('password', 'new-password-123')
                ->type('password_confirmation', 'new-password-123')
                ->press('パスワードを再設定する')
                ->waitForText('パスワードを再設定しました。');

            $browser->visit('/login')
                ->type('email', $email)
                ->type('password', 'new-password-123')
                ->press('ログイン')
                ->waitForText('ようこそ')
                ->assertSee('ようこそ');
        });

        $this->clearLoginThrottle();
    }

    /** B-3: ユーザー一覧の検索が従来どおり動く */
    public function test_b3_user_search(): void
    {
        $this->createUser(self::MARK.'在籍者', self::MARK_EMAIL.'-active@example.test');
        $this->createUser(self::MARK.'退職者', self::MARK_EMAIL.'-retired@example.test', ['is_active' => false]);

        $this->browse(function (Browser $browser) {
            $this->login($browser);

            $browser->visit('/users?reset=1')
                ->waitForText('ユーザー管理')
                ->type('name', self::MARK.'在籍者')
                ->press('検索')
                ->waitForText(self::MARK.'在籍者')
                ->assertSee(self::MARK.'在籍者')
                ->assertDontSee(self::MARK.'退職者');

            $browser->visit('/users?reset=1')
                ->waitForText('ユーザー管理')
                ->select('is_active', '0')
                ->press('検索')
                ->waitForText(self::MARK.'退職者')
                ->assertSee(self::MARK.'退職者')
                ->assertDontSee(self::MARK.'在籍者');

            $browser->visit('/users?reset=1')
                ->waitForText('ユーザー管理')
                ->assertSee(self::MARK.'在籍者')
                ->assertSee(self::MARK.'退職者');
        });
    }

    /** B-4: ユーザーの新規作成・編集・削除が一連で完結する */
    public function test_b4_user_crud_flow(): void
    {
        $email = self::MARK_EMAIL.'-crud@example.test';

        $this->browse(function (Browser $browser) use ($email) {
            $this->login($browser);

            $browser->visit('/users/create')
                ->waitForText('ユーザー新規登録')
                ->type('name', self::MARK.'一連確認')
                ->type('email', $email)
                ->type('password', 'password123')
                ->type('password_confirmation', 'password123')
                ->press('保存する')
                ->waitForText('ユーザーを登録しました。')
                ->assertSee('ユーザー詳細')
                ->assertSee(self::MARK.'一連確認');

            $browser->clickLink('編集')
                ->waitForText('ユーザー編集')
                ->type('name', self::MARK.'一連確認（更新後）')
                ->type('password', 'password456')
                ->type('password_confirmation', 'password456')
                ->press('保存する')
                ->waitForText('ユーザーを更新しました。')
                ->assertSee(self::MARK.'一連確認（更新後）');

            $browser->press('削除')
                ->acceptDialog()
                ->waitForText('ユーザーを削除しました。')
                ->assertSee('ユーザー管理')
                ->assertDontSee(self::MARK.'一連確認（更新後）');
        });
    }

    /** B-5: ロールの作成・権限割り当て・編集・削除が一連で完結する */
    public function test_b5_role_crud_flow(): void
    {
        $this->browse(function (Browser $browser) {
            $this->login($browser);

            $browser->visit('/roles/create')
                ->waitForText('ロール新規登録')
                ->type('name', self::MARK.'一連ロール')
                ->type('description', '一連確認用')
                ->check('permissions[user][view]')
                ->press('保存する')
                ->waitForText('ロールを登録しました。')
                ->assertSee('ロール詳細')
                ->assertSee('自社')
                ->assertSee('参照');

            $browser->clickLink('編集')
                ->waitForText('ロール編集')
                ->type('description', '一連確認用（更新後）')
                ->press('保存する')
                ->waitForText('ロールを更新しました。')
                ->assertSee('一連確認用（更新後）');

            $browser->press('削除')
                ->acceptDialog()
                ->waitForText('ロールを削除しました。')
                ->assertSee('ロール管理')
                ->assertDontSee(self::MARK.'一連ロール');
        });
    }

    /** B-6: 権限一覧が参照でき、割り当てロールが確認できる */
    public function test_b6_permission_list(): void
    {
        // 件数は決め打ちせず、権限の定義（PermissionCode）の数と比べる。permissions テーブルの件数とも一致することを先に確かめる。
        $expected = count(PermissionCode::cases());
        // 004a で inventory.create / inventory.delete を論理削除した（履歴が外部キーで指すため物理削除できない）。
        // 論理削除した行は権限一覧に出ないため、数えるのは削除されていない行だけ。
        $this->assertSame($expected, DB::table('permissions')->whereNull('deleted_at')->count(), 'permissions テーブルの件数が権限の定義の数と一致しない。');

        $this->browse(function (Browser $browser) use ($expected) {
            $this->login($browser);

            $browser->visit('/permissions?reset=1')
                ->waitForText('権限一覧')
                ->assertSee('全'.$expected.'件')
                ->assertSee('参照専用の画面です')
                ->assertSee('user.view')
                ->assertSee('システム管理者');
        });
    }

    /** B-7: 全社共通ロールが一覧から消えていない */
    public function test_b7_shared_roles_remain_listed(): void
    {
        $this->browse(function (Browser $browser) {
            $this->login($browser);

            $browser->visit('/roles?reset=1')
                ->waitForText('ロール管理')
                ->assertSee('システム管理者')
                ->assertSee('営業担当')
                ->assertSee('営業マネージャー');

            $browser->visit('/roles?reset=1')
                ->select('type', 'shared')
                ->press('検索')
                ->waitForText('システム管理者')
                ->assertSee('システム管理者')
                ->assertSee('営業担当')
                ->assertSee('営業マネージャー');
        });
    }

    /** B-8: ロールの作成・更新・削除が変更履歴に記録される */
    public function test_b8_role_history_is_recorded(): void
    {
        $this->browse(function (Browser $browser) {
            $this->login($browser);

            $browser->visit('/roles/create')
                ->waitForText('ロール新規登録')
                ->type('name', self::MARK.'履歴ロール')
                ->type('description', '履歴確認用')
                ->press('保存する')
                ->waitForText('ロールを登録しました。');

            $browser->clickLink('編集')
                ->waitForText('ロール編集')
                ->type('description', '履歴確認用（更新後）')
                ->press('保存する')
                ->waitForText('ロールを更新しました。');

            $browser->press('削除')
                ->acceptDialog()
                ->waitForText('ロールを削除しました。');
        });

        $roleId = DB::table('h_roles')->where('name', self::MARK.'履歴ロール')->value('role_id');

        $this->assertNotNull($roleId, '変更履歴にロールが記録されていない。');

        $histories = DB::table('h_roles')->where('role_id', $roleId)->orderBy('id')->get();

        $this->assertSame([1, 2, 3], $histories->pluck('action')->all(), '作成・更新・削除の3件が記録されていない。');

        foreach ($histories as $h) {
            $this->assertNotNull($h->changed_by, '変更者が記録されていない。');
            $this->assertNotNull($h->changed_at, '変更日時が記録されていない。');
        }
    }

    // ───────────────────────── ヘルパー ─────────────────────────

    /**
     * 検証用ユーザーを作成する。
     * 変更履歴のchanged_byがNOT NULLのため、モデル経由ではなく直接INSERTする。
     */
    private function createUser(string $name, string $email, array $overrides = []): int
    {
        return DB::table('users')->insertGetId(array_merge([
            'company_id' => 1,
            'name' => $name,
            'email' => $email,
            'password' => Hash::make('password'),
            'is_active' => true,
            'is_staff' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    /** 検証用の他社を作る（すでにあればそれを使う）。 */
    private function createOtherCompany(): int
    {
        $existing = DB::table('companies')->where('code', self::MARK_COMPANY_CODE)->value('id');

        return $existing ?? DB::table('companies')->insertGetId([
            'code' => self::MARK_COMPANY_CODE,
            'name' => self::MARK.'他社',
            'is_group_company' => false,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createRole(string $name, ?int $companyId): int
    {
        return DB::table('roles')->insertGetId([
            'company_id' => $companyId,
            'name' => $name,
            'description' => '検証用',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function grantPermission(int $roleId, string $permissionName): void
    {
        $permissionId = DB::table('permissions')->where('name', $permissionName)->value('id');

        DB::table('role_permissions')->insertOrIgnore([
            'role_id' => $roleId,
            'permission_id' => $permissionId,
            'created_at' => now(),
        ]);
    }

    private function assertDatabaseMissingEmail(string $email): void
    {
        $this->assertNull(
            DB::table('users')->where('email', $email)->first(),
            'バリデーションで弾かれるはずのユーザーが登録されている。'
        );
    }

    private function mailLogSize(): int
    {
        $path = storage_path('logs/laravel.log');

        return file_exists($path) ? filesize($path) : 0;
    }

    /**
     * MAIL_MAILER=log で出力されたメール本文から、最新のパスワード再設定URLを取り出す。
     */
    private function latestResetUrl(int $fromBytes): ?string
    {
        $path = storage_path('logs/laravel.log');

        if (! file_exists($path)) {
            return null;
        }

        $handle = fopen($path, 'rb');
        fseek($handle, $fromBytes);
        $body = stream_get_contents($handle);
        fclose($handle);

        // quoted-printableの折り返し（行末の「=」＋改行）だけを取り除く。
        // 「=」を一律で消すとURLの ?email= が壊れるため、行末のものに限定する。
        $flat = preg_replace('/=\r?\n/', '', $body);

        if (preg_match_all('#https?://[^\s"<>]*reset-password/[^\s"<>]+#', $flat, $m)) {
            return html_entity_decode(end($m[0]));
        }

        return null;
    }

    /**
     * 検証用データを履歴ごと物理削除する。既存の実データには触れない。
     */
    private function purgeVerificationData(): void
    {
        $userIds = DB::table('users')->where('name', 'like', '%'.self::MARK.'%')
            ->orWhere('email', 'like', '%'.self::MARK_EMAIL.'%')
            ->pluck('id')->all();

        $roleIds = DB::table('roles')->where('name', 'like', '%'.self::MARK.'%')->pluck('id')->all();

        // 履歴テーブルは外部キーで users/roles を参照するため先に消す
        if ($roleIds) {
            DB::table('h_role_permissions')->whereIn('role_id', $roleIds)->delete();
            DB::table('h_user_roles')->whereIn('role_id', $roleIds)->delete();
            DB::table('h_roles')->whereIn('role_id', $roleIds)->delete();
            DB::table('role_permissions')->whereIn('role_id', $roleIds)->delete();
            DB::table('user_roles')->whereIn('role_id', $roleIds)->delete();
        }

        if ($userIds) {
            DB::table('h_user_roles')->whereIn('user_id', $userIds)->delete();
            DB::table('h_users')->whereIn('user_id', $userIds)->orWhereIn('changed_by', $userIds)->delete();
            DB::table('h_roles')->whereIn('changed_by', $userIds)->delete();
            DB::table('h_permissions')->whereIn('changed_by', $userIds)->delete();
            DB::table('h_role_permissions')->whereIn('changed_by', $userIds)->delete();
            DB::table('user_roles')->whereIn('user_id', $userIds)->delete();
        }

        if ($roleIds) {
            DB::table('roles')->whereIn('id', $roleIds)->delete();
        }

        if ($userIds) {
            DB::table('users')->whereIn('id', $userIds)->delete();
        }

        // 検証用の他社は、そこに属するユーザーを消したあとに消す。
        DB::table('companies')->where('code', self::MARK_COMPANY_CODE)->delete();
    }
}
