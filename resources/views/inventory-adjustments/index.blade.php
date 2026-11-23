<x-app-layout title="在庫調整一覧">

    <div class="mb-6">
        <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">在庫管理 ／ 在庫調整</p>
        <h1 class="text-[22px] font-bold tracking-tight">在庫調整一覧</h1>
    </div>

    @if (session('status'))
        <x-alert>{{ session('status') }}</x-alert>
    @endif

    @if (session('error'))
        <x-alert tone="error">{{ session('error') }}</x-alert>
    @endif

    {{-- 検索条件（004a design_adjustment.html「在庫調整一覧」）。状態は登録済にチェックが初期値。 --}}
    <x-search-panel :action="route('inventory-adjustments.index')" :cols="3">
        <x-search-text name="adjustment_no" label="調整番号" placeholder="例：AD202611（前方一致）" />
        <x-search-date-range name="adjustment_date" label="調整日" />
        <x-search-select name="warehouse_id" label="倉庫"
            :options="$warehouses->mapWithKeys(fn ($warehouse) => [$warehouse->id => \App\Support\OptionLabel::of($warehouse)])->all()" />
        <x-search-combobox name="product_id" label="商品" :items="$products" />
        <x-search-checkbox-group name="from_transfer" label="抽出" :options="['1' => '移動差異だけ']" />
        <x-search-checkbox-group name="status[]" label="状態" :options="\App\Enums\InventoryDocumentStatus::options()" :default="$defaultStatuses" />
        <x-search-checkbox-group name="reason[]" label="理由" :options="\App\Enums\AdjustmentReason::options()" class="col-span-3" />
    </x-search-panel>

    <div class="overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#c0c4cc] px-5 py-3.5">
            @can(\App\Enums\PermissionCode::InventoryUpdate->value)
                <a href="{{ route('inventory-adjustments.create') }}" class="inline-flex h-9 items-center justify-center gap-1.5 rounded-md bg-[#ea580c] px-4 text-sm font-semibold text-white">＋ 在庫調整を登録</a>
            @else
                <span></span>
            @endcan
            <x-list-pager :paginator="$adjustments" />
        </div>
        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-sm">
                <thead>
                    <tr class="border-b border-[#c0c4cc] text-left whitespace-nowrap text-[#565d6b]">
                        <th class="px-5 py-3 font-semibold">操作</th>
                        <th class="px-5 py-3 font-semibold">調整番号</th>
                        <th class="px-5 py-3 font-semibold">調整日</th>
                        <th class="px-5 py-3 font-semibold">倉庫</th>
                        <th class="px-5 py-3 font-semibold">理由</th>
                        <th class="px-5 py-3 font-semibold">明細</th>
                        <th class="px-5 py-3 font-semibold">状態</th>
                        <th class="px-5 py-3 font-semibold">登録者</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($adjustments as $adjustment)
                        @php
                            $firstDetail = $adjustment->details->first();
                            $others = $adjustment->details->count() - 1;
                        @endphp
                        <tr class="border-b border-[#eef0f3] bg-white last:border-0">
                            <td class="px-5 py-3">
                                <a href="{{ route('inventory-adjustments.show', $adjustment) }}" class="inline-flex h-9 items-center justify-center rounded-md bg-[#565d6b] px-3 text-[13px] font-semibold text-white">詳細</a>
                            </td>
                            <td class="whitespace-nowrap px-5 py-3 font-mono">{{ $adjustment->adjustment_no }}</td>
                            <td class="whitespace-nowrap px-5 py-3">{{ $adjustment->adjustment_date?->format('Y/m/d') }}</td>
                            <td class="px-5 py-3">
                                <div class="flex flex-wrap items-center gap-2">
                                    {{ $adjustment->warehouse?->name }}
                                    <x-warehouse-type-badge :warehouse="$adjustment->warehouse" />
                                </div>
                            </td>
                            <td class="px-5 py-3">
                                {{ $adjustment->reason?->label() }}
                                @if ($adjustment->transfer)
                                    <span class="text-xs text-[#8a90a0]">（移動 {{ $adjustment->transfer->transfer_no }} の差異）</span>
                                @endif
                            </td>
                            <td class="px-5 py-3">
                                @if ($firstDetail)
                                    {{ $firstDetail->product?->name }}
                                    <span @class(['whitespace-nowrap', 'text-[#16a34a]' => bccomp((string) $firstDetail->quantity, '0', 2) > 0, 'text-[#b91c1c]' => bccomp((string) $firstDetail->quantity, '0', 2) < 0])>
                                        {{ bccomp((string) $firstDetail->quantity, '0', 2) > 0 ? '+' : '' }}{{ \App\Support\Decimal::formatQuantity((string) $firstDetail->quantity) }}
                                    </span>
                                @endif
                                @if ($others > 0)
                                    <span class="text-[#8a90a0]">ほか {{ $others }} 件</span>
                                @endif
                            </td>
                            <td class="px-5 py-3"><x-inventory-document-status-badge :status="$adjustment->status" /></td>
                            <td class="whitespace-nowrap px-5 py-3">{{ $adjustment->createdBy?->name ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-5 py-6 text-center text-sm text-[#8a90a0]">該当する在庫調整がありません。</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($adjustments->hasPages())
            <div class="border-t border-[#c0c4cc] px-5 py-3.5">
                <x-list-pager :paginator="$adjustments" />
            </div>
        @endif
    </div>
</x-app-layout>
