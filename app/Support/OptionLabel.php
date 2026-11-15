<?php

namespace App\Support;

/**
 * 得意先・商品などコードを持つマスタを、選択肢として表示する文字列。
 *
 * 形は「コード 名称」。コンボボックスはこの文字列の部分一致で絞り込むため、コードでも名称でも探せる。
 * 削除済みのものには「（削除済み）」、無効化されたものには「（無効）」を付け、有効なものと見分けられるようにする
 * （一覧の検索条件は過去の伝票を探すため、削除済み・無効も候補に含める。入力フォームは編集時の現在値だけ含める）。
 *
 * 入力フォーム（DocumentForm）と一覧の検索条件（x-search-combobox）で同じ表示にするため1か所に置く。
 */
class OptionLabel
{
    public static function of(object $model): string
    {
        $suffix = '';

        if (method_exists($model, 'trashed') && $model->trashed()) {
            $suffix = '（削除済み）';
        } elseif (! (bool) ($model->is_active ?? true)) {
            $suffix = '（無効）';
        }

        return $model->code.' '.$model->name.$suffix;
    }
}
