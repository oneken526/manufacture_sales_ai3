<x-app-layout title="入庫一覧">

    <div class="mb-6">
        <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">在庫管理 ／ 入庫</p>
        <h1 class="text-[22px] font-bold tracking-tight">入庫一覧</h1>
    </div>

    @if (session('status'))
        <x-alert>{{ session('status') }}</x-alert>
    @endif

    @if (session('error'))
        <x-alert tone="error">{{ session('error') }}</x-alert>
    @endif

    {{-- 検索条件（004a design_receipt.html「入庫一覧」）。状態は登録済にチェック（取消済を除く）が初期値。 --}}
    <x-search-panel :action="route('inventory-receipts.index')" :cols="3">
        <x-search-text name="receipt_no" label="入庫番号" placeholder="例：RC202611（前方一致）" />
        <x-search-date-range name="receipt_date" label="入庫日" />
        <x-search-select name="warehouse_id" label="倉庫"
            :options="$warehouses->mapWithKeys(fn ($warehouse) => [$warehouse->id => \App\Support\OptionLabel::of($warehouse)])->all()" />
        <x-search-select name="receipt_type" label="区分" :options="\App\Enums\ReceiptType::options()" />
        <x-search-combobox name="product_id" label="商品" :items="$products" />
        <x-search-checkbox-group name="status[]" label="状態" :options="\App\Enums\InventoryDocumentStatus::options()" :default="$defaultStatuses" />
    </x-search-panel>

    <div class="overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#c0c4cc] px-5 py-3.5">
            @can(\App\Enums\PermissionCode::InventoryUpdate->value)
                <a href="{{ route('inventory-receipts.create') }}" class="inline-flex h-9 items-center justify-center gap-1.5 rounded-md bg-[#ea580c] px-4 text-sm font-semibold text-white">＋ 入庫を登録</a>
            @else
                <span></span>
            @endcan
            <x-list-pager :paginator="$receipts" />
        </div>
        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-sm">
                <thead>
                    <tr class="border-b border-[#c0c4cc] text-left whitespace-nowrap text-[#565d6b]">
                        <th class="px-5 py-3 font-semibold">操作</th>
                        <th class="px-5 py-3 font-semibold">入庫番号</th>
                        <th class="px-5 py-3 font-semibold">入庫日</th>
                        <th class="px-5 py-3 font-semibold">倉庫</th>
                        <th class="px-5 py-3 font-semibold">区分</th>
                        <th class="px-5 py-3 font-semibold">明細</th>
                        <th class="px-5 py-3 font-semibold">状態</th>
                        <th class="px-5 py-3 font-semibold">登録者</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($receipts as $receipt)
                        @php
                            $firstDetail = $receipt->details->first();
                            $others = $receipt->details->count() - 1;
                        @endphp
                        <tr class="border-b border-[#eef0f3] bg-white last:border-0">
                            <td class="px-5 py-3">
                                <a href="{{ route('inventory-receipts.show', $receipt) }}" class="inline-flex h-9 items-center justify-center rounded-md bg-[#565d6b] px-3 text-[13px] font-semibold text-white">詳細</a>
                            </td>
                            <td class="whitespace-nowrap px-5 py-3 font-mono">{{ $receipt->receipt_no }}</td>
                            <td class="whitespace-nowrap px-5 py-3">{{ $receipt->receipt_date?->format('Y/m/d') }}</td>
                            <td class="px-5 py-3">{{ $receipt->warehouse?->name }}</td>
                            <td class="whitespace-nowrap px-5 py-3">{{ $receipt->receipt_type?->label() }}</td>
                            <td class="px-5 py-3">
                                {{ $firstDetail?->product?->name }}
                                @if ($others > 0)
                                    <span class="text-[#8a90a0]">ほか {{ $others }} 件</span>
                                @endif
                            </td>
                            <td class="px-5 py-3"><x-inventory-document-status-badge :status="$receipt->status" /></td>
                            <td class="whitespace-nowrap px-5 py-3">{{ $receipt->createdBy?->name ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-5 py-6 text-center text-sm text-[#8a90a0]">該当する入庫がありません。</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($receipts->hasPages())
            <div class="border-t border-[#c0c4cc] px-5 py-3.5">
                <x-list-pager :paginator="$receipts" />
            </div>
        @endif
    </div>
</x-app-layout>
