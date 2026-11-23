<x-app-layout title="ロット一覧">

    <div class="mb-6">
        <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">在庫管理 ／ ロット</p>
        <h1 class="text-[22px] font-bold tracking-tight">ロット一覧</h1>
    </div>

    @if (session('status'))
        <x-alert>{{ session('status') }}</x-alert>
    @endif

    @if (session('error'))
        <x-alert tone="error">{{ session('error') }}</x-alert>
    @endif

    {{-- 検索条件（004a design_inventory.html「ロット一覧」）。「在庫のあるロットだけ」は初期値 ON。 --}}
    <x-search-panel :action="route('lots.index')" :cols="3">
        <x-search-combobox name="product_id" label="商品" :items="$products" />
        <x-search-text name="lot_no" label="ロット番号" placeholder="前方一致" />
        <x-search-date-range name="expiry_date" label="賞味期限" />
        <x-search-checkbox-group name="expiry[]" label="期限" :options="\App\Enums\LotExpiryStatus::filterOptions()" />
        <x-search-checkbox-group name="in_stock" label="表示" :options="['1' => '在庫のあるロットだけ']" :default="['1']" class="col-span-2" />
    </x-search-panel>

    <div class="overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#c0c4cc] px-5 py-3.5">
            {{-- ロットは入庫で作られるため、新規作成のボタンは無い（design.html S5）。 --}}
            <span></span>
            <x-list-pager :paginator="$lots" />
        </div>
        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-sm">
                <thead>
                    <tr class="border-b border-[#c0c4cc] text-left text-[#565d6b]">
                        <th class="whitespace-nowrap px-5 py-3 font-semibold">操作</th>
                        <th class="px-5 py-3 font-semibold">商品</th>
                        <th class="whitespace-nowrap px-5 py-3 font-semibold">ロット番号</th>
                        <th class="whitespace-nowrap px-5 py-3 font-semibold">賞味期限</th>
                        <th class="whitespace-nowrap px-5 py-3 font-semibold">製造日</th>
                        <th class="whitespace-nowrap px-5 py-3 font-semibold">最初の入庫日</th>
                        <th class="whitespace-nowrap px-5 py-3 text-right font-semibold">実在庫数（合計）</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($lots as $lot)
                        <tr class="border-b border-[#eef0f3] bg-white last:border-0">
                            <td class="px-5 py-3">
                                <a href="{{ route('lots.show', $lot) }}" class="inline-flex h-9 items-center justify-center rounded-md bg-[#565d6b] px-3 text-[13px] font-semibold text-white">詳細</a>
                            </td>
                            <td class="px-5 py-3">
                                <span class="font-mono text-[13px] text-[#8a90a0]">{{ $lot->product?->code }}</span>
                                {{ $lot->product?->name }}
                            </td>
                            <td class="whitespace-nowrap px-5 py-3 font-mono">{{ $lot->lot_no }}</td>
                            <td class="whitespace-nowrap px-5 py-3">
                                @if ($lot->expiry_date)
                                    <div class="flex items-center gap-2">
                                        {{ $lot->expiry_date->format('Y-m-d') }}
                                        <x-lot-expiry-badge :lot="$lot" />
                                    </div>
                                @else
                                    <span class="text-[#8a90a0]">—</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-5 py-3">{{ $lot->manufactured_date?->format('Y-m-d') ?? '—' }}</td>
                            <td class="whitespace-nowrap px-5 py-3">{{ $lot->first_received_date?->format('Y-m-d') }}</td>
                            <td class="whitespace-nowrap px-5 py-3 text-right">{{ \App\Support\Decimal::formatStock(\App\Support\Decimal::fromAggregate($lot->actual_quantity_sum)) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-5 py-6 text-center text-sm text-[#8a90a0]">該当するロットがありません。</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($lots->hasPages())
            <div class="border-t border-[#c0c4cc] px-5 py-3.5">
                <x-list-pager :paginator="$lots" />
            </div>
        @endif
    </div>
</x-app-layout>
