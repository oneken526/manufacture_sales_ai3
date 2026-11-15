<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Request;

/**
 * 一覧の検索条件のうち、検索パネルの部品の送り方に依存する読み取りをまとめる（design.html S8）。
 *
 * x-search-checkbox-group は、全部のチェックを外して検索しても送信名が届くよう、空値のhiddenを
 * 必ず一緒に送る。そのため「キーが来ていない＝初回表示」「空値だけ＝全部外して検索した」と区別でき、
 * filled() では判定できない。見積・受注の一覧（および今後の伝票一覧）で同じ読み方をするため1箇所に置く。
 */
trait ReadsSearchConditions
{
    /**
     * チェックボックス群で選ばれた値。初回表示（キーが無い）なら既定値を返す。
     *
     * 全部外して検索した場合は空配列になり、呼び出し側は絞り込まない（S8「未選択なら絞り込まない」）。
     *
     * @param  array<int, int>  $defaults  初回表示で絞り込む値（終了状態を除いたステータスなど）
     * @return array<int, int>
     */
    protected function checkedValues(Request $request, string $key, array $defaults): array
    {
        if (! $request->has($key)) {
            return $defaults;
        }

        $values = array_filter(
            (array) $request->query($key),
            fn ($value) => $value !== '' && $value !== null
        );

        return array_map('intval', array_values($values));
    }

    /**
     * 単一のチェックボックスがONか。空値のhiddenが必ず送られるため filled() では判定できない。
     */
    protected function isChecked(Request $request, string $key): bool
    {
        return (string) $request->query($key) !== '';
    }
}
