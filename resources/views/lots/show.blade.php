<x-app-layout title="ロット詳細">

    <a href="{{ route('lots.index') }}" class="mb-3 inline-block text-sm text-[#565d6b] hover:underline">&larr; ロット一覧に戻る</a>

    @php
        $unit = $lot->product?->unit;
    @endphp

    <div class="mb-4 flex items-center justify-between">
        <div>
            <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">在庫管理 ／ ロット</p>
            <h1 class="text-[22px] font-bold tracking-tight">ロット詳細</h1>
        </div>
        <x-lot-expiry-badge :lot="$lot" />
    </div>

    @if (session('status'))
        <x-alert>{{ session('status') }}</x-alert>
    @endif

    @if (session('error'))
        <x-alert tone="error">{{ session('error') }}</x-alert>
    @endif

    <div class="mb-4 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
        <p class="mb-4 text-[15px] font-bold">ロット</p>

        <div class="mb-4 grid grid-cols-2 gap-4">
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">商品</p>
                <p class="text-sm">{{ $lot->product?->code }}：{{ $lot->product?->name }}</p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">ロット番号</p>
                <p class="font-mono text-sm">{{ $lot->lot_no }}</p>
            </div>
        </div>

        <div class="grid grid-cols-3 gap-4">
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">賞味期限</p>
                <p class="flex items-center gap-2 text-sm">{{ $lot->expiry_date?->format('Y-m-d') ?? '—' }} <x-lot-expiry-badge :lot="$lot" /></p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">製造日</p>
                <p class="text-sm">{{ $lot->manufactured_date?->format('Y-m-d') ?? '—' }}</p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">最初の入庫日</p>
                <p class="text-sm">{{ $lot->first_received_date?->format('Y-m-d') }}</p>
            </div>
        </div>
    </div>

    <div class="mb-4 overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
        <div class="border-b border-[#c0c4cc] px-[26px] py-4">
            <p class="text-[15px] font-bold">倉庫ごとの在庫</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-sm">
                <thead>
                    <tr class="border-b border-[#c0c4cc] text-left text-[#565d6b]">
                        <th class="whitespace-nowrap px-[26px] py-3 font-semibold">操作</th>
                        <th class="px-5 py-3 font-semibold">倉庫</th>
                        <th class="whitespace-nowrap px-5 py-3 text-right font-semibold">実在庫数</th>
                        <th class="whitespace-nowrap px-5 py-3 text-right font-semibold">引当残数</th>
                        <th class="whitespace-nowrap px-5 py-3 text-right font-semibold">有効在庫数</th>
                        <th class="whitespace-nowrap px-5 py-3 text-right font-semibold">移動中（入荷待ち）</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($inventories as $inventory)
                        @php
                            $available = $inventory->available_quantity;
                            $inTransitQuantity = $inTransit[$inventory->id] ?? '0.00';
                        @endphp
                        <tr class="border-b border-[#eef0f3] bg-white last:border-0">
                            <td class="px-[26px] py-3">
                                <a href="{{ route('inventories.show', $inventory) }}" class="inline-flex h-9 items-center justify-center rounded-md bg-[#565d6b] px-3 text-[13px] font-semibold text-white">詳細</a>
                            </td>
                            <td class="px-5 py-3">
                                <div class="flex flex-wrap items-center gap-2">
                                    {{ $inventory->warehouse?->name }}
                                    <x-warehouse-type-badge :warehouse="$inventory->warehouse" />
                                </div>
                            </td>
                            <td class="whitespace-nowrap px-5 py-3 text-right">{{ \App\Support\Decimal::formatStock($inventory->actual_quantity) }}</td>
                            <td class="whitespace-nowrap px-5 py-3 text-right">{{ \App\Support\Decimal::formatStock($inventory->allocated_quantity) }}</td>
                            <td @class(['whitespace-nowrap px-5 py-3 text-right font-semibold', 'text-[#b91c1c]' => bccomp($available, '0', 2) < 0])>{{ \App\Support\Decimal::formatStock($available) }}</td>
                            <td class="whitespace-nowrap px-5 py-3 text-right">
                                @if (bccomp($inTransitQuantity, '0', 2) === 0)
                                    <span class="text-[#8a90a0]">—</span>
                                @else
                                    {{ \App\Support\Decimal::formatStock($inTransitQuantity) }}
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-[26px] py-6 text-center text-sm text-[#8a90a0]">このロットの在庫はまだありません。</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- 004b：出荷先（申し送り 004a_S5_lot_shipment_trace）。無ければ「まだ出荷していません」。 --}}
    <div class="mb-4 overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
        <div class="border-b border-[#c0c4cc] px-[26px] py-4">
            <p class="text-[15px] font-bold">出荷先</p>
        </div>
        @if ($shipmentDetails->isEmpty())
            <p class="px-[26px] py-6 text-center text-sm text-[#8a90a0]">まだ出荷していません。</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-sm">
                    <thead>
                        <tr class="border-b border-[#c0c4cc] text-left whitespace-nowrap text-[#565d6b]">
                            <th class="px-[26px] py-3 font-semibold">出荷日</th>
                            <th class="px-5 py-3 font-semibold">出荷番号</th>
                            <th class="px-5 py-3 font-semibold">得意先</th>
                            <th class="px-5 py-3 font-semibold">届け先</th>
                            <th class="px-5 py-3 text-right font-semibold">確定数</th>
                            <th class="px-5 py-3 text-right font-semibold">返品された数</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($shipmentDetails as $detail)
                            <tr class="border-b border-[#eef0f3] whitespace-nowrap last:border-0">
                                <td class="px-[26px] py-3">{{ $detail->shipment?->shipment_date?->format('Y/m/d') }}</td>
                                <td class="px-5 py-3 font-mono">
                                    @can(\App\Enums\PermissionCode::ShipmentView->value)
                                        <a href="{{ route('shipments.show', $detail->shipment_id) }}" class="text-[#2563eb] hover:underline">{{ $detail->shipment?->shipment_no }}</a>
                                    @else
                                        {{ $detail->shipment?->shipment_no }}
                                    @endcan
                                </td>
                                <td class="px-5 py-3">{{ $detail->shipment?->order?->customer?->name }}</td>
                                <td class="px-5 py-3">{{ $detail->shipment?->deliveryAddress?->name ?? '得意先の住所' }}</td>
                                <td class="px-5 py-3 text-right">{{ \App\Support\Decimal::formatStock((string) $detail->quantity) }} {{ $detail->orderDetail?->unit }}</td>
                                <td class="px-5 py-3 text-right">{{ \App\Support\Decimal::formatStock($detail->returnedQuantity()) }} {{ $detail->orderDetail?->unit }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <div class="mb-4 overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#c0c4cc] px-[26px] py-4">
            <p class="text-[15px] font-bold">入出庫履歴</p>
            <x-list-pager :paginator="$transactions" />
        </div>
        <x-inventory-transactions-table :transactions="$transactions" :reference-links="$referenceLinks" :show-warehouse="true" :unit="$unit" />
        @if ($transactions->hasPages())
            <div class="border-t border-[#c0c4cc] px-5 py-3.5">
                <x-list-pager :paginator="$transactions" />
            </div>
        @endif
    </div>

    <div class="mb-6 overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
        <div class="border-b border-[#c0c4cc] px-[26px] py-4">
            <p class="text-[15px] font-bold">変更の履歴</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-sm">
                <thead>
                    <tr class="border-b border-[#c0c4cc] text-left text-[#565d6b]">
                        <th class="whitespace-nowrap px-[26px] py-3 font-semibold">変更日時</th>
                        <th class="whitespace-nowrap px-5 py-3 font-semibold">操作</th>
                        <th class="whitespace-nowrap px-5 py-3 font-semibold">変更者</th>
                        <th class="whitespace-nowrap px-5 py-3 font-semibold">賞味期限</th>
                        <th class="whitespace-nowrap px-5 py-3 font-semibold">製造日</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($histories as $history)
                        <tr class="border-b border-[#eef0f3] bg-white last:border-0">
                            <td class="whitespace-nowrap px-[26px] py-3">{{ $history->changed_at?->format('Y/m/d H:i') }}</td>
                            <td class="whitespace-nowrap px-5 py-3">{{ $history->action === 1 ? '作成' : '訂正' }}</td>
                            <td class="whitespace-nowrap px-5 py-3">{{ $history->changedBy?->name ?? '—' }}</td>
                            <td class="whitespace-nowrap px-5 py-3">{{ $history->expiry_date?->format('Y-m-d') ?? '—' }}</td>
                            <td class="whitespace-nowrap px-5 py-3">{{ $history->manufactured_date?->format('Y-m-d') ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="flex items-center gap-2">
        @can(\App\Enums\PermissionCode::InventoryUpdate->value)
            <a href="{{ route('lots.edit', $lot) }}" class="inline-flex h-9 items-center justify-center rounded-md bg-[#16a34a] px-4 text-sm font-semibold text-white">期限を訂正する</a>
        @endcan
        <a href="{{ route('lots.index') }}" class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">一覧に戻る</a>
    </div>
</x-app-layout>
