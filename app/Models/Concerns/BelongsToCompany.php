<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/**
 * ログインユーザーのcompany_idへの絞り込みをローカルスコープとして提供する。
 *
 * あえてグローバルスコープにしていない: Userモデルにこれを適用しグローバルスコープ化すると、
 * 認証解決（Auth::user()がUserモデルをDBから取得する処理）の最中にスコープ内で
 * 再度Auth::user()を呼び出すことになり、無限再帰でアプリがクラッシュする
 * （SessionGuard::user()は取得が完了するまで自分自身の結果をキャッシュしないため）。
 * そのため呼び出し側（一覧画面等）が明示的にscopeForCurrentCompany()を使う方式にする。
 *
 * @mixin \Illuminate\Database\Eloquent\Model
 */
trait BelongsToCompany
{
    public function scopeForCurrentCompany(Builder $query): Builder
    {
        if (! Auth::check()) {
            return $query;
        }

        return $query->where($query->getModel()->getTable().'.company_id', Auth::user()->company_id);
    }
}
