<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Symfony\Component\HttpFoundation\Response;

/**
 * 一覧の検索条件（ページ番号を含むクエリ）を覚えておき、条件を付けずに一覧を開いたときに戻す
 * （2026-11-03 ユーザー判断。design.html S8）。一覧（index）の GET のルートにだけ付ける。
 *
 * - ?reset=1 が付いているとき（サイドメニューから開いたとき）：覚えた条件を消し、条件の無いURLへリダイレクトする。
 * - 条件が付いているとき：ルート名ごとの鍵でセッションへ覚えてから、そのまま表示する。
 * - 条件が付いていないとき：覚えた条件があればそのURLへリダイレクトし、無ければ初期の状態で表示する。
 *
 * 詳細の「一覧に戻る」や、保存・削除のあとの一覧への移動は条件の無いURLを開くため、ここで前の条件へ戻せば
 * それらを1つずつ直さなくて済む。覚えるのはログイン中のセッションだけで、ログアウトすると消える。
 *
 * リダイレクトするときは、保存・削除のあとのメッセージ（フラッシュ）をもう1回分持ち越す（reflash）。
 * フラッシュは次の1回のリクエストまでしか残らないため、ここで中継のリダイレクトを挟むと、移った先の一覧で
 * 「削除しました。」などが表示されなくなる。
 */
class RememberListQuery
{
    /** サイドメニューから開いたことを表すクエリの名前。 */
    public const RESET_KEY = 'reset';

    public function handle(Request $request, Closure $next): Response
    {
        $routeName = $request->route()?->getName();

        if (! $request->isMethod('GET') || $routeName === null) {
            return $next($request);
        }

        $sessionKey = 'list_query.'.$routeName;

        if ($request->query->has(self::RESET_KEY)) {
            $request->session()->forget($sessionKey);
            $request->session()->reflash();

            return redirect()->to($request->url());
        }

        $query = $request->query();

        if ($query !== []) {
            $request->session()->put($sessionKey, $query);

            return $next($request);
        }

        $remembered = $request->session()->get($sessionKey);

        if (is_array($remembered) && $remembered !== []) {
            $request->session()->reflash();

            return redirect()->to($request->url().'?'.Arr::query($remembered));
        }

        return $next($request);
    }
}
