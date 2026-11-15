<?php

namespace App\Support;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\AbstractPaginator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * 一覧のページ位置の補正（2026-11-03 ユーザー判断。design.html S8）。
 *
 * 一覧はページ番号も覚えておく（RememberListQuery）。削除などで件数が減り、覚えたページが最後のページを
 * 超えたときは、何も表示されない空のページを出さず、最後のページへリダイレクトする。
 * どの一覧も同じ扱いにするため、各 index から呼ぶ（一覧ごとに書き写さない）。
 */
class ListPage
{
    /**
     * 今のページが最後のページを超えていれば、検索条件はそのままで最後のページへのリダイレクトを返す。超えていなければ null。
     */
    public static function redirectIfBeyondLast(LengthAwarePaginator $paginator, Request $request): ?RedirectResponse
    {
        if ($paginator->currentPage() <= $paginator->lastPage()) {
            return null;
        }

        $pageName = $paginator instanceof AbstractPaginator ? $paginator->getPageName() : 'page';

        // 削除のあとのメッセージ（フラッシュ）を、移った先の最後のページまで持ち越す（RememberListQuery と同じ理由）。
        $request->session()->reflash();

        // ページ番号は1でも外さない。条件が空のURLへ戻すと、覚えた条件（超えたページ）へまたリダイレクトされるため。
        return redirect()->to($request->fullUrlWithQuery([$pageName => $paginator->lastPage()]));
    }
}
