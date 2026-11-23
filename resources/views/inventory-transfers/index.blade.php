<x-app-layout title="移動一覧">

    <div class="mb-6">
        <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">在庫管理 ／ 倉庫間移動</p>
        <h1 class="text-[22px] font-bold tracking-tight">移動一覧</h1>
    </div>

    @if (session('status'))
        <x-alert>{{ session('status') }}</x-alert>
    @endif

    @if (session('error'))
        <x-alert tone="error">{{ session('error') }}</x-alert>
    @endif

    @php
        $warehouseOptions = $warehouses->mapWithKeys(fn ($warehouse) => [$warehouse->id => \App\Support\OptionLabel::of($warehouse)])->all();
    @endphp

    {{-- 検索条件（004a design_transfer.html「移動一覧」）。状態は移動中・着荷済にチェックが初期値。 --}}
    <x-search-panel :action="route('inventory-transfers.index')" :cols="3">
        <x-search-text name="transfer_no" label="移動番号" placeholder="例：TR202611（前方一致）" />
        <x-search-date-range name="transfer_date" label="出庫日" />
        <x-search-combobox name="product_id" label="商品" :items="$products" />
        <x-search-select name="from_warehouse_id" label="移動元" :options="$warehouseOptions" />
        <x-search-select name="to_warehouse_id" label="移動先" :options="$warehouseOptions" />
        <x-search-checkbox-group name="has_shortage" label="抽出" :options="['1' => '差異ありだけ']" />
        <x-search-checkbox-group name="status[]" label="状態" :options="\App\Enums\InventoryTransferStatus::options()" :default="$defaultStatuses" class="col-span-3" />
    </x-search-panel>

    <div class="overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#c0c4cc] px-5 py-3.5">
            @can(\App\Enums\PermissionCode::InventoryUpdate->value)
                <a href="{{ route('inventory-transfers.create') }}" class="inline-flex h-9 items-center justify-center gap-1.5 rounded-md bg-[#ea580c] px-4 text-sm font-semibold text-white">＋ 移動を登録</a>
            @else
                <span></span>
            @endcan
            <x-list-pager :paginator="$transfers" />
        </div>
        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-sm">
                <thead>
                    <tr class="border-b border-[#c0c4cc] text-left whitespace-nowrap text-[#565d6b]">
                        <th class="px-5 py-3 font-semibold">操作</th>
                        <th class="px-5 py-3 font-semibold">移動番号</th>
                        <th class="px-5 py-3 font-semibold">出庫日</th>
                        <th class="px-5 py-3 font-semibold">着荷日</th>
                        <th class="px-5 py-3 font-semibold">移動元 → 移動先</th>
                        <th class="px-5 py-3 font-semibold">明細</th>
                        <th class="px-5 py-3 font-semibold">状態</th>
                        <th class="px-5 py-3 font-semibold">登録者</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($transfers as $transfer)
                        @php
                            $firstDetail = $transfer->details->first();
                            $others = $transfer->details->count() - 1;
                        @endphp
                        <tr class="border-b border-[#eef0f3] bg-white last:border-0">
                            <td class="px-5 py-3">
                                <div class="flex gap-2">
                                    <a href="{{ route('inventory-transfers.show', $transfer) }}" class="inline-flex h-9 items-center justify-center rounded-md bg-[#565d6b] px-3 text-[13px] font-semibold text-white">詳細</a>
                                    @can(\App\Enums\PermissionCode::InventoryUpdate->value)
                                        @if ($transfer->isInTransit())
                                            <a href="{{ route('inventory-transfers.arrival', $transfer) }}" class="inline-flex h-9 items-center justify-center whitespace-nowrap rounded-md bg-[#2563eb] px-3 text-[13px] font-semibold text-white">着荷確定</a>
                                        @endif
                                    @endcan
                                </div>
                            </td>
                            <td class="whitespace-nowrap px-5 py-3 font-mono">{{ $transfer->transfer_no }}</td>
                            <td class="whitespace-nowrap px-5 py-3">{{ $transfer->transfer_date?->format('Y/m/d') }}</td>
                            <td class="whitespace-nowrap px-5 py-3">{{ $transfer->arrival_date?->format('Y/m/d') ?? '—' }}</td>
                            <td class="px-5 py-3">
                                <div class="flex flex-wrap items-center gap-2">
                                    {{ $transfer->fromWarehouse?->name }} <x-warehouse-type-badge :warehouse="$transfer->fromWarehouse" />
                                    <span class="text-[#8a90a0]">→</span>
                                    {{ $transfer->toWarehouse?->name }} <x-warehouse-type-badge :warehouse="$transfer->toWarehouse" />
                                </div>
                            </td>
                            <td class="px-5 py-3">
                                @if ($firstDetail)
                                    {{ $firstDetail->product?->name }} <span class="whitespace-nowrap">{{ \App\Support\Decimal::formatQuantity((string) $firstDetail->quantity) }}</span>
                                @endif
                                @if ($others > 0)
                                    <span class="text-[#8a90a0]">ほか {{ $others }} 件</span>
                                @endif
                            </td>
                            <td class="px-5 py-3"><x-inventory-transfer-status-badge :status="$transfer->status" :has-shortage="(bool) $transfer->has_shortage" /></td>
                            <td class="whitespace-nowrap px-5 py-3">{{ $transfer->createdBy?->name ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-5 py-6 text-center text-sm text-[#8a90a0]">該当する移動がありません。</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($transfers->hasPages())
            <div class="border-t border-[#c0c4cc] px-5 py-3.5">
                <x-list-pager :paginator="$transfers" />
            </div>
        @endif
    </div>
</x-app-layout>
