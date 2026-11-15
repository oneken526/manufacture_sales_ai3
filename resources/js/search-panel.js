/*
 * 一覧の検索パネル（resources/views/components/search-panel.blade.php）の「クリア」。
 *
 * 画面の入力だけを初期の値に戻す。送信はしないので、一覧の結果と覚えた検索条件は「検索」を押すまで変わらない
 * （2026-11-03 ユーザー判断。design.html S8）。
 *
 * 初期の値は各入力部品が data 属性で持つ（search-text・search-select・search-date-range は data-default、
 * search-checkbox-group は各チェックボックスの data-default-checked）。コンボボックスは Alpine の状態を持つため、
 * data-search-reset を付けた部品へ search-reset イベントを送り、部品側で戻させる。
 */
export default function searchPanel() {
    return {
        clear() {
            for (const el of this.$root.querySelectorAll('input, select')) {
                if (el.type === 'checkbox') {
                    el.checked = el.dataset.defaultChecked === '1';
                } else if (el.tagName === 'SELECT') {
                    el.value = el.dataset.default ?? '';

                    // 空の選択肢を持たない項目（状態の 有効のみ／無効のみ／すべて など）は、先頭が初期の値。
                    if (el.selectedIndex === -1) {
                        el.selectedIndex = 0;
                    }
                } else if (el.hasAttribute('data-default')) {
                    el.value = el.dataset.default;
                }
            }

            for (const el of this.$root.querySelectorAll('[data-search-reset]')) {
                el.dispatchEvent(new CustomEvent('search-reset'));
            }
        },
    };
}
