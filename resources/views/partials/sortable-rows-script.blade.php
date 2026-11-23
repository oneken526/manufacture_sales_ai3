{{--
    明細の行をハンドルのドラッグで並べ替えたあとの、行の入れ直し（x-sort。2026-11-02 ユーザー依頼）。

    販売明細の documentForm（partials/document-form-script）と在庫伝票の stockDocumentForm
    （partials/stock-form-script）の moveRow から呼ぶ。同じ処理を2か所に書いていたため 2026-11-22 にここへまとめた（ユーザー判断）。

    SortableJS は DOM の行を先に動かしてからこの処理を呼ぶ。x-for は「DOM の並び＝前の rows の並び」を
    前提に差分を当てるため、動かされた行をいったん元の位置へ戻してから rows を並べ替え、描画は x-for に任せる
    （戻さないと、x-for の差分の当て方と食い違って並びが崩れることがある）。

    このファイルは各フォームのスクリプトから @include で読み込む。@once で1ページに1回だけ定義する。
--}}
@once
<script>
    /**
     * @param {Array}       rows     コンポーネントの rows（行のキー row.key を持つ）。この配列を並べ替える
     * @param {HTMLElement} tbody    行を並べている tbody（x-ref="detailRows"）
     * @param {Object}      item     動かした行のデータ（x-sort:item）
     * @param {number}      position 動かした先の位置
     */
    function moveSortedRow(rows, tbody, item, position) {
        const from = rows.findIndex((row) => row.key === item.key);

        if (from === -1 || from === position) {
            return;
        }

        const trs = [...tbody.children].filter((el) => el.tagName === 'TR');
        const moved = trs.splice(position, 1)[0];
        tbody.insertBefore(moved, trs[from] ?? null);

        const [row] = rows.splice(from, 1);
        rows.splice(position, 0, row);
    }
</script>
@endonce
