@php
    use App\Enums\PermissionCode;
    use App\Support\Decimal;

    $user = auth()->user();
    $isShipped = $shipment->isShipped();
    // 「＋ 返品」は、返品できる数（確定数 − 取り消していない返品）が残っている明細があるとき（004b design_shipment.html）。
    $returnable = $shipment->hasReturnableQuantity();
@endphp

<x-app-layout title="出荷詳細">

    <a href="{{ route('shipments.index') }}" class="mb-3 inline-block text-sm text-[#565d6b] hover:underline">&larr; 出荷一覧に戻る</a>

    <div class="mb-4 flex items-center justify-between">
        <div>
            <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">出荷 ／ 出荷一覧</p>
            <h1 class="text-[22px] font-bold tracking-tight">出荷詳細</h1>
        </div>
        <div class="flex items-center gap-1.5">
            <x-shipment-status-badge :status="$shipment->status" />
            @if ($shipment->hasExpiredLot())
                <x-badge tone="danger">期限切れ</x-badge>
            @endif
        </div>
    </div>

    @if (session('status'))
        <x-alert>{{ session('status') }}</x-alert>
    @endif

    @if (session('error'))
        <x-alert tone="error">{{ session('error') }}</x-alert>
    @endif

    <div class="mb-4 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
        <p class="mb-4 text-[15px] font-bold">出荷</p>

        <div class="mb-4 grid grid-cols-4 gap-4">
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">出荷番号</p>
                <p class="font-mono text-sm">{{ $shipment->shipment_no }}</p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">受注番号</p>
                <p class="font-mono text-sm">
                    @can(PermissionCode::OrderView->value)
                        <a href="{{ route('orders.show', $shipment->order_id) }}" class="text-[#2563eb] hover:underline">{{ $shipment->order?->order_no }}</a>
                    @else
                        {{ $shipment->order?->order_no }}
                    @endcan
                </p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">得意先</p>
                <p class="text-sm">{{ $shipment->order?->customer?->name ?? '—' }}</p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">受注の納期（目安）</p>
                <p class="text-sm">{{ $shipment->order?->delivery_date?->format('Y/m/d') ?? '—' }}</p>
            </div>
        </div>

        <div class="mb-4 grid grid-cols-4 gap-4">
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">倉庫</p>
                <p class="text-sm">{{ $shipment->warehouse?->code }}：{{ $shipment->warehouse?->name }}</p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">届け先</p>
                @if ($shipment->deliveryAddress !== null)
                    <p class="text-sm">{{ $shipment->deliveryAddress->name }}</p>
                    <p class="mt-0.5 text-xs text-[#565d6b]">{{ $shipment->deliveryAddress->address }}</p>
                @else
                    <p class="text-sm">得意先の住所</p>
                    <p class="mt-0.5 text-xs text-[#565d6b]">{{ $shipment->order?->customer?->address }}</p>
                @endif
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">出荷予定日</p>
                <p class="text-sm">{{ $shipment->planned_shipment_date?->format('Y/m/d') }}</p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">出荷日</p>
                <p class="text-sm">{{ $shipment->shipment_date?->format('Y/m/d') ?? '—' }}</p>
            </div>
        </div>

        <div class="mb-4">
            <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">備考</p>
            <p class="text-sm whitespace-pre-line">{{ $shipment->note ?: '—' }}</p>
        </div>

        <div class="grid grid-cols-2 gap-4">
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">指示</p>
                <p class="text-sm">{{ $shipment->createdBy?->name ?? '—' }}（{{ $shipment->created_at?->format('Y/m/d H:i') }}）</p>
            </div>
            @if ($shipment->confirmed_at)
                <div>
                    <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">確定</p>
                    <p class="text-sm">{{ $shipment->confirmedBy?->name ?? '—' }}（{{ $shipment->confirmed_at->format('Y/m/d H:i') }}）</p>
                </div>
            @endif
        </div>
    </div>

    <div class="mb-4 overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
        <div class="border-b border-[#c0c4cc] px-[26px] py-4">
            <p class="text-[15px] font-bold">明細</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-sm">
                <thead>
                    <tr class="border-b border-[#c0c4cc] text-left whitespace-nowrap text-[#565d6b]">
                        <th class="px-4 py-3 font-semibold">行</th>
                        <th class="px-4 py-3 font-semibold">受注の行</th>
                        <th class="px-4 py-3 font-semibold">商品</th>
                        <th class="px-4 py-3 font-semibold">ロット</th>
                        <th class="px-4 py-3 font-semibold">賞味期限</th>
                        <th class="px-4 py-3 text-right font-semibold">指示数</th>
                        <th class="px-4 py-3 text-right font-semibold">確定数</th>
                        @if ($isShipped)
                            <th class="px-4 py-3 text-right font-semibold">返品した数</th>
                        @endif
                        <th class="px-4 py-3 font-semibold">単位</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($shipment->details as $detail)
                        @php $lot = $detail->inventory?->lot; @endphp
                        <tr class="border-b border-[#eef0f3] whitespace-nowrap last:border-0">
                            <td class="px-4 py-3">{{ $detail->line_no }}</td>
                            <td class="px-4 py-3">{{ $detail->orderDetail?->line_no }}</td>
                            <td class="min-w-[160px] px-4 py-3 whitespace-normal">
                                <span class="font-mono text-[13px] text-[#8a90a0]">{{ $detail->orderDetail?->product?->code }}</span>
                                {{ $detail->orderDetail?->product_name }}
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
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-2">
                                    <span>{{ $lot?->expiry_date?->format('Y/m/d') ?? '—' }}</span>
                                    <x-lot-expiry-badge :lot="$lot" />
                                </div>
                            </td>
                            <td class="px-4 py-3 text-right">{{ Decimal::formatQuantity((string) $detail->instructed_quantity) }}</td>
                            <td class="px-4 py-3 text-right">{{ $detail->quantity === null ? '—' : Decimal::formatQuantity((string) $detail->quantity) }}</td>
                            @if ($isShipped)
                                <td class="px-4 py-3 text-right">{{ Decimal::formatQuantity($detail->returnedQuantity()) }}</td>
                            @endif
                            <td class="px-4 py-3">{{ $detail->orderDetail?->unit }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    {{-- この出荷の返品（004b design_shipment.html「出荷詳細」）。無ければカードを出さない。 --}}
    @if ($shipment->returns->isNotEmpty())
        <div class="mb-4 overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
            <div class="border-b border-[#c0c4cc] px-[26px] py-4">
                <p class="text-[15px] font-bold">返品</p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-sm">
                    <thead>
                        <tr class="border-b border-[#c0c4cc] text-left whitespace-nowrap text-[#565d6b]">
                            <th class="px-4 py-3 font-semibold">返品番号</th>
                            <th class="px-4 py-3 font-semibold">返品日</th>
                            <th class="px-4 py-3 font-semibold">状態</th>
                            <th class="px-4 py-3 font-semibold">理由</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($shipment->returns as $return)
                            <tr class="border-b border-[#eef0f3] whitespace-nowrap last:border-0">
                                <td class="px-4 py-3 font-mono">
                                    @can(PermissionCode::ReturnView->value)
                                        <a href="{{ route('returns.show', $return) }}" class="text-[#2563eb] hover:underline">{{ $return->return_no }}</a>
                                    @else
                                        {{ $return->return_no }}
                                    @endcan
                                </td>
                                <td class="px-4 py-3">{{ $return->return_date?->format('Y/m/d') }}</td>
                                <td class="px-4 py-3"><x-inventory-document-status-badge :status="$return->status" /></td>
                                <td class="px-4 py-3">{{ $return->reason?->label() }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <div class="flex items-center justify-between">
        <div class="flex flex-wrap gap-2">
            @if ($shipment->isInstructed())
                @if ($user->can(PermissionCode::ShipmentConfirm->value))
                    <a href="{{ route('shipments.confirmation.create', $shipment) }}" class="inline-flex h-9 items-center justify-center rounded-md bg-[#2563eb] px-4 text-sm font-semibold text-white">出荷確定</a>
                @endif
                @if ($user->can(PermissionCode::ShipmentInstruct->value))
                    <a href="{{ route('shipments.edit', $shipment) }}" class="inline-flex h-9 items-center justify-center rounded-md bg-[#16a34a] px-4 text-sm font-semibold text-white">修正</a>
                    <button type="button" onclick="document.getElementById('shipment-cancel-form').requestSubmit()"
                        class="inline-flex h-9 items-center justify-center rounded-md bg-[#565d6b] px-4 text-sm font-semibold text-white">出荷指示を取り消す</button>
                @endif
            @endif
            @if ($isShipped)
                @if ($returnable && $user->can(PermissionCode::ReturnCreate->value))
                    <a href="{{ route('shipments.returns.create', $shipment) }}" class="inline-flex h-9 items-center justify-center gap-1.5 rounded-md bg-[#ea580c] px-4 text-sm font-semibold text-white">＋ 返品</a>
                @endif
                {{-- 取り消せない理由（返品・棚卸の条件・棚卸中）は、押したときに赤で出す（004a の取り消しと同じ）。 --}}
                @if ($user->can(PermissionCode::ShipmentConfirm->value))
                    <button type="button" onclick="document.getElementById('shipment-confirmation-cancel-form').requestSubmit()"
                        class="inline-flex h-9 items-center justify-center rounded-md bg-[#565d6b] px-4 text-sm font-semibold text-white">出荷確定を取り消す</button>
                @endif
            @endif
            <a href="{{ route('shipments.index') }}" class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">一覧へ戻る</a>
        </div>
    </div>

    @if ($shipment->isInstructed() && $user->can(PermissionCode::ShipmentInstruct->value))
        <form id="shipment-cancel-form" method="POST" action="{{ route('shipments.destroy', $shipment) }}"
            onsubmit="return confirm('この出荷指示を取り消します。引当は受注に残ります。よろしいですか？');" class="hidden">
            @csrf
            @method('DELETE')
            <input type="hidden" name="version" value="{{ $shipment->version }}">
        </form>
    @endif

    @if ($isShipped && $user->can(PermissionCode::ShipmentConfirm->value))
        <form id="shipment-confirmation-cancel-form" method="POST" action="{{ route('shipments.confirmation-cancellation.store', $shipment) }}"
            onsubmit="return confirm('この出荷の確定を取り消します。在庫は出荷前の数に戻り、出荷した数は引当に戻ります（出荷指示済に戻ります）。よろしいですか？');" class="hidden">
            @csrf
            <input type="hidden" name="version" value="{{ $shipment->version }}">
        </form>
    @endif
</x-app-layout>
