{{--
    在庫伝票（入庫・在庫調整・移動）の明細入力で使う Alpine.js のコンポーネント定義（004a design.html S1）。

    販売明細の documentForm（partials/document-form-script）は単価・税・金額の試算が前提のため使わない。
    行の追加・削除・ハンドルでの並べ替えは documentForm と同じ作り（@alpinejs/sort）。
    伝票ごとの違いは config で渡す：
      blankRow       … 行を追加したときの空の行（項目と初期値。App\Support\StockDocumentForm の *_FIELDS）
      lotLookupUrl   … 入庫だけ。入力したロット番号が登録済みかを調べる取得口（GET /lots/lookup）

    ロット管理しない商品の行では、ロットの欄を無効にして送らない（x-bind:disabled）。
    このファイルは @include で読み込む。モジュール（@vite）より先に実行されるため、Alpine の起動前にグローバル関数として定義される。
--}}
@include('partials.sortable-rows-script')
<script>
    function stockDocumentForm(config) {
        return {
            rows: config.rows,
            // 保存して戻ったときの行ごとのエラー。行のキー（送ったときの位置と同じ番号）で引く（RowErrors）。
            rowErrors: config.rowErrors,
            // 商品の選択肢（{ value, label, unit, lotManaged, expiryRequired }）。
            products: config.products,
            blankRow: config.blankRow,
            lotLookupUrl: config.lotLookupUrl ?? null,
            maxRows: config.maxRows ?? 100,
            nextKey: config.rows.length,
            lookupTimers: {},
            // 在庫調整・移動：商品ごとの既存のロット（{ value, lotNo, expiry }）と、現在の数の参考（倉庫-商品-ロット => {actual, available}）。
            lotOptions: config.lotOptions ?? {},
            stocks: config.stocks ?? {},
            // 在庫調整・移動：選んだ倉庫（ロットの並びと現在の数の参考に使う）。
            warehouseId: config.warehouseId ?? '',
            // 在庫調整：理由と、増やせる理由の値（AdjustmentReason::allowsIncrease()。画面とサーバーで同じ判定）。
            reason: config.reason ?? '',
            increaseReasons: config.increaseReasons ?? [],
            // ロットの選択肢の出し方。adjustment：全ロット（この倉庫に在庫のあるロットを先に、実在庫を添える）
            // transfer：移動元に実在庫のあるロットだけ（有効在庫を添える。design_transfer.html）。
            lotOptionMode: config.lotOptionMode ?? 'adjustment',

            init() {
                // 入力エラーで戻ったとき、入力済みのロット番号の照会結果を出し直す。
                this.rows.forEach((row) => this.lookupLot(row));
            },

            addRow() {
                if (this.rows.length >= this.maxRows) {
                    return;
                }

                this.rows.push({ ...this.blankRow, key: this.nextKey++, lookup: null });
            },

            removeRow(index) {
                if (this.rows.length <= 1) {
                    return;
                }

                this.rows.splice(index, 1);
            },

            productOf(row) {
                return this.products.find((product) => String(product.value) === String(row.product_id)) || null;
            },

            unitOf(row) {
                return this.productOf(row)?.unit ?? '';
            },

            isLotManaged(row) {
                return this.productOf(row)?.lotManaged ?? false;
            },

            /** 商品を選び直したとき。ロット管理しない商品に変えたら、ロットの欄を空にする（design_receipt.html）。 */
            onProductChange(row) {
                if (! this.isLotManaged(row)) {
                    for (const field of ['lot_no', 'expiry_date', 'manufactured_date', 'lot_id']) {
                        if (field in row) {
                            row[field] = '';
                        }
                    }
                }

                // 既存のロットの選択は商品ごとのため、商品を選び直したら必ず外す。
                if ('lot_id' in row) {
                    row.lot_id = '';
                }

                row.lookup = null;
                this.lookupLot(row);
            },

            errorsFor(row) {
                return this.rowErrors[row.key] || [];
            },

            /** 選んだ倉庫・商品・ロットの在庫の行（無ければ null）。画面内の参考だけ。 */
            stockOf(row, lotId = row.lot_id) {
                if (! this.warehouseId || ! row.product_id) {
                    return null;
                }

                return this.stocks[`${this.warehouseId}-${row.product_id}-${lotId || 0}`] ?? null;
            },

            /**
             * 行の商品の既存のロット。選んだ倉庫に在庫のあるロットを先に、その中は期限の近い順に並べる
             * （サーバーが期限の近い順に渡す）。表示は「番号（期限・この倉庫の実在庫 n）」。
             */
            lotOptionsFor(row) {
                const options = (this.lotOptions[row.product_id] ?? []).map((option) => {
                    const stock = this.stockOf(row, option.value);
                    const actual = stock ? stock.actual : '0';
                    const available = stock ? stock.available : '0';

                    return {
                        ...option,
                        hasStock: Number(actual) > 0,
                        label: this.lotOptionMode === 'transfer'
                            ? `${option.lotNo}（期限 ${option.expiry ?? 'なし'}・有効在庫 ${available}）`
                            : `${option.lotNo}（期限 ${option.expiry ?? 'なし'}・この倉庫の実在庫 ${actual}）`,
                    };
                });

                if (this.lotOptionMode === 'transfer') {
                    // 移動元に実在庫があるロットだけ（選んだまま在庫が無くなったロットは、選択を残すため出す）。
                    return options.filter((option) => option.hasStock || String(option.value) === String(row.lot_id));
                }

                return [...options.filter((option) => option.hasStock), ...options.filter((option) => ! option.hasStock)];
            },

            /** 「現在の数」の参考の表示（商品・ロット・倉庫が決まったら出す）。 */
            stockText(row) {
                if (! this.warehouseId || ! row.product_id || (this.isLotManaged(row) && ! row.lot_id)) {
                    return '';
                }

                const stock = this.stockOf(row) ?? { actual: '0', available: '0' };

                return `実在庫 ${stock.actual} ／ 有効在庫 ${stock.available}`;
            },

            /** 在庫調整：選んだ理由で増やせるか。 */
            increaseAllowed() {
                return this.increaseReasons.map(String).includes(String(this.reason));
            },

            /** 在庫調整：「減だけ」の理由に変えたら、増を選んでいた行を減に戻す。 */
            onReasonChange() {
                if (! this.increaseAllowed()) {
                    this.rows.forEach((row) => {
                        if ('direction' in row) {
                            row.direction = 'decrease';
                        }
                    });
                }
            },

            /**
             * 入庫：入力したロット番号がその商品に登録済みなら、「登録済みのロットに足します」と期限を出す（画面内のみ。
             * 決めるのは保存のときのサーバー）。入力のたびに送りすぎないよう、少し間を置いて調べる。
             */
            lookupLot(row) {
                if (! this.lotLookupUrl || ! ('lot_no' in row)) {
                    return;
                }

                clearTimeout(this.lookupTimers[row.key]);

                const lotNo = String(row.lot_no ?? '').trim();

                if (! this.isLotManaged(row) || lotNo === '') {
                    row.lookup = null;

                    return;
                }

                this.lookupTimers[row.key] = setTimeout(async () => {
                    const params = new URLSearchParams({ product_id: row.product_id, lot_no: lotNo });

                    try {
                        const response = await fetch(`${this.lotLookupUrl}?${params.toString()}`, { headers: { 'Accept': 'application/json' } });
                        const data = response.ok ? await response.json() : null;

                        // 調べている間に入力が変わっていたら、古い結果は使わない。
                        if (String(row.lot_no ?? '').trim() === lotNo) {
                            row.lookup = data && data.found ? data : null;
                        }
                    } catch (error) {
                        row.lookup = null;
                    }
                }, 300);
            },

            /** ハンドルのドラッグで並べ替えた行を、rows の position の位置へ入れ直す（partials/sortable-rows-script）。 */
            moveRow(item, position) {
                moveSortedRow(this.rows, this.$refs.detailRows, item, position);
            },
        };
    }
</script>
