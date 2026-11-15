<?php

namespace App\Models\Concerns;

use Illuminate\Contracts\Database\Query\Builder;

/**
 * 伝票（見積・受注）から参照されるマスタの共通処理（design.html S9①）。
 *
 * 伝票から参照されている得意先・商品は削除できず、コードも変更できない。参照が無いうちは
 * 自由に削除・コード変更できる。「何から参照されているか」をモデル側に1箇所で定義し、
 * 削除の拒否（コントローラー）とコード変更の制限（Update系FormRequest）の両方から使う。
 *
 * 削除済みの伝票も数える。伝票はソフトデリートで記録として残り、得意先・商品を参照し続けるため
 * （002のコード再利用禁止と同じく、削除済みの行も含めて整合を守る考え方）。
 *
 * @mixin \Illuminate\Database\Eloquent\Model
 */
trait ReferencedByDocuments
{
    /**
     * このマスタを参照している伝票。表示ラベル => 件数を数えるクエリ。
     *
     * @return array<string, Builder>
     */
    abstract public function documentReferences(): array;

    /**
     * 伝票から1件でも参照されているか。コード変更の制限の判定に使う。
     */
    public function isReferencedByDocuments(): bool
    {
        foreach ($this->documentReferences() as $query) {
            if ($query->exists()) {
                return true;
            }
        }

        return false;
    }
}
