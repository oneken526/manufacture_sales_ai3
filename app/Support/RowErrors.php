<?php

namespace App\Support;

use Illuminate\Support\MessageBag;

/**
 * 行の配列で送る入力（伝票の明細、価格のまとめての編集など）のエラーを、送った行の位置ごとにまとめる。
 *
 * 画面はエラーを行の下に出すため、「details.3.quantity」のようなキーを行の位置（3）でまとめる。
 * 入力エラーで戻った画面では、行のキー（key）が送ったときの位置と同じ番号で作られるため、
 * 画面側は行のキーで引けば、並べ替え・削除のあとも行と一緒に動く。
 */
class RowErrors
{
    /**
     * @param  string  $field  行の配列の送信名（details・prices など）
     * @return array<int, array<int, string>>
     */
    public static function byRow(MessageBag $errors, string $field): array
    {
        $rowErrors = [];
        $pattern = '/^'.preg_quote($field, '/').'\.(\d+)\./';

        foreach ($errors->get($field.'.*') as $key => $messages) {
            if (preg_match($pattern, $key, $matches) === 1) {
                $index = (int) $matches[1];
                $rowErrors[$index] = array_merge($rowErrors[$index] ?? [], $messages);
            }
        }

        return $rowErrors;
    }
}
