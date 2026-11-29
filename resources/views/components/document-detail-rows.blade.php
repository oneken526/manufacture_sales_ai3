{{-- 伝票明細の入力行（見積・受注で共通。design.html S3「明細の区分」／S1「明細行の動的追加・削除」）。

     親の <form> に置いた x-data="documentForm(...)" のスコープ内で使う（Alpineのスコープは
     DOMの入れ子で決まるため、この部品側で x-data を持たない）。行の追加・削除・区分の出し分け・
     金額のプレビューは partials/document-form-script の documentForm() が持つ。

     区分で入力できる項目が変わる。隠した入力は送信されないよう disabled にする
     （x-show は display を切るだけで送信は止まらないため）。

     画面の自動計算は表示プレビューに限定し、税率ごとの集計・消費税・端数処理を含む正式な金額は
     必ずサーバー側が計算して保存する（000のS5 / design.html S3）。

     quantityLabel: 数量列の見出し（見積は「数量」、受注は「受注数」）。
     withWarehouse: 受注のときだけ true。商品行に出荷倉庫の列を出す（004b design.html S3。見積の画面は変えない）。
                    列の幅は 003 の明細の表に収めるため、商品／品名の欄を詰める。 --}}
@props(['quantityLabel' => '数量', 'withWarehouse' => false])

@php
    $productWidth = $withWarehouse ? 'w-[200px]' : 'w-[240px]';
@endphp

<div class="overflow-x-auto">
    <table class="w-full border-collapse text-sm">
        <thead>
            <tr class="border-b border-[#c0c4cc] text-left whitespace-nowrap text-[#565d6b]">
                {{-- 並べ替えのハンドルの列（見出しは空）。 --}}
                <th class="w-6 py-3 pl-3"></th>
                <th class="px-3 py-3 font-semibold">行</th>
                <th class="px-3 py-3 font-semibold">区分 <span class="text-[#b91c1c]">*</span></th>
                <th class="px-3 py-3 font-semibold">商品／品名 <span class="text-[#b91c1c]">*</span></th>
                @if ($withWarehouse)
                    <th class="px-3 py-3 font-semibold">出荷倉庫</th>
                @endif
                <th class="px-3 py-3 font-semibold">単位</th>
                <th class="px-3 py-3 font-semibold">{{ $quantityLabel }}</th>
                <th class="px-3 py-3 font-semibold">単価</th>
                <th class="px-3 py-3 font-semibold">行値引き</th>
                <th class="px-3 py-3 font-semibold">税区分</th>
                <th class="px-3 py-3 text-right font-semibold">金額</th>
                <th class="px-3 py-3 font-semibold">操作</th>
            </tr>
        </thead>
        {{-- 行の左のハンドルを掴んでドラッグすると、明細の順番を変えられる（2026-11-02 ユーザー依頼）。
             並べ替えの対象は tr だけ（x-for の template を数えないため）。ハンドル以外（入力の欄の文字選択・
             コンボボックス）ではドラッグを始めない。並べ替えた結果は moveRow() が rows に反映し、保存すると
             行番号が画面の順に振り直される（識別子は変わらない）。
             x-sort:item には行のデータを渡す（行のキーは 0 から始まり、プラグインは 0 の値を「未指定」とみなすため）。 --}}
        <tbody x-ref="detailRows" x-sort="moveRow($item, $position)" x-sort:config="{ draggable: 'tr', chosenClass: 'bg-[#f5f7fa]' }">
            <template x-for="(row, index) in rows" x-bind:key="row.key">
                {{-- 行は上詰め。文字だけのセルは入力欄と同じ高さ（h-9）の枠の中で上下の真ん中に置き、各セルの1行目をそろえる。
                     入力エラーの文字で行が伸びても、そろったままにするため（2026-11-07 ユーザー判断。design-standards.md）。 --}}
                <tr x-sort:item="row" class="border-b border-[#eef0f3] align-top last:border-0">
                    <td class="py-3 pl-3">
                        <span x-sort:handle role="button" aria-label="ドラッグして並べ替え" title="ドラッグして並べ替え"
                            class="inline-flex h-9 w-5 cursor-grab items-center justify-center text-lg leading-none text-[#8a90a0] select-none active:cursor-grabbing">⠿</span>
                    </td>
                    <td class="px-3 py-3"><div class="flex h-9 items-center" x-text="index + 1"></div></td>
                    <td class="px-3 py-3">
                        {{-- 既存行のIDを送る。新規行は空で送り、差分更新で挿入として扱われる（S6）。 --}}
                        <input type="hidden" x-bind:name="`details[${index}][id]`" x-bind:value="row.id ?? ''">
                        <select x-bind:name="`details[${index}][detail_type]`" x-model.number="row.detail_type"
                            x-on:change="onTypeChange(row)"
                            class="h-9 w-[92px] rounded-md border border-[#c0c4cc] bg-white px-2 text-sm">
                            @foreach (\App\Enums\DetailType::options() as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </td>
                    <td class="px-3 py-3">
                        {{-- 商品はコード・名称の一部で絞り込んで選ぶ。商品行以外では隠し、送信もしない。 --}}
                        <x-combobox options="products" name="`details[${index}][product_id]`"
                            disabled="row.detail_type !== typeProduct"
                            x-show="row.detail_type === typeProduct" class="{{ $productWidth }}"
                            x-model="row.product_id" x-on:combobox-change="row.product_id = $event.detail.value; onProductChange(row)" />
                        <input type="text" x-show="row.detail_type !== typeProduct"
                            x-bind:name="`details[${index}][product_name]`" x-model="row.product_name"
                            x-bind:disabled="row.detail_type === typeProduct"
                            x-bind:placeholder="row.detail_type === typeDiscount ? '例：お付き合い値引き' : '例：※納期は受注後にご相談ください'"
                            maxlength="200"
                            class="h-9 {{ $productWidth }} rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                        <template x-for="message in errorsFor(row)" x-bind:key="message">
                            <p class="mt-1.5 text-xs text-[#b91c1c]" x-text="message"></p>
                        </template>
                    </td>
                    @if ($withWarehouse)
                        <td class="px-3 py-3">
                            {{-- 出荷倉庫は商品行だけ（値引き・備考の行は欄を出さず、送信もしない。保存のときにも空にする）。
                                 選択肢はヘッダと同じ（有効な通常の倉庫＋この受注が持っている倉庫）。 --}}
                            <select x-show="row.detail_type === typeProduct"
                                x-bind:name="`details[${index}][warehouse_id]`" x-model="row.warehouse_id"
                                x-bind:disabled="row.detail_type !== typeProduct"
                                class="h-9 w-[140px] rounded-md border border-[#c0c4cc] bg-white px-2 text-sm">
                                <option value="">（未選択）</option>
                                <template x-for="warehouse in warehouses" x-bind:key="warehouse.value">
                                    <option x-bind:value="String(warehouse.value)" x-text="warehouse.label" x-bind:selected="String(warehouse.value) === String(row.warehouse_id)"></option>
                                </template>
                            </select>
                        </td>
                    @endif
                    <td class="px-3 py-3 whitespace-nowrap text-[#565d6b]"><div class="flex h-9 items-center" x-text="unitOf(row)"></div></td>
                    <td class="px-3 py-3">
                        {{-- 明細の数値の欄（数量・単価・行値引き）は、ブラウザの入力チェック（吹き出し）で送信を止めない
                             （2026-11-01 ユーザー判断）。step="any" で矢印ボタン・上下キーは1ずつ増減し、小数も手で入力でき、
                             下限（min）も付けない。値の正しさ（数量は0より大きい・小数2桁まで・量り売りでない商品は整数、
                             単価は小数2桁まで、行値引きは0以上の整数）は保存したときにサーバーが確かめ、必須チェックと
                             同じくその行の下に赤い文字でエラーを出す（吹き出しで止めるとエラーの出方がそろわないため）。 --}}
                        <input type="number" step="any"
                            x-show="row.detail_type === typeProduct"
                            x-bind:name="`details[${index}][quantity]`" x-model="row.quantity"
                            x-bind:disabled="row.detail_type !== typeProduct"
                            class="h-9 w-[88px] rounded-md border border-[#c0c4cc] bg-white px-2 text-right text-sm">
                    </td>
                    <td class="px-3 py-3">
                        <input type="number" step="any"
                            x-show="row.detail_type !== typeNote"
                            x-bind:name="`details[${index}][unit_price]`" x-model="row.unit_price"
                            x-bind:disabled="row.detail_type === typeNote"
                            x-bind:placeholder="row.detail_type === typeDiscount ? '-5000' : ''"
                            class="h-9 w-[112px] rounded-md border border-[#c0c4cc] bg-white px-2 text-right text-sm">
                    </td>
                    <td class="px-3 py-3">
                        {{-- 行値引きは1円単位の整数で、値引き行の単価と同じくマイナスで入れる（2026-10-15・2026-11-01 ユーザー判断）。
                             DB は小数2桁のまま、入力だけ整数に制限している。整数・マイナスかどうかはサーバーが確かめる
                             （上の数量の欄のコメントのとおり、吹き出しでは止めない）。 --}}
                        <input type="number" step="any" placeholder="-500"
                            x-show="row.detail_type === typeProduct"
                            x-bind:name="`details[${index}][discount_amount]`" x-model="row.discount_amount"
                            x-bind:disabled="row.detail_type !== typeProduct"
                            class="h-9 w-[104px] rounded-md border border-[#c0c4cc] bg-white px-2 text-right text-sm">
                    </td>
                    <td class="px-3 py-3">
                        {{-- 商品行は商品マスタの税区分を表示（保存時に写す）。値引き行は税区分を選ばず、
                             税率ごとの商品の合計の金額比で按分する（2026-11-01 ユーザー判断。design.html S3・D2）。 --}}
                        <div class="flex h-9 items-center">
                            <span x-show="row.detail_type === typeProduct" class="whitespace-nowrap text-[#565d6b]" x-text="taxLabelOf(row)"></span>
                            <span x-show="row.detail_type === typeDiscount" class="whitespace-nowrap text-[#8a90a0]">按分</span>
                        </div>
                    </td>
                    <td class="px-3 py-3 text-right whitespace-nowrap"><div class="flex h-9 items-center justify-end" x-text="lineAmountText(row, index)"></div></td>
                    <td class="px-3 py-3">
                        <button type="button" x-on:click="removeRow(index)" x-bind:disabled="rows.length <= 1"
                            class="inline-flex h-9 items-center justify-center whitespace-nowrap rounded-md bg-[#111111] px-3 text-[13px] font-semibold text-white disabled:opacity-40">削除</button>
                    </td>
                </tr>
            </template>
        </tbody>
    </table>
</div>
