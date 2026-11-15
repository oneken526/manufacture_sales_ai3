<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\View\View;

class PasswordResetLinkController extends Controller
{
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate(['email' => ['required', 'email']]);

        // is_active=falseのユーザーには送らない（ログイン不可のアカウントを復旧させないため）。
        Password::sendResetLink(
            $request->only('email') + ['is_active' => true]
        );

        // 送信結果は画面に出し分けない。「ユーザーが見つかりません」「送信制限中」のいずれも
        // アカウントの存在・在籍状況を判別する手がかりになるため、成否にかかわらず同じ文言を返す。
        return back()->with('status', trans('passwords.sent'));
    }
}
