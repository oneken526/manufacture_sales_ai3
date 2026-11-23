{{-- 在庫伝票（入庫・在庫調整・移動）の明細の入力行（004a design.html S1）。

     親の <form> に置いた x-data="stockDocumentForm(...)" のスコープの中で使う（partials/stock-form-script）。
     販売明細の部品（document-detail-rows）は単価・税の列が前提のため使わない。列の違いは mode で切り替える。
       receipt    … 入庫：ロット番号の入力・賞味期限・製造日
       adjustment … 在庫調整：既存のロットの選択・増減（減／増）・現在の数（参考）
       transfer   … 移動の出庫：移動元に在庫のある既存のロットの選択・移動元の数（参考）

     ロット管理しない商品の行では、ロットの欄を無効にして送らない（x-bind:disabled）。
     数の欄は step="any" で、min・max は付けない（ブラウザの吹き出しで送信を止めない。正しさはサーバーが確かめる）。
     入力欄のある表のため、行は上詰めにし、文字だけのセルは36pxの枠の中で上下の真ん中に置く（design-standards.md）。 --}}
@props(['mode' => 'receipt'])

<div class="overflow-x-auto">
    <table class="w-full border-collapse text-sm">
        <thead>
            <tr class="border-b border-[#c0c4cc] text-left whitespace-nowrap text-[#565d6b]">
                <th class="w-6 py-3 pl-3"></th>
                <th class="px-3 py-3 font-semibold">行</th>
                <th class="px-3 py-3 font-semibold">商品 <span class="text-[#b91c1c]">*</span></th>
                @if ($mode === 'receipt')
                    <th class="px-3 py-3 font-semibold">ロット番号</th>
                    <th class="px-3 py-3 font-semibold">賞味期限</th>
                    <th class="px-3 py-3 font-semibold">製造日</th>
                @endif
                @if (in_array($mode, ['adjustment', 'transfer'], true))
                    <th class="px-3 py-3 font-semibold">ロット</th>
                @endif
                @if ($mode === 'adjustment')
                    <th class="px-3 py-3 font-semibold">増減 <span class="text-[#b91c1c]">*</span></th>
                @endif
                <th class="px-3 py-3 font-semibold">数 <span class="text-[#b91c1c]">*</span></th>
                <th class="px-3 py-3 font-semibold">単位</th>
                @if ($mode === 'adjustment')
                    <th class="px-3 py-3 font-semibold">（参考）現在の数</th>
                @elseif ($mode === 'transfer')
                    <th class="px-3 py-3 font-semibold">（参考）移動元の数</th>
                @endif
                <th class="px-3 py-3 font-semibold">操作</th>
            </tr>
        </thead>
        <tbody x-ref="detailRows" x-sort="moveRow($item, $position)" x-sort:config="{ draggable: 'tr', chosenClass: 'bg-[#f5f7fa]' }">
            <template x-for="(row, index) in rows" x-bind:key="row.key">
                <tr x-sort:item="row" class="border-b border-[#eef0f3] align-top last:border-0">
                    <td class="py-3 pl-3">
                        <span x-sort:handle role="button" aria-label="ドラッグして並べ替え" title="ドラッグして並べ替え"
                            class="inline-flex h-9 w-5 cursor-grab items-center justify-center text-lg leading-none text-[#8a90a0] select-none active:cursor-grabbing">⠿</span>
                    </td>
                    <td class="px-3 py-3"><div class="flex h-9 items-center" x-text="index + 1"></div></td>
                    <td class="px-3 py-3">
                        <x-combobox options="products" name="`details[${index}][product_id]`" class="w-[260px]"
                            x-model="row.product_id" x-on:combobox-change="row.product_id = $event.detail.value; onProductChange(row)" />
                        <template x-for="message in errorsFor(row)" x-bind:key="message">
                            <p class="mt-1.5 text-xs text-[#b91c1c]" x-text="message"></p>
                        </template>
                    </td>
                    @if ($mode === 'receipt')
                        <td class="px-3 py-3">
                            <input type="text" maxlength="50" x-bind:name="`details[${index}][lot_no]`" x-model="row.lot_no"
                                x-on:input="lookupLot(row)" x-bind:disabled="! isLotManaged(row)"
                                x-bind:placeholder="isLotManaged(row) ? '' : '—'"
                                class="h-9 w-[150px] rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm disabled:cursor-not-allowed disabled:bg-[#f5f7fa]">
                            <p x-show="isLotManaged(row) && ! row.lookup" class="mt-1.5 text-xs text-[#8a90a0]">空のときは自動で振ります</p>
                            <p x-show="row.lookup" x-cloak class="mt-1.5 text-xs text-[#0d9488]"
                                x-text="row.lookup ? `登録済みのロットに足します（期限 ${row.lookup.expiry_date ?? 'なし'}）` : ''"></p>
                        </td>
                        <td class="px-3 py-3">
                            <input type="date" x-bind:name="`details[${index}][expiry_date]`" x-model="row.expiry_date"
                                x-bind:disabled="! isLotManaged(row)"
                                x-bind:class="row.lookup && ! row.expiry_date ? 'text-[#8a90a0]' : ''"
                                class="h-9 w-[150px] rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm disabled:cursor-not-allowed disabled:bg-[#f5f7fa]">
                            {{-- 登録済みのロットの期限を薄く出す（空欄なら登録済みの値を使う。画面内のみ）。 --}}
                            <p x-show="row.lookup && ! row.expiry_date" x-cloak class="mt-1.5 text-xs text-[#8a90a0]"
                                x-text="row.lookup ? `登録済み：${row.lookup.expiry_date ?? 'なし'}` : ''"></p>
                        </td>
                        <td class="px-3 py-3">
                            <input type="date" x-bind:name="`details[${index}][manufactured_date]`" x-model="row.manufactured_date"
                                x-bind:disabled="! isLotManaged(row)"
                                class="h-9 w-[150px] rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm disabled:cursor-not-allowed disabled:bg-[#f5f7fa]">
                            <p x-show="row.lookup && ! row.manufactured_date" x-cloak class="mt-1.5 text-xs text-[#8a90a0]"
                                x-text="row.lookup ? `登録済み：${row.lookup.manufactured_date ?? 'なし'}` : ''"></p>
                        </td>
                    @endif
                    @if (in_array($mode, ['adjustment', 'transfer'], true))
                        <td class="px-3 py-3">
                            {{-- 選んだ商品の既存のロットから選ぶ（在庫調整では新しいロットを作らない）。この倉庫に在庫のあるロットを先に並べる。 --}}
                            <select x-bind:name="`details[${index}][lot_id]`" x-model="row.lot_id" x-bind:disabled="! isLotManaged(row)"
                                class="h-9 w-[260px] rounded-md border border-[#c0c4cc] bg-white px-2 text-sm disabled:cursor-not-allowed disabled:bg-[#f5f7fa]">
                                <option value="" x-text="isLotManaged(row) ? '選択してください' : '—'"></option>
                                <template x-for="option in lotOptionsFor(row)" x-bind:key="option.value">
                                    <option x-bind:value="option.value" x-text="option.label" x-bind:selected="String(option.value) === String(row.lot_id)"></option>
                                </template>
                            </select>
                        </td>
                    @endif
                    @if ($mode === 'adjustment')
                        <td class="px-3 py-3">
                            {{-- 理由が「減だけ」のときは増を選べない（AdjustmentReason::allowsIncrease()。サーバーでも確かめる）。 --}}
                            <div class="flex h-9 items-center gap-4 whitespace-nowrap">
                                <label class="flex items-center gap-2 text-sm">
                                    <input type="radio" value="decrease" x-bind:name="`details[${index}][direction]`" x-model="row.direction">
                                    減
                                </label>
                                <label class="flex items-center gap-2 text-sm" x-bind:class="increaseAllowed() ? '' : 'cursor-not-allowed opacity-50'">
                                    <input type="radio" value="increase" x-bind:name="`details[${index}][direction]`" x-model="row.direction" x-bind:disabled="! increaseAllowed()">
                                    増
                                </label>
                            </div>
                        </td>
                    @endif
                    <td class="px-3 py-3">
                        <input type="number" step="any" x-bind:name="`details[${index}][quantity]`" x-model="row.quantity"
                            class="h-9 w-[110px] rounded-md border border-[#c0c4cc] bg-white px-2 text-right text-sm">
                    </td>
                    <td class="px-3 py-3 whitespace-nowrap text-[#565d6b]"><div class="flex h-9 items-center" x-text="unitOf(row)"></div></td>
                    @if (in_array($mode, ['adjustment', 'transfer'], true))
                        {{-- 画面内の参考。保存のときはロックしたあとの値で改めて確かめる（design.html S2）。 --}}
                        <td class="px-3 py-3 whitespace-nowrap text-[#565d6b]"><div class="flex h-9 items-center text-xs" x-text="stockText(row)"></div></td>
                    @endif
                    <td class="px-3 py-3">
                        <button type="button" x-on:click="removeRow(index)" x-bind:disabled="rows.length <= 1"
                            class="inline-flex h-9 items-center justify-center whitespace-nowrap rounded-md bg-[#111111] px-3 text-[13px] font-semibold text-white disabled:opacity-40">行を削除</button>
                    </td>
                </tr>
            </template>
        </tbody>
    </table>
</div>
