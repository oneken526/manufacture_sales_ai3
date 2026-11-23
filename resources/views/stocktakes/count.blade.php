@php
    // 入力エラーで戻ったときは入力した値を出す。帳簿の数はどこにも入れない（design.html D9）。
    if (session()->hasOldInput()) {
        $rows = array_map(function (array $row) {
            $row['counted'] = (string) old("rows.{$row['id']}.counted_quantity", $row['counted']);

            return $row;
        }, $rows);
    }

    $addedRows = [];

    foreach (array_values((array) old('added', [])) as $index => $row) {
        $addedRows[] = [
            'key' => $index,
            'product_id' => (string) ($row['product_id'] ?? ''),
            'lot_id' => (string) ($row['lot_id'] ?? ''),
            'lot_no' => (string) ($row['lot_no'] ?? ''),
            'expiry_date' => (string) ($row['expiry_date'] ?? ''),
            'manufactured_date' => (string) ($row['manufactured_date'] ?? ''),
            'counted_quantity' => (string) ($row['counted_quantity'] ?? ''),
        ];
    }

    $config = [
        'rows' => $rows,
        'added' => $addedRows,
        'removed' => array_map('intval', (array) old('removed', [])),
        'products' => $products,
        'lotOptions' => $lotOptions,
        // 行ごとのエラー（棚卸表の行は行のID、足した行は送った位置で引く）。
        'rowErrors' => collect($errors->getBag('default')->get('rows.*'))
            ->groupBy(fn ($messages, $key) => (int) explode('.', $key)[1], preserveKeys: true)
            ->map(fn ($group) => $group->flatten()->all())->all(),
        'addedErrors' => \App\Support\RowErrors::byRow($errors->getBag('default'), 'added'),
    ];
@endphp

<x-app-layout title="実数の入力">

    <a href="{{ route('stocktakes.show', $stocktake) }}" class="mb-3 inline-block text-sm text-[#565d6b] hover:underline">&larr; 棚卸詳細に戻る</a>

    <div class="mb-4">
        <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">在庫管理 ／ 棚卸</p>
        <h1 class="text-[22px] font-bold tracking-tight">実数の入力（{{ $stocktake->stocktake_no }}・{{ $stocktake->warehouse?->name }}）</h1>
    </div>

    @if (session('status'))
        <x-alert>{{ session('status') }}</x-alert>
    @endif

    @if (session('error'))
        <x-alert tone="error">{{ session('error') }}</x-alert>
    @endif

    @if ($errors->any())
        <x-alert tone="error">入力内容を確認してください。</x-alert>
    @endif

    <form method="POST" action="{{ route('stocktakes.count.update', $stocktake) }}" x-data="stocktakeCount(@js($config))">
        @csrf
        @method('PUT')

        {{-- 表示の絞り込み（数える人が自分の担当の棚だけを出す用途）。表示だけで、保存は表示している行だけを送る。 --}}
        <div class="mb-4 flex flex-wrap items-end gap-4 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-4">
            <div class="w-[320px]">
                <label for="filter-product" class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">商品で絞り込む</label>
                <x-combobox input-id="filter-product" options="products" name="''" disabled="true" placeholder="すべて"
                    x-model="filterProduct" x-on:combobox-change="filterProduct = $event.detail.value" />
            </div>
            <label class="flex h-9 items-center gap-2 text-sm">
                <input type="checkbox" x-model="onlyUncounted">
                未入力の行だけ
            </label>
            <p class="h-9 text-sm leading-9 text-[#8a90a0]" x-text="`表示 ${visibleCount()} / 全 ${rows.length} 行`"></p>
        </div>

        <div class="mb-4 overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
            <div class="border-b border-[#c0c4cc] px-[26px] py-4">
                <p class="text-[15px] font-bold">棚卸表</p>
                <p class="mt-1 text-xs text-[#8a90a0]">数えた数を入れて保存してください（何回に分けて保存してもかまいません）。空のままの行は未入力として残ります。無かった物は 0 を入れてください。</p>
            </div>
            @error('rows')<p class="px-[26px] pt-4 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-sm">
                    <thead>
                        <tr class="border-b border-[#c0c4cc] text-left whitespace-nowrap text-[#565d6b]">
                            <th class="px-3 py-3 font-semibold">行</th>
                            <th class="px-3 py-3 font-semibold">商品</th>
                            <th class="px-3 py-3 font-semibold">ロット</th>
                            <th class="px-3 py-3 font-semibold">数えた数</th>
                            <th class="px-3 py-3 font-semibold">入力した人</th>
                            <th class="px-3 py-3 font-semibold">操作</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-for="row in rows" x-bind:key="row.id">
                            <tr x-show="isVisible(row)" class="border-b border-[#eef0f3] align-top last:border-0">
                                <td class="px-3 py-3"><div class="flex h-9 items-center" x-text="row.lineNo"></div></td>
                                <td class="px-3 py-3">
                                    <div class="flex h-9 items-center gap-2">
                                        <span x-text="row.product"></span>
                                        <span x-show="row.isAdded" class="inline-flex h-7 items-center rounded-full bg-[#eef1f5] px-2.5 text-xs font-semibold text-[#565d6b]">追加した行</span>
                                    </div>
                                </td>
                                <td class="px-3 py-3"><div class="flex h-9 items-center whitespace-nowrap" x-text="row.lot ?? '—'"></div></td>
                                <td class="px-3 py-3">
                                    <div class="flex items-center gap-2 whitespace-nowrap">
                                        {{-- 表示していない行・削除する行は送らない（disabled）。step="any" で min・max は付けない。 --}}
                                        <input type="number" step="any" x-bind:name="`rows[${row.id}][counted_quantity]`" x-model="row.counted"
                                            x-bind:disabled="! isVisible(row)"
                                            class="h-9 w-[110px] rounded-md border border-[#c0c4cc] bg-white px-2 text-right text-sm">
                                        <span class="text-sm text-[#565d6b]" x-text="row.unit"></span>
                                    </div>
                                    <template x-for="message in (rowErrors[row.id] || [])" x-bind:key="message">
                                        <p class="mt-1.5 text-xs text-[#b91c1c]" x-text="message"></p>
                                    </template>
                                </td>
                                <td class="px-3 py-3"><div class="flex h-9 items-center whitespace-nowrap text-[#565d6b]" x-text="row.countedBy ?? '—'"></div></td>
                                <td class="px-3 py-3">
                                    {{-- 足した行だけ消せる（もとからある行は消せない。数えて無かった物は0を入れる）。 --}}
                                    <button type="button" x-show="row.isAdded" x-on:click="removeSaved(row)"
                                        class="inline-flex h-9 items-center justify-center whitespace-nowrap rounded-md bg-[#111111] px-3 text-[13px] font-semibold text-white">行を削除</button>
                                </td>
                            </tr>
                        </template>
                        <tr x-show="visibleCount() === 0">
                            <td colspan="6" class="px-3 py-6 text-center text-sm text-[#8a90a0]">表示する行がありません。</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <template x-for="id in removed" x-bind:key="id">
                <input type="hidden" name="removed[]" x-bind:value="id">
            </template>
        </div>

        <div class="mb-4 overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
            <div class="flex items-center justify-between border-b border-[#c0c4cc] px-[26px] py-4">
                <div>
                    <p class="text-[15px] font-bold">行を足す</p>
                    <p class="mt-1 text-xs text-[#8a90a0]">棚卸表に無く、数えて見つかった物を足します。ロット管理する商品は、既存のロットを選ぶか、新しいロット番号と期限を入れます（番号が空なら自動で振ります）。</p>
                </div>
                <button type="button" x-on:click="addRow()" class="inline-flex h-9 shrink-0 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">行を追加</button>
            </div>
            <div class="overflow-x-auto" x-show="added.length > 0">
                <table class="w-full border-collapse text-sm">
                    <thead>
                        <tr class="border-b border-[#c0c4cc] text-left whitespace-nowrap text-[#565d6b]">
                            <th class="px-3 py-3 font-semibold">商品 <span class="text-[#b91c1c]">*</span></th>
                            <th class="px-3 py-3 font-semibold">ロット</th>
                            <th class="px-3 py-3 font-semibold">新しいロット番号</th>
                            <th class="px-3 py-3 font-semibold">賞味期限</th>
                            <th class="px-3 py-3 font-semibold">製造日</th>
                            <th class="px-3 py-3 font-semibold">数えた数 <span class="text-[#b91c1c]">*</span></th>
                            <th class="px-3 py-3 font-semibold">操作</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-for="(item, index) in added" x-bind:key="item.key">
                            <tr class="border-b border-[#eef0f3] align-top last:border-0">
                                <td class="px-3 py-3">
                                    <x-combobox options="products" name="`added[${index}][product_id]`" class="w-[240px]"
                                        x-model="item.product_id" x-on:combobox-change="item.product_id = $event.detail.value; item.lot_id = ''" />
                                    <template x-for="message in (addedErrors[item.key] || [])" x-bind:key="message">
                                        <p class="mt-1.5 text-xs text-[#b91c1c]" x-text="message"></p>
                                    </template>
                                </td>
                                <td class="px-3 py-3">
                                    <select x-bind:name="`added[${index}][lot_id]`" x-model="item.lot_id" x-bind:disabled="! isLotManaged(item)"
                                        class="h-9 w-[200px] rounded-md border border-[#c0c4cc] bg-white px-2 text-sm disabled:cursor-not-allowed disabled:bg-[#f5f7fa]">
                                        <option value="" x-text="isLotManaged(item) ? '新しいロット' : '—'"></option>
                                        <template x-for="option in (lotOptions[item.product_id] ?? [])" x-bind:key="option.value">
                                            <option x-bind:value="option.value" x-text="`${option.lotNo}（期限 ${option.expiry ?? 'なし'}）`" x-bind:selected="String(option.value) === String(item.lot_id)"></option>
                                        </template>
                                    </select>
                                </td>
                                <td class="px-3 py-3">
                                    <input type="text" maxlength="50" x-bind:name="`added[${index}][lot_no]`" x-model="item.lot_no" x-bind:disabled="! isNewLot(item)"
                                        class="h-9 w-[140px] rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm disabled:cursor-not-allowed disabled:bg-[#f5f7fa]">
                                </td>
                                <td class="px-3 py-3">
                                    <input type="date" x-bind:name="`added[${index}][expiry_date]`" x-model="item.expiry_date" x-bind:disabled="! isNewLot(item)"
                                        class="h-9 w-[150px] rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm disabled:cursor-not-allowed disabled:bg-[#f5f7fa]">
                                </td>
                                <td class="px-3 py-3">
                                    <input type="date" x-bind:name="`added[${index}][manufactured_date]`" x-model="item.manufactured_date" x-bind:disabled="! isNewLot(item)"
                                        class="h-9 w-[150px] rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm disabled:cursor-not-allowed disabled:bg-[#f5f7fa]">
                                </td>
                                <td class="px-3 py-3">
                                    <input type="number" step="any" x-bind:name="`added[${index}][counted_quantity]`" x-model="item.counted_quantity"
                                        class="h-9 w-[110px] rounded-md border border-[#c0c4cc] bg-white px-2 text-right text-sm">
                                </td>
                                <td class="px-3 py-3">
                                    <button type="button" x-on:click="added.splice(index, 1)"
                                        class="inline-flex h-9 items-center justify-center whitespace-nowrap rounded-md bg-[#111111] px-3 text-[13px] font-semibold text-white">行を削除</button>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="flex gap-2">
            <button type="submit" class="inline-flex h-9 items-center justify-center rounded-md bg-[#b91c1c] px-4 text-sm font-semibold text-white">保存する</button>
            <a href="{{ route('stocktakes.show', $stocktake) }}" class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">戻る</a>
        </div>
    </form>

    <script>
        function stocktakeCount(config) {
            return {
                rows: config.rows,
                added: config.added,
                removed: config.removed,
                products: config.products,
                lotOptions: config.lotOptions,
                rowErrors: config.rowErrors,
                addedErrors: config.addedErrors,
                filterProduct: '',
                onlyUncounted: false,
                nextKey: config.added.length,

                isVisible(row) {
                    if (this.removed.includes(row.id)) {
                        return false;
                    }

                    if (this.filterProduct && String(row.productId) !== String(this.filterProduct)) {
                        return false;
                    }

                    // 未入力かは開いた時点の保存済みの値で決める（入力中の値で決めると、打った行が隠れて送られなくなる）。
                    return ! this.onlyUncounted || ! row.isCounted;
                },

                visibleCount() {
                    return this.rows.filter((row) => this.isVisible(row)).length;
                },

                /** 保存済みの足した行を消す（保存のときに removed[] として送る）。 */
                removeSaved(row) {
                    if (! this.removed.includes(row.id)) {
                        this.removed.push(row.id);
                    }
                },

                addRow() {
                    this.added.push({ key: this.nextKey++, product_id: '', lot_id: '', lot_no: '', expiry_date: '', manufactured_date: '', counted_quantity: '' });
                },

                isLotManaged(item) {
                    return this.products.find((product) => String(product.value) === String(item.product_id))?.lotManaged ?? false;
                },

                isNewLot(item) {
                    return this.isLotManaged(item) && ! item.lot_id;
                },
            };
        }
    </script>
</x-app-layout>
