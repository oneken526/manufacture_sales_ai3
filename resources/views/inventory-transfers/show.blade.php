<x-app-layout title="移動詳細">

    <a href="{{ route('inventory-transfers.index') }}" class="mb-3 inline-block text-sm text-[#565d6b] hover:underline">&larr; 移動一覧に戻る</a>

    @php
        $hasShortage = $transfer->details->contains(fn ($detail) => bccomp($detail->shortageQuantity() ?? '0', '0', 2) > 0);
    @endphp

    <div class="mb-4 flex items-center justify-between">
        <div>
            <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">在庫管理 ／ 倉庫間移動</p>
            <h1 class="text-[22px] font-bold tracking-tight">移動詳細</h1>
        </div>
        <x-inventory-transfer-status-badge :status="$transfer->status" :has-shortage="$hasShortage" />
    </div>

    @if (session('status'))
        <x-alert>{{ session('status') }}</x-alert>
    @endif

    @if (session('error'))
        <x-alert tone="error">{{ session('error') }}</x-alert>
    @endif

    <div class="mb-4 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
        <p class="mb-4 text-[15px] font-bold">移動</p>

        <div class="mb-4 grid grid-cols-4 gap-4">
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">移動番号</p>
                <p class="font-mono text-sm">{{ $transfer->transfer_no }}</p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">移動元</p>
                <p class="flex flex-wrap items-center gap-2 text-sm">{{ $transfer->fromWarehouse?->code }}：{{ $transfer->fromWarehouse?->name }} <x-warehouse-type-badge :warehouse="$transfer->fromWarehouse" /></p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">移動先</p>
                <p class="flex flex-wrap items-center gap-2 text-sm">{{ $transfer->toWarehouse?->code }}：{{ $transfer->toWarehouse?->name }} <x-warehouse-type-badge :warehouse="$transfer->toWarehouse" /></p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">出庫日 ／ 着荷日</p>
                <p class="text-sm">{{ $transfer->transfer_date?->format('Y/m/d') }} ／ {{ $transfer->arrival_date?->format('Y/m/d') ?? '—' }}</p>
            </div>
        </div>

        <div class="mb-4">
            <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">備考</p>
            <p class="text-sm whitespace-pre-line">{{ $transfer->note ?: '—' }}</p>
        </div>

        @if ($transfer->shortageAdjustments->isNotEmpty())
            <div class="mb-4">
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">移動差異の在庫調整</p>
                <p class="flex flex-wrap gap-3 text-sm">
                    @foreach ($transfer->shortageAdjustments as $adjustment)
                        <span>
                            <a href="{{ route('inventory-adjustments.show', $adjustment) }}" class="font-mono text-[#2563eb] hover:underline">{{ $adjustment->adjustment_no }}</a>
                            <span class="text-xs text-[#8a90a0]">（{{ $adjustment->reason?->label() }}）</span>
                        </span>
                    @endforeach
                </p>
            </div>
        @endif

        <div class="grid grid-cols-3 gap-4">
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">登録</p>
                <p class="text-sm">{{ $transfer->createdBy?->name ?? '—' }}（{{ $transfer->created_at?->format('Y/m/d H:i') }}）</p>
            </div>
            @if ($transfer->arrived_by)
                <div>
                    <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">着荷確定</p>
                    {{-- 着荷確定の日時は列に持たない（在庫の履歴の発生日時で分かる。design_transfer.html）。 --}}
                    <p class="text-sm">{{ $transfer->arrivedBy?->name ?? '—' }}</p>
                </div>
            @endif
            @if ($transfer->cancelled_at)
                <div>
                    <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">取り消し</p>
                    <p class="text-sm">{{ $transfer->cancelledBy?->name ?? '—' }}（{{ $transfer->cancelled_at->format('Y/m/d H:i') }}）</p>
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
                        <th class="px-4 py-3 text-right font-semibold">出した数</th>
                        <th class="px-4 py-3 text-right font-semibold">着いた数</th>
                        <th class="px-4 py-3 font-semibold">差</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($transfer->details as $detail)
                        @php
                            $shortage = $detail->shortageQuantity();
                            $unit = $detail->product?->unit;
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
                            <td class="px-4 py-3 text-right">{{ \App\Support\Decimal::formatQuantity((string) $detail->quantity) }} {{ $unit }}</td>
                            <td class="px-4 py-3 text-right">
                                {{ $detail->arrived_quantity === null ? '—' : \App\Support\Decimal::formatQuantity((string) $detail->arrived_quantity).' '.$unit }}
                            </td>
                            <td class="px-4 py-3">
                                @if ($shortage !== null && bccomp($shortage, '0', 2) > 0)
                                    <span class="text-[#b91c1c]">−{{ \App\Support\Decimal::formatQuantity($shortage) }} {{ $unit }}</span>
                                    <span class="text-xs text-[#8a90a0]">（{{ $detail->shortage_reason?->label() }}）</span>
                                @elseif ($shortage !== null)
                                    <span class="text-[#8a90a0]">—</span>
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
            @if ($transfer->isInTransit())
                <a href="{{ route('inventory-transfers.arrival', $transfer) }}" class="inline-flex h-9 items-center justify-center rounded-md bg-[#2563eb] px-4 text-sm font-semibold text-white">着荷確定</a>
                <button type="button" onclick="document.getElementById('transfer-cancel-form').requestSubmit()"
                    class="inline-flex h-9 items-center justify-center rounded-md bg-[#565d6b] px-4 text-sm font-semibold text-white">取り消す</button>
            @endif
        @endcan
        <a href="{{ route('inventory-transfers.index') }}" class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">一覧へ戻る</a>
    </div>

    @if ($transfer->status === \App\Enums\InventoryTransferStatus::Arrived)
        <p class="mt-3 text-xs text-[#8a90a0]">着荷確定は取り消せません。間違えたときは、逆向きの移動を登録するか、在庫調整で直してください。</p>
    @endif

    @can(\App\Enums\PermissionCode::InventoryUpdate->value)
        @if ($transfer->isInTransit())
            <form id="transfer-cancel-form" method="POST" action="{{ route('inventory-transfers.cancel', $transfer) }}"
                onsubmit="return confirm('この移動を取り消します。移動中の在庫は移動元の倉庫に戻ります。よろしいですか？');" class="hidden">
                @csrf
                @method('PATCH')
                <input type="hidden" name="version" value="{{ $transfer->version }}">
            </form>
        @endif
    @endcan
</x-app-layout>
