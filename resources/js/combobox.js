/*
 * コンボボックス（文字を入力して候補を絞り込み、1つを選ぶ入力欄）。
 *
 * 件数の多い選択肢（得意先・商品）を、コードや名称の一部で探して選べるようにする。
 * 見た目と送信用の hidden input は resources/views/components/combobox.blade.php が持つ。
 *
 * - options は { value, label } の配列。label の部分一致（大文字小文字を区別しない）で絞り込む。
 * - 選んだ値は x-modelable="value" で呼び出し側の x-model と結ぶ。
 * - 値を選び直したときだけ combobox-change イベントを出す（セレクトの change と同じタイミング）。
 *   x-modelable から呼び出し側の値への反映は次の描画まで遅れるため、受け取る側は event.detail.value を
 *   先に自分の値へ入れてから処理する。
 * - 自由入力は値にしない。確定せずに閉じたら、入力欄を選択中の値の表示へ戻す。空欄で閉じたら未選択に戻す。
 * - value は初期値。呼び出し側に結ぶ値が無い場合（一覧の検索条件。初期値はクエリパラメータ）に使う。
 * - submitOnEnter を true にすると、候補リストが閉じているときの Enter で所属するフォームを送信する
 *   （一覧の検索条件。他の文字入力欄と同じく Enter で検索できるようにする）。入力フォームでは使わない。
 * - 候補リストは position: fixed で入力欄の直下に出す。明細表を包む横スクロールの枠の中でも
 *   リストが切れないようにするため。位置がずれないよう、スクロールや画面サイズの変更では閉じる。
 * - 入力欄の下に余白が足りず、上のほうが広いときは入力欄の上に出す。高さはどちらでも余白に収まるよう抑え、
 *   リストの中のスクロールで全部の候補に届くようにする（2026-11-01 ユーザー報告の不具合）。
 *   スクロールすると閉じる作りのため、画面の外へはみ出した候補には届く方法が無かった。
 */

/** 候補リストの高さの上限（px）。余白がこれより狭いときは余白に合わせて低くする。 */
const PANEL_MAX_HEIGHT = 256;

/** 入力欄と候補リストの間の隙間（px）。 */
const PANEL_GAP = 4;

/** 候補リストと画面の端の間に残す余白（px）。 */
const VIEWPORT_MARGIN = 8;

export default function combobox({ options = [], value = '', submitOnEnter = false } = {}) {
    return {
        options,
        value: value === null ? '' : String(value),
        submitOnEnter,
        query: '',
        open: false,
        activeIndex: -1,
        panelStyle: '',

        init() {
            // x-modelable の初期値は init の後に入るため、表示は次の描画で合わせる。
            this.$nextTick(() => {
                this.query = this.labelOf(this.value);
            });

            // 呼び出し側から値が変わった場合（区分の切り替えで空になる等）も表示を合わせる。
            this.$watch('value', (value) => {
                if (! this.open) {
                    this.query = this.labelOf(value);
                }
            });

            const closeOnMove = (event) => {
                if (this.open && ! this.$refs.panel.contains(event.target)) {
                    this.cancel();
                }
            };

            window.addEventListener('scroll', closeOnMove, true);
            window.addEventListener('resize', closeOnMove);
        },

        labelOf(value) {
            const option = this.options.find((item) => String(item.value) === String(value));

            return option ? option.label : '';
        },

        /** 絞り込んだ候補。選択中の表示のまま開いたときは全件を出す（選び直しやすくするため）。 */
        filtered() {
            const query = this.query.trim().toLowerCase();

            if (query === '' || query === this.labelOf(this.value).toLowerCase()) {
                return this.options;
            }

            return this.options.filter((item) => item.label.toLowerCase().includes(query));
        },

        show() {
            const rect = this.$refs.input.getBoundingClientRect();
            const spaceBelow = window.innerHeight - rect.bottom - PANEL_GAP - VIEWPORT_MARGIN;
            const spaceAbove = rect.top - PANEL_GAP - VIEWPORT_MARGIN;
            // 下に出すのが基本。下に上限の高さぶんの余白が無く、上のほうが広いときだけ上に出す。
            const placeAbove = spaceBelow < PANEL_MAX_HEIGHT && spaceAbove > spaceBelow;
            const maxHeight = Math.max(0, Math.min(PANEL_MAX_HEIGHT, placeAbove ? spaceAbove : spaceBelow));
            // 上に出すときは下端を入力欄の上にそろえる（候補が少なくて低いリストでも入力欄から離れない）。
            const vertical = placeAbove
                ? `bottom: ${window.innerHeight - rect.top + PANEL_GAP}px;`
                : `top: ${rect.bottom + PANEL_GAP}px;`;

            this.panelStyle = `${vertical} left: ${rect.left}px; min-width: ${rect.width}px; max-height: ${maxHeight}px;`;
            this.open = true;
            this.activeIndex = this.filtered().findIndex((item) => String(item.value) === String(this.value));
        },

        onInput() {
            if (! this.open) {
                this.show();
            }

            this.activeIndex = this.filtered().length > 0 ? 0 : -1;
        },

        move(step) {
            if (! this.open) {
                this.show();

                return;
            }

            const count = this.filtered().length;

            if (count === 0) {
                return;
            }

            this.activeIndex = Math.min(Math.max(this.activeIndex + step, 0), count - 1);
            this.$nextTick(() => {
                this.$refs.panel.querySelector(`[data-index="${this.activeIndex}"]`)?.scrollIntoView({ block: 'nearest' });
            });
        },

        /** Enter。開いていなければ、submitOnEnter のときだけフォームを送信する（入力フォームでは送信させない）。 */
        confirm() {
            if (! this.open) {
                if (this.submitOnEnter) {
                    this.$root.closest('form')?.requestSubmit();
                }

                return;
            }

            const option = this.filtered()[this.activeIndex];

            if (option) {
                this.select(option);
            } else {
                this.cancel();
            }
        },

        select(option) {
            const next = option ? String(option.value) : '';
            const changed = next !== String(this.value ?? '');

            this.value = next;
            this.query = option ? option.label : '';
            this.open = false;

            if (changed) {
                this.$dispatch('combobox-change', { value: next });
            }
        },

        /**
         * 値を外から初期の値へ戻す（一覧の検索パネルの「クリア」から search-reset で呼ばれる）。
         * 選び直しではないため combobox-change は出さない。
         */
        reset(value = '') {
            this.value = value === null ? '' : String(value);
            this.query = this.labelOf(this.value);
            this.open = false;
        },

        /** 確定せずに閉じる。空欄なら未選択に戻し、それ以外は選択中の値の表示へ戻す。 */
        cancel() {
            if (this.query.trim() === '') {
                this.select(null);

                return;
            }

            this.query = this.labelOf(this.value);
            this.open = false;
        },
    };
}
