/*
 * 価格のまとめての編集（resources/views/prices/edit.blade.php）の行（2026-11-07 ユーザー判断）。
 *
 * 同じ得意先・商品の価格を表の行で直す。行の追加・削除は画面の中だけで行い、保存のときに反映する
 * （ID の無い行は作成、送らなかった既存の行は削除。PriceController::update）。
 *
 * 作りは見積・受注の明細の入力（partials/document-form-script）にそろえる。
 * - 行は key で見分ける（x-for の key）。送信の名前は画面の並び（prices[位置][…]）。
 * - 保存して戻った入力エラーは、送ったときの位置をキーに持つ。入力エラーで戻った画面の行の key は
 *   送ったときの位置と同じ番号で作るため、行の key で引けば、削除・並べ直しのあとも行と一緒に動く。
 *
 * 適用終了日は入力させない。同じ得意先・商品の価格は隙間も重なりも無い1本の流れで、各行の終了日は
 * 1つ新しい行の開始日の前日（いちばん新しい行は無期限）。ここでの計算は表示のための目安で、保存の値は
 * サーバーが同じ決まりで計算する（Price::chainValidTo）。行は開始日の新しい順に並べておく。
 */
const pad = (number) => String(number).padStart(2, '0');

/** 今日（利用者の端末の日付）を Y-m-d で。 */
const today = () => {
    const date = new Date();

    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
};

/** Y-m-d の前日を Y/m/d で（詳細画面の表示とそろえる）。 */
const dayBefore = (ymd) => {
    const [year, month, day] = ymd.split('-').map(Number);
    const date = new Date(Date.UTC(year, month - 1, day - 1));

    return `${date.getUTCFullYear()}/${pad(date.getUTCMonth() + 1)}/${pad(date.getUTCDate())}`;
};

export default function priceRows({ rows = [], rowErrors = {} } = {}) {
    return {
        rows,
        rowErrors,
        nextKey: rows.length,

        /** 開始日に今日を入れた行を足し、開始日の順の位置へ置く。 */
        addRow() {
            this.rows.push({ key: this.nextKey++, id: null, unit_price: '', valid_from: today() });
            this.sortRows();
        },

        /** 画面から消すだけ。保存のときに「送られてこなかった既存の行」として削除される。 */
        removeRow(index) {
            this.rows.splice(index, 1);
        },

        /** 開始日の新しい順に並べ直す（開始日が空の行は先頭）。開始日を確定したときと行を足したときに呼ぶ。 */
        sortRows() {
            this.rows.sort((a, b) => (b.valid_from || '9999-99-99').localeCompare(a.valid_from || '9999-99-99'));
        },

        /** 表示する適用終了日。1つ新しい行の開始日の前日。いちばん新しい行は「無期限」。 */
        validToText(row) {
            if (! row.valid_from) {
                return '—';
            }

            const newer = this.rows
                .map((other) => other.valid_from)
                .filter((from) => from && from > row.valid_from)
                .sort()[0];

            return newer ? dayBefore(newer) : '無期限';
        },

        errorsFor(row) {
            return this.rowErrors[row.key] || [];
        },

        /** すべての行を消して保存するときは、この得意先・商品の価格がすべて消えるため確かめる。 */
        confirmSubmit(event) {
            if (this.rows.length === 0 && ! confirm('この得意先・商品の価格をすべて削除します。よろしいですか？')) {
                event.preventDefault();
            }
        },
    };
}
