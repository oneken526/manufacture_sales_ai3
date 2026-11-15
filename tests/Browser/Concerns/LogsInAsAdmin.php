<?php

namespace Tests\Browser\Concerns;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

/**
 * 初期管理者（シーダーが投入する全権限ユーザー）でログインするためのConcern。
 *
 * 画面のログインフォームを経由してログインする（認証まわりも検証対象のため、
 * Duskの loginAs によるショートカットは使わない）。
 */
trait LogsInAsAdmin
{
    protected string $adminEmail = 'admin@example.com';

    protected string $adminPassword = 'password';

    /**
     * 未ログイン状態から始める。
     *
     * Duskは同じクラス内の次のテストでもブラウザを使い回すため、前のテストの
     * ログインセッションが残る。その状態で /login を開くとguestミドルウェアに
     * よって /home へリダイレクトされ、入力欄が見つからず失敗する。
     */
    protected function startFresh(Browser $browser): Browser
    {
        $browser->visit('/');
        $browser->driver->manage()->deleteAllCookies();

        return $browser;
    }

    /**
     * ログイン画面からログインし、ホーム画面が出るまで待つ。
     */
    protected function login(Browser $browser): Browser
    {
        return $this->startFresh($browser)
            ->visit('/login')
            ->type('email', $this->adminEmail)
            ->type('password', $this->adminPassword)
            ->press('ログイン')
            ->waitForText('ようこそ');
    }

    /**
     * ログイン中のセッションを破棄する。
     */
    protected function logout(Browser $browser): Browser
    {
        return $browser->visit('/home')
            ->press('ログアウト')
            ->waitForLocation('/');
    }

    /**
     * 初期管理者のレコード。存在しない場合はnull。
     */
    protected function adminRecord(): ?object
    {
        return DB::table('users')->whereNull('deleted_at')->where('email', $this->adminEmail)->first();
    }

    /**
     * ログインの試行回数制限をリセットする。
     *
     * 制限はキャッシュに記録されるため、連続してログインを試すテストの前後で
     * これを呼ばないと後続のテストがログインできなくなる。
     */
    protected function clearLoginThrottle(): void
    {
        cache()->clear();
    }
}
