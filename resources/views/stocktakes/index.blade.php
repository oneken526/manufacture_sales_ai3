<x-app-layout title="棚卸一覧">

    <div class="mb-6">
        <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">在庫管理 ／ 棚卸</p>
        <h1 class="text-[22px] font-bold tracking-tight">棚卸一覧</h1>
    </div>

    @if (session('status'))
        <x-alert>{{ session('status') }}</x-alert>
    @endif

    @if (session('error'))
        <x-alert tone="error">{{ session('error') }}</x-alert>
    @endif

    {{-- 検索条件（004a design_stocktake.html「棚卸一覧」）。状態は実施中・確定済にチェックが初期値。 --}}
    <x-search-panel :action="route('stocktakes.index')" :cols="3">
        <x-search-text name="stocktake_no" label="棚卸番号" placeholder="例：ST202611（前方一致）" />
        <x-search-date-range name="stocktake_date" label="棚卸日" />
        <x-search-select name="warehouse_id" label="倉庫"
            :options="$warehouses->mapWithKeys(fn ($warehouse) => [$warehouse->id => \App\Support\OptionLabel::of($warehouse)])->all()" />
        <x-search-checkbox-group name="status[]" label="状態" :options="\App\Enums\StocktakeStatus::options()" :default="$defaultStatuses" class="col-span-3" />
    </x-search-panel>

    <div class="overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#c0c4cc] px-5 py-3.5">
            @can(\App\Enums\PermissionCode::InventoryUpdate->value)
                <a href="{{ route('stocktakes.create') }}" class="inline-flex h-9 items-center justify-center gap-1.5 rounded-md bg-[#ea580c] px-4 text-sm font-semibold text-white">＋ 棚卸を開始</a>
            @else
                <span></span>
            @endcan
            <x-list-pager :paginator="$stocktakes" />
        </div>
        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-sm">
                <thead>
                    <tr class="border-b border-[#c0c4cc] text-left whitespace-nowrap text-[#565d6b]">
                        <th class="px-5 py-3 font-semibold">操作</th>
                        <th class="px-5 py-3 font-semibold">棚卸番号</th>
                        <th class="px-5 py-3 font-semibold">棚卸日</th>
                        <th class="px-5 py-3 font-semibold">倉庫</th>
                        <th class="px-5 py-3 text-right font-semibold">進み具合</th>
                        <th class="px-5 py-3 text-right font-semibold">差のあった行</th>
                        <th class="px-5 py-3 font-semibold">状態</th>
                        <th class="px-5 py-3 font-semibold">開始した人</th>
                        <th class="px-5 py-3 font-semibold">確定した人</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($stocktakes as $stocktake)
                        <tr class="border-b border-[#eef0f3] bg-white last:border-0">
                            <td class="px-5 py-3">
                                <div class="flex gap-2">
                                    <a href="{{ route('stocktakes.show', $stocktake) }}" class="inline-flex h-9 items-center justify-center rounded-md bg-[#565d6b] px-3 text-[13px] font-semibold text-white">詳細</a>
                                    @can(\App\Enums\PermissionCode::InventoryUpdate->value)
                                        @if ($stocktake->isInProgress())
                                            <a href="{{ route('stocktakes.count', $stocktake) }}" class="inline-flex h-9 items-center justify-center whitespace-nowrap rounded-md bg-[#16a34a] px-3 text-[13px] font-semibold text-white">実数の入力</a>
                                        @endif
                                    @endcan
                                </div>
                            </td>
                            <td class="whitespace-nowrap px-5 py-3 font-mono">{{ $stocktake->stocktake_no }}</td>
                            <td class="whitespace-nowrap px-5 py-3">{{ $stocktake->stocktake_date?->format('Y/m/d') }}</td>
                            <td class="px-5 py-3">
                                <div class="flex flex-wrap items-center gap-2">
                                    {{ $stocktake->warehouse?->name }} <x-warehouse-type-badge :warehouse="$stocktake->warehouse" />
                                </div>
                            </td>
                            <td class="whitespace-nowrap px-5 py-3 text-right">{{ $stocktake->counted_count }} / {{ $stocktake->details_count }}</td>
                            <td class="whitespace-nowrap px-5 py-3 text-right">
                                {{ $stocktake->status === \App\Enums\StocktakeStatus::Confirmed ? $stocktake->difference_count : '—' }}
                            </td>
                            <td class="px-5 py-3"><x-stocktake-status-badge :status="$stocktake->status" /></td>
                            <td class="whitespace-nowrap px-5 py-3">{{ $stocktake->startedBy?->name ?? '—' }}</td>
                            <td class="whitespace-nowrap px-5 py-3">{{ $stocktake->confirmedBy?->name ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="px-5 py-6 text-center text-sm text-[#8a90a0]">該当する棚卸がありません。</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($stocktakes->hasPages())
            <div class="border-t border-[#c0c4cc] px-5 py-3.5">
                <x-list-pager :paginator="$stocktakes" />
            </div>
        @endif
    </div>
</x-app-layout>
