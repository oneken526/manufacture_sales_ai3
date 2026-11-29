{{--
    伝票の入力フォーム（見積・受注）で使うAlpine.jsのコンポーネント定義（design.html D10）。

    明細行の動的な追加・削除と、行金額・小計の即時表示を行う。素のJavaScriptだと行ごとの
    name属性のインデックス振り直しが典型的なバグ源になるため、x-for のインデックスから組み立てる。

    ここで計算するのは行金額と小計の「表示」だけで、保存されるのはサーバーが計算した値。
    JS側に消費税・端数処理のロジックを複製しない（000のS5 / design.html S3）。
    消費税額・税込合計は、入力中の明細をサーバーへ送り、保存と同じ計算で試算した結果を表示する
    （DocumentTotalsController。2026-10-15 ユーザー判断）。

    見積と受注で違うのは次の点で、どれも設定で切り替える。
      validUntilDays        … 見積のみ。日付を変えたとき有効期限の初期値を再計算する日数
      deliveryAddresses     … 受注のみ。得意先ごとの納品先。得意先を変えたら選択肢を入れ替える
      withWarehouse         … 受注のみ（004b）。ヘッダと商品行の出荷倉庫。得意先を選ぶとヘッダに得意先の既定の出荷倉庫が入り、
                              行を足したとき・ヘッダを変えたとき・区分を商品へ変えたとき、出荷倉庫が空の商品行にヘッダの値を入れる

    このファイルは @include で読み込む。モジュール（@vite）より先に実行されるため、
    Alpineの起動前にグローバル関数として定義される。
--}}
@include('partials.sortable-rows-script')
<script>
    function documentForm(config) {
        return {
            rows: config.rows,
            // 保存して戻ったときの行ごとのエラー。入力エラー後の行は、キー（row.key）が送ったときの位置と同じ番号で
            // 作られる（DocumentForm::rows）ため、位置ではなく行のキーで引き、並べ替え・削除のあとも行と一緒に動かす。
            rowErrors: config.rowErrors,
            // 得意先・商品のコンボボックスの選択肢（{ value, label }。商品は unit / taxLabel も持つ）。
            customers: config.customers ?? [],
            products: config.products,
            unitPriceUrl: config.unitPriceUrl,
            typeProduct: config.typeProduct,
            typeDiscount: config.typeDiscount,
            typeNote: config.typeNote,
            customerId: config.customerId,
            // 単価の適用日（見積は見積日、受注は受注日）。
            documentDate: config.documentDate,
            // 見積のみ。null なら有効期限の再計算をしない。
            validUntilDays: config.validUntilDays ?? null,
            validUntil: config.validUntil ?? '',
            // 有効期限を手で変えた後は、日付の変更で初期値を上書きしない。
            validUntilTouched: false,
            // 受注のみ。得意先ID => 納品先の配列。
            deliveryAddresses: config.deliveryAddresses ?? {},
            deliveryAddressId: config.deliveryAddressId ?? '',
            // 受注のみ。得意先ID => {limit, used}。得意先を選んだ時点に与信の状況を出すため（S7）。
            credits: config.credits ?? {},
            // 受注のみ（004b design.html S3）。出荷倉庫の選択肢（{ value, label }）・得意先ID => 既定の出荷倉庫のID・ヘッダの値。
            withWarehouse: config.withWarehouse ?? false,
            warehouses: config.warehouses ?? [],
            customerWarehouses: config.customerWarehouses ?? {},
            warehouseId: config.warehouseId ?? '',
            nextKey: config.rows.length,
            // 金額の試算（入力中の明細を、保存と同じ計算でサーバーが計算する。2026-10-15 ユーザー判断）。
            // context は受注のとき 'order'（与信の「残り／超過」も税込合計で返してもらう）。
            totalsUrl: config.totalsUrl,
            context: config.context ?? 'quotation',
            totalsHtml: null,
            // idle（未送信）／loading（計算中）／ready（表示中）／empty（計算できる行が無い）／no-customer／error
            totalsStatus: 'idle',
            creditEstimate: null,
            // 試算で受け取った行金額（入力の行の位置 => 得意先の端数処理方式で円へ丸めた値）。入力が変わったら空に戻す。
            lineAmounts: {},
            estimateSeq: 0,
            estimateTimer: null,

            init() {
                // 明細・得意先・日付が変わったら、少し間を置いて試算し直す（入力のたびに送りすぎない）。
                this.$watch('rows', () => this.scheduleEstimate());
                this.$watch('customerId', () => this.scheduleEstimate());
                this.$watch('documentDate', () => this.scheduleEstimate());
                this.requestEstimate();
            },

            scheduleEstimate() {
                // 古い行金額を出さないよう、次の試算が届くまでは画面の目安に戻す。
                this.lineAmounts = {};
                clearTimeout(this.estimateTimer);
                this.estimateTimer = setTimeout(() => this.requestEstimate(), 300);
            },

            /**
             * 入力中の明細をサーバーへ送り、金額欄の HTML と与信の「残り／超過」を受け取る（保存はしない）。
             * 送るたびに番号を振り、最新の番号の応答だけを表示に使う（古い応答が後から届いても上書きしない）。
             */
            async requestEstimate() {
                const seq = ++this.estimateSeq;

                if (! this.customerId) {
                    // 得意先が決まらないと端数処理の方式が決まらないため、消費税は計算しない。
                    this.totalsHtml = null;
                    this.totalsStatus = 'no-customer';
                    this.creditEstimate = null;
                    this.lineAmounts = {};

                    return;
                }

                this.totalsStatus = 'loading';

                try {
                    const response = await fetch(this.totalsUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': this.$root.querySelector('input[name=_token]')?.value ?? '',
                        },
                        body: JSON.stringify({
                            customer_id: this.customerId,
                            context: this.context,
                            details: this.rows.map((row) => ({
                                detail_type: row.detail_type,
                                product_id: row.product_id,
                                product_name: row.product_name,
                                quantity: row.quantity,
                                unit_price: row.unit_price,
                                discount_amount: row.discount_amount,
                            })),
                        }),
                    });

                    if (seq !== this.estimateSeq) {
                        return;
                    }

                    if (! response.ok) {
                        throw new Error(String(response.status));
                    }

                    const data = await response.json();

                    if (seq !== this.estimateSeq) {
                        return;
                    }

                    this.totalsHtml = data.html;
                    this.totalsStatus = data.html ? 'ready' : 'empty';
                    this.creditEstimate = data.credit;
                    this.lineAmounts = data.lines ?? {};
                } catch (error) {
                    if (seq === this.estimateSeq) {
                        this.totalsHtml = null;
                        this.totalsStatus = 'error';
                        this.creditEstimate = null;
                        this.lineAmounts = {};
                    }
                }
            },

            /** 試算の金額欄が出ていないときの案内。 */
            totalsGuide() {
                return {
                    'no-customer': '得意先を選ぶと消費税と税込合計を表示します。',
                    empty: '明細を入力すると消費税と税込合計を表示します。',
                    error: '金額を計算できませんでした（保存はできます）。',
                }[this.totalsStatus] ?? '計算中…';
            },

            addRow() {
                this.rows.push({
                    key: this.nextKey++,
                    id: null,
                    detail_type: this.typeProduct,
                    product_id: '',
                    product_name: '',
                    quantity: '1',
                    unit_price: '',
                    discount_amount: '',
                    // 受注のみ。足した行にはヘッダの出荷倉庫を入れる（S3）。
                    warehouse_id: this.withWarehouse ? this.warehouseId : '',
                });
            },

            removeRow(index) {
                if (this.rows.length <= 1) {
                    return;
                }

                // 画面から消すだけ。保存時に「送られてこなかった既存行」として削除される。
                this.rows.splice(index, 1);
            },

            onTypeChange(row) {
                // 区分を変えたら、その区分で使わない項目を空に戻す（前の区分の値を持ち越さない）。
                if (row.detail_type === this.typeProduct) {
                    row.product_name = '';

                    if (row.quantity === '') {
                        row.quantity = '1';
                    }

                    // 区分を商品へ変えた行も、出荷倉庫が空ならヘッダの値を入れる（受注のみ。design_order.html）。
                    if (this.withWarehouse && ! row.warehouse_id) {
                        row.warehouse_id = this.warehouseId;
                    }

                    return;
                }

                row.product_id = '';
                // 値引き・備考の行は出荷倉庫を持たない（保存のときにも空にする）。
                row.warehouse_id = '';
                row.quantity = '';
                row.discount_amount = '';

                if (row.detail_type === this.typeNote) {
                    row.unit_price = '';
                }
            },

            productOf(row) {
                return this.products.find((product) => String(product.value) === String(row.product_id)) || null;
            },

            unitOf(row) {
                const product = row.detail_type === this.typeProduct ? this.productOf(row) : null;

                return product ? product.unit : '';
            },

            taxLabelOf(row) {
                const product = this.productOf(row);

                return product ? (product.taxLabel || '') : '';
            },

            errorsFor(row) {
                return this.rowErrors[row.key] || [];
            },

            /** ハンドルのドラッグで並べ替えた行を、rows の position の位置へ入れ直す（partials/sortable-rows-script）。 */
            moveRow(item, position) {
                moveSortedRow(this.rows, this.$refs.detailRows, item, position);
            },

            async onProductChange(row) {
                if (! row.product_id) {
                    return;
                }

                const price = await this.fetchUnitPrice(row.product_id);

                // 単価が決まらなかった場合は0を入れず入力を促す（0円での登録を防ぐ）。
                if (price === null) {
                    row.unit_price = '';
                    window.alert('この商品の単価が価格マスタ・標準単価のどちらからも決まりませんでした。単価を入力してください。');

                    return;
                }

                row.unit_price = price;
            },

            async fetchUnitPrice(productId) {
                const params = new URLSearchParams({ product_id: productId });

                if (this.customerId) {
                    params.set('customer_id', this.customerId);
                }

                if (this.documentDate) {
                    params.set('date', this.documentDate);
                }

                try {
                    const response = await fetch(`${this.unitPriceUrl}?${params.toString()}`, {
                        headers: { 'Accept': 'application/json' },
                    });

                    if (! response.ok) {
                        return null;
                    }

                    const data = await response.json();

                    return data.unit_price === null ? null : String(data.unit_price);
                } catch (error) {
                    return null;
                }
            },

            /** 現在の得意先に紐づく納品先（受注のみ）。 */
            availableDeliveryAddresses() {
                return this.deliveryAddresses[this.customerId] || [];
            },

            /** 選択中の得意先の与信状況（受注のみ）。未選択・未設定ならnull。 */
            credit() {
                return this.credits[this.customerId] || null;
            },

            /** 与信限度額が設定されているか。0（未設定）はチェック対象外（S7）。 */
            hasCreditLimit() {
                const credit = this.credit();

                return credit !== null && credit.limit !== null;
            },

            /**
             * 与信の残り／超過。試算の税込合計を使ってサーバーが計算した額を出す（確定時に記録される超過額と
             * 同じ計算。2026-10-15 ユーザー判断）。試算の結果がまだ無いときは「計算中…」。
             */
            creditRemainingText() {
                if (! this.hasCreditLimit()) {
                    return '';
                }

                return this.creditEstimate?.text ?? '計算中…';
            },

            creditIsExceeded() {
                return this.hasCreditLimit() && (this.creditEstimate?.exceeded ?? false);
            },

            creditLimitText() {
                const credit = this.credit();

                return credit === null || credit.limit === null ? '' : this.format(Number(credit.limit)) + ' 円';
            },

            creditUsedText() {
                const credit = this.credit();

                return credit === null ? '' : this.format(Number(credit.used)) + ' 円';
            },

            onCustomerChange() {
                // 得意先を変えたら納品先の選択肢を入れ替え、選択済みの値が新しい得意先に
                // 属さない場合はクリアする（design_order.html「選択肢」）。
                const available = this.availableDeliveryAddresses();

                if (! available.some((address) => String(address.id) === String(this.deliveryAddressId))) {
                    const preset = available.find((address) => address.is_default);
                    this.deliveryAddressId = preset ? String(preset.id) : '';
                }

                // 受注のみ：ヘッダの出荷倉庫に、得意先の既定の出荷倉庫を入れ直す（納品先の初期値と同じ動き。004b design.html S3）。
                if (this.withWarehouse) {
                    const preset = this.customerWarehouses[this.customerId];
                    this.warehouseId = preset ? String(preset) : '';
                    this.onWarehouseChange();
                }

                // 手で調整した単価を無断で上書きしない（design_quotation.html「操作と処理」）。
                this.confirmRefreshUnitPrices('得意先を変えました。明細の単価を新しい得意先の価格で取り直しますか？');
            },

            /** ヘッダの出荷倉庫を変えたら、出荷倉庫が空の商品行にヘッダの値を入れる（入っている行は変えない。004b design.html S3）。 */
            onWarehouseChange() {
                if (! this.withWarehouse || ! this.warehouseId) {
                    return;
                }

                for (const row of this.rows) {
                    if (row.detail_type === this.typeProduct && ! row.warehouse_id) {
                        row.warehouse_id = this.warehouseId;
                    }
                }
            },

            onDocumentDateChange() {
                if (this.validUntilDays !== null && ! this.validUntilTouched && this.documentDate) {
                    const base = new Date(this.documentDate);
                    base.setDate(base.getDate() + this.validUntilDays);
                    this.validUntil = base.toISOString().slice(0, 10);
                }

                this.confirmRefreshUnitPrices('日付を変えました。価格の適用日が変わるため、明細の単価を取り直しますか？');
            },

            async confirmRefreshUnitPrices(message) {
                const targets = this.rows.filter((row) => row.detail_type === this.typeProduct && row.product_id);

                if (targets.length === 0 || ! window.confirm(message)) {
                    return;
                }

                for (const row of targets) {
                    const price = await this.fetchUnitPrice(row.product_id);

                    if (price !== null) {
                        row.unit_price = price;
                    }
                }
            },

            lineAmount(row) {
                if (row.detail_type === this.typeNote) {
                    return 0;
                }

                const quantity = row.detail_type === this.typeDiscount ? 1 : Number(row.quantity || 0);
                const unitPrice = Number(row.unit_price || 0);
                const discount = row.detail_type === this.typeProduct ? Number(row.discount_amount || 0) : 0;

                // 行値引きはマイナスで持つ（2026-11-01 ユーザー判断）ため足す。
                return quantity * unitPrice + discount;
            },

            /**
             * 行の金額の表示。試算で受け取ったサーバーの行金額（得意先の端数処理方式で円へ丸めた、保存と同じ値）が
             * あればそれを出し、無ければ（試算の待ち中・得意先が未選択など）画面で掛け算した目安を出す（2026-11-01 ユーザー判断）。
             */
            lineAmountText(row, index) {
                if (row.detail_type === this.typeNote) {
                    return '';
                }

                const serverAmount = this.lineAmounts[index];

                return this.format(serverAmount !== undefined ? Number(serverAmount) : this.lineAmount(row));
            },

            subtotalText() {
                const total = this.rows.reduce((sum, row) => sum + this.lineAmount(row), 0);

                return this.format(total) + ' 円';
            },

            format(value) {
                return new Intl.NumberFormat('ja-JP', { minimumFractionDigits: 0, maximumFractionDigits: 2 }).format(value);
            },
        };
    }
</script>
