<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * ログイン後に退職扱い（is_active=false）になったユーザーを、次のリクエストでログアウトさせる。
 *
 * ログイン時のis_activeチェックはLoginRequest::authenticate()にあるが、それだけでは
 * 既にログイン中のセッションを止められない。退職手続き後もブラウザを開いたままなら
 * 操作を継続できてしまうため、リクエストごとに再確認する。
 *
 * deleted_at（ソフトデリート）はUserモデルのSoftDeletesグローバルスコープが
 * EloquentUserProvider::retrieveById()にも効き、削除時点で自動的にセッションが
 * 無効になるため、ここでの再確認は不要。
 */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::check() && ! Auth::user()->is_active) {
            Auth::guard('web')->logout();

            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('error', trans('auth.inactive'));
        }

        return $next($request);
    }
}
