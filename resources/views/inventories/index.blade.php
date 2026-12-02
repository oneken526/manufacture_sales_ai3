<x-app-layout title="在庫一覧">

    <div class="mb-6">
        <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">在庫管理 ／ 在庫一覧</p>
        <h1 class="text-[22px] font-bold tracking-tight">在庫一覧</h1>
    </div>

    @if (session('status'))
        <x-alert>{{ session('status') }}</x-alert>
    @endif

    @if (session('error'))
        <x-alert tone="error">{{ session('error') }}</x-alert>
    @endif

    {{-- 検索条件（004a design_inventory.html「在庫一覧」）。「在庫0を表示しない」は初期値 ON で、
         外して検索したことを区別するため空の hidden を送る（x-search-checkbox-group）。 --}}
    <x-search-panel :action="route('inventories.index')" :cols="4">
        <x-search-combobox name="product_id" label="商品" :items="$products" />
        <x-search-select name="warehouse_id" label="倉庫"
            :options="$warehouses->mapWithKeys(fn ($warehouse) => [$warehouse->id => \App\Support\OptionLabel::of($warehouse)])->all()" />
        <x-search-select name="warehouse_type" label="倉庫の区分" :options="\App\Enums\WarehouseType::options()" />
        <x-search-text name="lot_no" label="ロット番号" placeholder="前方一致" />
        <x-search-select name="stock" label="有効在庫" :options="['in_stock' => 'あり', 'out_of_stock' => 'なし', 'negative' => 'マイナス']" />
        <x-search-checkbox-group name="expiry[]" label="期限" :options="\App\Enums\LotExpiryStatus::filterOptions()" />
        <x-search-checkbox-group name="hide_zero" label="表示" :options="['1' => '在庫0を表示しない']" :default="['1']" class="col-span-2" />
    </x-search-panel>

    <div class="overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#c0c4cc] px-5 py-3.5">
            {{-- 在庫の行は入庫・在庫調整・移動・棚卸で自動で作られるため、追加のボタンは無い（004a D12）。 --}}
            <span></span>
            <x-list-pager :paginator="$inventories" />
        </div>
        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-sm">
                <thead>
                    <tr class="border-b border-[#c0c4cc] text-left text-[#565d6b]">
                        <th class="whitespace-nowrap px-5 py-3 font-semibold">操作</th>
                        <th class="px-5 py-3 font-semibold">商品</th>
                        <th class="whitespace-nowrap px-5 py-3 font-semibold">ロット</th>
                        <th class="whitespace-nowrap px-5 py-3 font-semibold">倉庫</th>
                        <th class="whitespace-nowrap px-5 py-3 text-right font-semibold">実在庫数</th>
                        <th class="whitespace-nowrap px-5 py-3 text-right font-semibold">引当残数</th>
                        <th class="whitespace-nowrap px-5 py-3 text-right font-semibold">有効在庫数</th>
                        <th class="whitespace-nowrap px-5 py-3 text-right font-semibold">移動中（入荷待ち）</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($inventories as $inventory)
                        @php
                            $available = $inventory->available_quantity;
                            $inTransitQuantity = $inTransit[$inventory->id] ?? '0.00';
                        @endphp
                        <tr class="border-b border-[#eef0f3] bg-white last:border-0">
                            <td class="px-5 py-3">
                                <a href="{{ route('inventories.show', $inventory) }}" class="inline-flex h-9 items-center justify-center rounded-md bg-[#565d6b] px-3 text-[13px] font-semibold text-white">詳細</a>
                            </td>
                            <td class="px-5 py-3">
                                <span class="font-mono text-[13px] text-[#8a90a0]">{{ $inventory->product?->code }}</span>
                                {{ $inventory->product?->name }}
                            </td>
                            <td class="px-5 py-3">
                                @if ($inventory->lot)
                                    <div class="flex flex-wrap items-center gap-2">
                                        <a href="{{ route('lots.show', $inventory->lot) }}" class="font-mono text-[13px] text-[#2563eb] hover:underline">{{ $inventory->lot->lot_no }}</a>
                                        <x-lot-expiry-badge :lot="$inventory->lot" />
                                    </div>
                                    @if ($inventory->lot->expiry_date)
                                        <p class="mt-0.5 text-xs text-[#8a90a0]">期限 {{ $inventory->lot->expiry_date->format('Y-m-d') }}</p>
                                    @endif
                                @else
                                    <span class="text-[#8a90a0]">—</span>
                                @endif
                            </td>
                            <td class="px-5 py-3">
                                <div class="flex flex-wrap items-center gap-2">
                                    {{ $inventory->warehouse?->name }}
                                    <x-warehouse-type-badge :warehouse="$inventory->warehouse" />
                                </div>
                            </td>
                            <td class="whitespace-nowrap px-5 py-3 text-right">{{ \App\Support\Decimal::formatStock($inventory->actual_quantity) }}</td>
                            <td class="whitespace-nowrap px-5 py-3 text-right">{{ \App\Support\Decimal::formatStock($inventory->allocated_quantity) }}</td>
                            <td @class(['whitespace-nowrap px-5 py-3 text-right font-semibold', 'text-[#b91c1c]' => bccomp($available, '0', 2) < 0])>{{ \App\Support\Decimal::formatStock($available) }}</td>
                            <td class="whitespace-nowrap px-5 py-3 text-right">
                                @if (bccomp($inTransitQuantity, '0', 2) === 0)
                                    <span class="text-[#8a90a0]">—</span>
                                @else
                                    {{ \App\Support\Decimal::formatStock($inTransitQuantity) }}
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-5 py-6 text-center text-sm text-[#8a90a0]">該当する在庫がありません。</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($inventories->hasPages())
            <div class="border-t border-[#c0c4cc] px-5 py-3.5">
                <x-list-pager :paginator="$inventories" />
            </div>
        @endif
    </div>

    <p class="mt-3 text-xs text-[#8a90a0]">
        有効在庫数（販売可能数）＝ 実在庫数 − 引当残数。移動中（入荷待ち）は、この倉庫へ向かっている移動の数で、有効在庫には含めません。
        数は入庫・在庫調整・倉庫間移動・棚卸・在庫引当・出荷確定・返品で変わります（この画面からは変更できません）。
    </p>
</x-app-layout>
