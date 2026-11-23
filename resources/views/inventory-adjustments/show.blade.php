<x-app-layout title="在庫調整詳細">

    <a href="{{ route('inventory-adjustments.index') }}" class="mb-3 inline-block text-sm text-[#565d6b] hover:underline">&larr; 在庫調整一覧に戻る</a>

    <div class="mb-4 flex items-center justify-between">
        <div>
            <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">在庫管理 ／ 在庫調整</p>
            <h1 class="text-[22px] font-bold tracking-tight">在庫調整詳細</h1>
        </div>
        <x-inventory-document-status-badge :status="$adjustment->status" />
    </div>

    @if (session('status'))
        <x-alert>{{ session('status') }}</x-alert>
    @endif

    @if (session('error'))
        <x-alert tone="error">{{ session('error') }}</x-alert>
    @endif

    <div class="mb-4 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
        <p class="mb-4 text-[15px] font-bold">在庫調整</p>

        <div class="mb-4 grid grid-cols-4 gap-4">
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">調整番号</p>
                <p class="font-mono text-sm">{{ $adjustment->adjustment_no }}</p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">調整日</p>
                <p class="text-sm">{{ $adjustment->adjustment_date?->format('Y/m/d') }}</p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">倉庫</p>
                <p class="flex flex-wrap items-center gap-2 text-sm">
                    {{ $adjustment->warehouse?->code }}：{{ $adjustment->warehouse?->name }}
                    <x-warehouse-type-badge :warehouse="$adjustment->warehouse" />
                </p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">理由</p>
                <p class="text-sm">{{ $adjustment->reason?->label() }}</p>
            </div>
        </div>

        @if ($adjustment->transfer)
            <div class="mb-4">
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">元の移動（移動差異）</p>
                <p class="text-sm">
                    <a href="{{ route('inventory-transfers.show', $adjustment->transfer) }}" class="font-mono text-[#2563eb] hover:underline">{{ $adjustment->transfer->transfer_no }}</a>
                    <span class="text-xs text-[#8a90a0]">（着荷確定で自動で作った調整です。単独では取り消せません）</span>
                </p>
            </div>
        @endif

        <div class="mb-4">
            <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">備考</p>
            <p class="text-sm whitespace-pre-line">{{ $adjustment->note ?: '—' }}</p>
        </div>

        <div class="grid grid-cols-2 gap-4">
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">登録</p>
                <p class="text-sm">{{ $adjustment->createdBy?->name ?? '—' }}（{{ $adjustment->created_at?->format('Y/m/d H:i') }}）</p>
            </div>
            @if ($adjustment->cancelled_at)
                <div>
                    <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">取り消し</p>
                    <p class="text-sm">{{ $adjustment->cancelledBy?->name ?? '—' }}（{{ $adjustment->cancelled_at->format('Y/m/d H:i') }}）</p>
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
                        <th class="px-4 py-3 font-semibold">ロット</th>
                        <th class="px-4 py-3 text-right font-semibold">増減</th>
                        <th class="px-4 py-3 font-semibold">在庫</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($adjustment->details as $detail)
                        @php
                            $sign = bccomp((string) $detail->quantity, '0', 2);
                            $inventoryId = $inventoryIds[\App\Services\Inventory\StockLine::keyOf($adjustment->warehouse_id, $detail->product_id, $detail->lot_id)] ?? null;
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
                                    <span class="text-xs text-[#8a90a0]">（期限 {{ $detail->lot->expiry_date?->format('Y-m-d') ?? 'なし' }}）</span>
                                @else
                                    <span class="text-[#8a90a0]">—</span>
                                @endif
                            </td>
                            <td @class(['px-4 py-3 text-right', 'text-[#16a34a]' => $sign > 0, 'text-[#b91c1c]' => $sign < 0])>
                                {{ $sign > 0 ? '+' : '' }}{{ \App\Support\Decimal::formatQuantity((string) $detail->quantity) }} {{ $detail->product?->unit }}
                            </td>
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

    <div class="flex gap-2">
        @can(\App\Enums\PermissionCode::InventoryUpdate->value)
            @if ($adjustment->isCancellable())
                <button type="button" onclick="document.getElementById('adjustment-cancel-form').requestSubmit()"
                    class="inline-flex h-9 items-center justify-center rounded-md bg-[#565d6b] px-4 text-sm font-semibold text-white">取り消す</button>
            @endif
        @endcan
        <a href="{{ route('inventory-adjustments.index') }}" class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">一覧へ戻る</a>
    </div>

    @if ($adjustment->isTransferShortage())
        <p class="mt-3 text-xs text-[#8a90a0]">移動差異の在庫調整は単独で取り消せません。差の数が誤っていたら、別の在庫調整（理由「数え直し」）で直してください。</p>
    @endif

    @can(\App\Enums\PermissionCode::InventoryUpdate->value)
        @if ($adjustment->isCancellable())
            <form id="adjustment-cancel-form" method="POST" action="{{ route('inventory-adjustments.cancel', $adjustment) }}"
                onsubmit="return confirm('この在庫調整を取り消します。在庫は調整前の数に戻ります。よろしいですか？');" class="hidden">
                @csrf
                @method('PATCH')
                <input type="hidden" name="version" value="{{ $adjustment->version }}">
            </form>
        @endif
    @endcan
</x-app-layout>
