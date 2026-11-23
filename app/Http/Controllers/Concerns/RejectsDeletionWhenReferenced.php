<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Contracts\Database\Query\Builder;

/**
 * 参照件数を数えて削除を拒否する処理の共通化（design.html S9①）。
 *
 * 002の時点で「参照件数を数えて削除を拒否する」処理が会社・拠点・倉庫・商品の4箇所にあり、
 * 003の得意先・商品（伝票からの参照）が5箇所目・6箇所目になるため、5箇所目を作る前に寄せた。
 * 呼び出し側は「ラベル => 件数を数えるクエリ」を渡すだけで、判定とメッセージ生成が済む。
 *
 * メッセージは002の4箇所の文面をそのまま再現する（文面が変わると002の動作確認の結果と食い違う）。
 *   参照が1種類   … 「{主語}には{ラベル}が{n}件あるため削除できません。{誘導文}」（倉庫・商品の在庫）
 *   参照が複数種類 … 「{主語}には{ラベル}{n}件・{ラベル}{n}件が紐づいているため削除できません。{誘導文}」
 *   件数が0の種類は並べない（004a で変更。002・003 では0件の種類も並べていた）。参照が残っている種類だけを数える。
 *
 * 件数を数えない拒否（倉庫の残存在庫による無効化拒否・在庫レコードの数量0判定・自分自身の削除拒否）は
 * 判定の形が違うため、この仕組みに押し込まない（design.html S9①「共通化に混ぜないもの」）。
 */
trait RejectsDeletionWhenReferenced
{
    /**
     * 参照が1件でもあれば削除を拒否するメッセージを返す。参照が無ければnull。
     *
     * 件数を示す必要がない場合も exists() ではなく count() に揃え、メッセージで件数を案内する（S9①）。
     *
     * 会社のように対象が他社でグローバルスコープを外して数える必要がある場合は、呼び出し側で
     * withoutGlobalScope('company') を掛けたクエリを渡す。削除済みの伝票も数える場合は
     * withTrashed() を掛けて渡す（どの範囲を数えるかはリソースごとに違うため呼び出し側が決める）。
     *
     * @param  string  $subject  主語（例「この拠点」）
     * @param  array<string, Builder>  $references  表示ラベル => 件数を数えるクエリ
     * @param  string  $guidance  メッセージ末尾の誘導文（例「所属を変更してから削除してください。」）
     */
    protected function referencedDeletionMessage(string $subject, array $references, string $guidance = ''): ?string
    {
        $counts = [];

        foreach ($references as $label => $query) {
            $count = $query->count();

            // 件数が0の種類は文に並べない（004a で変更。商品・倉庫の参照が6種類・5種類に増え、0件が並ぶと読みにくいため）。
            // 残った種類が1つなら1種類の形、2つ以上なら複数種類の形になる。
            if ($count > 0) {
                $counts[$label] = $count;
            }
        }

        if ($counts === []) {
            return null;
        }

        if (count($counts) === 1) {
            $label = array_key_first($counts);
            $reason = "{$label}が{$counts[$label]}件ある";
        } else {
            $parts = [];

            foreach ($counts as $label => $count) {
                $parts[] = "{$label}{$count}件";
            }

            $reason = implode('・', $parts).'が紐づいている';
        }

        return "{$subject}には{$reason}ため削除できません。{$guidance}";
    }
}
