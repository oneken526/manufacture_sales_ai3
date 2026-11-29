@php
    use App\Enums\PermissionCode;
    use App\Enums\ReturnCondition;
@endphp

<x-app-layout title="返品詳細">

    <a href="{{ route('returns.index') }}" class="mb-3 inline-block text-sm text-[#565d6b] hover:underline">&larr; 返品一覧に戻る</a>

    <div class="mb-4 flex items-center justify-between">
        <div>
            <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">出荷 ／ 返品一覧</p>
            <h1 class="text-[22px] font-bold tracking-tight">返品詳細</h1>
        </div>
        <x-inventory-document-status-badge :status="$return->status" />
    </div>

    @if (session('status'))
        <x-alert>{{ session('status') }}</x-alert>
    @endif

    @if (session('error'))
        <x-alert tone="error">{{ session('error') }}</x-alert>
    @endif

    <div class="mb-4 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
        <p class="mb-4 text-[15px] font-bold">返品</p>

        <div class="mb-4 grid grid-cols-4 gap-4">
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">返品番号</p>
                <p class="font-mono text-sm">{{ $return->return_no }}</p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">返品日</p>
                <p class="text-sm">{{ $return->return_date?->format('Y/m/d') }}</p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">元の出荷</p>
                <p class="text-sm">
                    @can(PermissionCode::ShipmentView->value)
                        <a href="{{ route('shipments.show', $return->shipment_id) }}" class="font-mono text-[#2563eb] hover:underline">{{ $return->shipment?->shipment_no }}</a>
                    @else
                        <span class="font-mono">{{ $return->shipment?->shipment_no }}</span>
                    @endcan
                    （出荷日 {{ $return->shipment?->shipment_date?->format('Y/m/d') ?? '—' }}）
                </p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">受注番号・得意先</p>
                <p class="text-sm">
                    @can(PermissionCode::OrderView->value)
                        <a href="{{ route('orders.show', $return->shipment?->order_id) }}" class="font-mono text-[#2563eb] hover:underline">{{ $return->shipment?->order?->order_no }}</a>
                    @else
                        <span class="font-mono">{{ $return->shipment?->order?->order_no }}</span>
                    @endcan
                    {{ $return->shipment?->order?->customer?->name }}
                </p>
            </div>
        </div>

        <div class="mb-4 grid grid-cols-4 gap-4">
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">理由</p>
                <p class="text-sm">{{ $return->reason?->label() }}</p>
            </div>
            <div class="col-span-3">
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">備考</p>
                <p class="text-sm whitespace-pre-line">{{ $return->note ?: '—' }}</p>
            </div>
        </div>

        <div class="grid grid-cols-2 gap-4">
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">登録</p>
                <p class="text-sm">{{ $return->createdBy?->name ?? '—' }}（{{ $return->created_at?->format('Y/m/d H:i') }}）</p>
            </div>
            @if ($return->cancelled_at)
                <div>
                    <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">取り消し</p>
                    <p class="text-sm">{{ $return->cancelledBy?->name ?? '—' }}（{{ $return->cancelled_at->format('Y/m/d H:i') }}）</p>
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
                        <th class="px-4 py-3 font-semibold">賞味期限</th>
                        <th class="px-4 py-3 font-semibold">良品／不良品</th>
                        <th class="px-4 py-3 font-semibold">入れた倉庫</th>
                        <th class="px-4 py-3 text-right font-semibold">数</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($return->details as $detail)
                        @php
                            $shipmentDetail = $detail->shipmentDetail;
                            $lot = $shipmentDetail?->inventory?->lot;
                            $inventoryId = $inventoryIds[$detail->id] ?? null;
                        @endphp
                        <tr class="border-b border-[#eef0f3] whitespace-nowrap last:border-0">
                            <td class="px-4 py-3">{{ $detail->line_no }}</td>
                            <td class="min-w-[160px] px-4 py-3 whitespace-normal">
                                <span class="font-mono text-[13px] text-[#8a90a0]">{{ $shipmentDetail?->orderDetail?->product?->code }}</span>
                                {{ $shipmentDetail?->orderDetail?->product_name }}
                            </td>
                            <td class="px-4 py-3 font-mono">
                                @if ($lot !== null)
                                    @can(PermissionCode::InventoryView->value)
                                        <a href="{{ route('lots.show', $lot) }}" class="text-[#2563eb] hover:underline">{{ $lot->lot_no }}</a>
                                    @else
                                        {{ $lot->lot_no }}
                                    @endcan
                                @else
                                    <span class="text-[#8a90a0]">—</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">{{ $lot?->expiry_date?->format('Y/m/d') ?? '—' }}</td>
                            <td class="px-4 py-3">
                                @if ($detail->condition === ReturnCondition::Defective)
                                    <x-badge tone="warning">{{ $detail->condition->label() }}</x-badge>
                                @else
                                    {{ $detail->condition?->label() }}
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                @if ($inventoryId && auth()->user()->can(PermissionCode::InventoryView->value))
                                    <a href="{{ route('inventories.show', $inventoryId) }}" class="text-[#2563eb] hover:underline">{{ $detail->warehouse?->name }}</a>
                                @else
                                    {{ $detail->warehouse?->name }}
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">{{ \App\Support\Decimal::formatQuantity((string) $detail->quantity) }} {{ $shipmentDetail?->orderDetail?->unit }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="flex gap-2">
        @if ($return->isCancellable() && auth()->user()->can(PermissionCode::ReturnCreate->value))
            <button type="button" onclick="document.getElementById('return-cancel-form').requestSubmit()"
                class="inline-flex h-9 items-center justify-center rounded-md bg-[#565d6b] px-4 text-sm font-semibold text-white">取り消す</button>
        @endif
        <a href="{{ route('returns.index') }}" class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">一覧へ戻る</a>
    </div>

    @if ($return->isCancellable() && auth()->user()->can(PermissionCode::ReturnCreate->value))
        <form id="return-cancel-form" method="POST" action="{{ route('returns.cancel', $return) }}"
            onsubmit="return confirm('この返品を取り消します。入れた在庫は返品前の数に戻ります。よろしいですか？');" class="hidden">
            @csrf
            @method('PATCH')
            <input type="hidden" name="version" value="{{ $return->version }}">
        </form>
    @endif
</x-app-layout>
