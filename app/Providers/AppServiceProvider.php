<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // 権限コードベースの認可判定を一元化する（コントローラー内でのrole直接比較は禁止）。
        // 権限コードの有無だけでは表現できない複雑な認可は、個別のPolicyクラスで扱う
        // （その場合はここでtrueを返さずnullを返し、Policyへ判定を委ねる）。
        Gate::before(function (User $user, string $ability) {
            return $user->hasPermission($ability) ? true : null;
        });
    }
}
