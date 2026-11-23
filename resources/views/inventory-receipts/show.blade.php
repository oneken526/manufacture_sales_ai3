<x-app-layout title="入庫詳細">

    <a href="{{ route('inventory-receipts.index') }}" class="mb-3 inline-block text-sm text-[#565d6b] hover:underline">&larr; 入庫一覧に戻る</a>

    <div class="mb-4 flex items-center justify-between">
        <div>
            <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">在庫管理 ／ 入庫</p>
            <h1 class="text-[22px] font-bold tracking-tight">入庫詳細</h1>
        </div>
        <x-inventory-document-status-badge :status="$receipt->status" />
    </div>

    @if (session('status'))
        <x-alert>{{ session('status') }}</x-alert>
    @endif

    @if (session('error'))
        <x-alert tone="error">{{ session('error') }}</x-alert>
    @endif

    <div class="mb-4 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
        <p class="mb-4 text-[15px] font-bold">入庫</p>

        <div class="mb-4 grid grid-cols-4 gap-4">
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">入庫番号</p>
                <p class="font-mono text-sm">{{ $receipt->receipt_no }}</p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">入庫日</p>
                <p class="text-sm">{{ $receipt->receipt_date?->format('Y/m/d') }}</p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">倉庫</p>
                <p class="text-sm">{{ $receipt->warehouse?->code }}：{{ $receipt->warehouse?->name }}</p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">区分</p>
                <p class="text-sm">{{ $receipt->receipt_type?->label() }}</p>
            </div>
        </div>

        <div class="mb-4">
            <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">備考</p>
            <p class="text-sm whitespace-pre-line">{{ $receipt->note ?: '—' }}</p>
        </div>

        <div class="grid grid-cols-2 gap-4">
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">登録</p>
                <p class="text-sm">{{ $receipt->createdBy?->name ?? '—' }}（{{ $receipt->created_at?->format('Y/m/d H:i') }}）</p>
            </div>
            @if ($receipt->cancelled_at)
                <div>
                    <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">取り消し</p>
                    <p class="text-sm">{{ $receipt->cancelledBy?->name ?? '—' }}（{{ $receipt->cancelled_at->format('Y/m/d H:i') }}）</p>
                </div>
            @endif
        </div>
    </div>

    <div class="mb-6 overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
        <div class="border-b border-[#c0c4cc] px-[26px] py-4">
            <p class="text-[15px] font-bold">明細</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-sm">
                <thead>
                    <tr class="border-b border-[#c0c4cc] text-left whitespace-nowrap text-[#565d6b]">
                        <th class="px-4 py-3 font-semibold">行</th>
                        <th class="px-4 py-3 font-semibold">商品</th>
                        <th class="px-4 py-3 font-semibold">ロット番号</th>
                        <th class="px-4 py-3 font-semibold">賞味期限</th>
                        <th class="px-4 py-3 font-semibold">製造日</th>
                        <th class="px-4 py-3 text-right font-semibold">数</th>
                        <th class="px-4 py-3 font-semibold">在庫</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($receipt->details as $detail)
                        @php
                            $inventoryId = $inventoryIds[\App\Services\Inventory\StockLine::keyOf($receipt->warehouse_id, $detail->product_id, $detail->lot_id)] ?? null;
                        @endphp
                        <tr class="border-b border-[#eef0f3] whitespace-nowrap last:border-0">
                            <td class="px-4 py-3">{{ $detail->line_no }}</td>
                            <td class="min-w-[160px] px-4 py-3 whitespace-normal">
                                <span class="font-mono text-[13px] text-[#8a90a0]">{{ $detail->product?->code }}</span>
                                {{ $detail->product?->name }}
                            </td>
                            <td class="px-4 py-3">
                                @if ($detail->lot)
                                    <a href="{{ route('lots.show', $detail->lot) }}" class="font-mono text-[13px] text-[#2563eb] hover:underline">{{ $detail->lot->lot_no }}</a>
                                @else
                                    <span class="text-[#8a90a0]">—</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">{{ $detail->lot?->expiry_date?->format('Y-m-d') ?? '—' }}</td>
                            <td class="px-4 py-3">{{ $detail->lot?->manufactured_date?->format('Y-m-d') ?? '—' }}</td>
                            <td class="px-4 py-3 text-right">{{ \App\Support\Decimal::formatQuantity((string) $detail->quantity) }} {{ $detail->product?->unit }}</td>
                            <td class="px-4 py-3">
                                @if ($inventoryId)
                                    <a href="{{ route('inventories.show', $inventoryId) }}" class="text-[#2563eb] hover:underline">在庫詳細</a>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="flex items-center justify-between">
        <div class="flex gap-2">
            @can(\App\Enums\PermissionCode::InventoryUpdate->value)
                @if ($receipt->isCancellable())
                    <button type="button" onclick="document.getElementById('receipt-cancel-form').requestSubmit()"
                        class="inline-flex h-9 items-center justify-center rounded-md bg-[#565d6b] px-4 text-sm font-semibold text-white">取り消す</button>
                @endif
            @endcan
            <a href="{{ route('inventory-receipts.index') }}" class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">一覧へ戻る</a>
        </div>
    </div>

    @can(\App\Enums\PermissionCode::InventoryUpdate->value)
        @if ($receipt->isCancellable())
            <form id="receipt-cancel-form" method="POST" action="{{ route('inventory-receipts.cancel', $receipt) }}"
                onsubmit="return confirm('この入庫を取り消します。在庫は入庫前の数に戻ります。よろしいですか？');" class="hidden">
                @csrf
                @method('PATCH')
                {{-- 画面を開いた時点のバージョン。取り消しのときに一致しなければ競合として扱う。 --}}
                <input type="hidden" name="version" value="{{ $receipt->version }}">
            </form>
        @endif
    @endcan
</x-app-layout>
