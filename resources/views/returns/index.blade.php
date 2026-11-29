<x-app-layout title="返品一覧">

    <div class="mb-6">
        <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">出荷 ／ 返品一覧</p>
        <h1 class="text-[22px] font-bold tracking-tight">返品一覧</h1>
    </div>

    @if (session('status'))
        <x-alert>{{ session('status') }}</x-alert>
    @endif

    {{-- 一覧から返品を登録する入口は置かない（004b design_return.html「返品一覧」）。 --}}
    <p class="mb-4 text-sm text-[#565d6b]">返品は、出荷詳細の「＋ 返品」から登録します。</p>

    <x-search-panel :action="route('returns.index')" :cols="3">
        <x-search-text name="return_no" label="返品番号" placeholder="例：RT202611（前方一致）" />
        <x-search-text name="shipment_no" label="出荷番号" placeholder="例：SH202611（前方一致）" />
        <x-search-combobox name="customer_id" label="得意先" :items="$customerOptions" />
        <x-search-date-range name="return_date" label="返品日" class="col-span-2" />
        <x-search-select name="reason" label="理由" :options="\App\Enums\ReturnReason::options()" />
        <x-search-checkbox-group name="status[]" label="状態" :options="\App\Enums\InventoryDocumentStatus::options()" :default="$defaultStatuses" />
    </x-search-panel>

    <div class="overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#c0c4cc] px-5 py-3.5">
            <span></span>
            <x-list-pager :paginator="$returns" />
        </div>
        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-sm">
                <thead>
                    <tr class="border-b border-[#c0c4cc] text-left whitespace-nowrap text-[#565d6b]">
                        <th class="px-5 py-3 font-semibold">操作</th>
                        <th class="px-5 py-3 font-semibold">返品番号</th>
                        <th class="px-5 py-3 font-semibold">返品日</th>
                        <th class="px-5 py-3 font-semibold">出荷番号</th>
                        <th class="px-5 py-3 font-semibold">得意先</th>
                        <th class="px-5 py-3 font-semibold">理由</th>
                        <th class="px-5 py-3 font-semibold">明細</th>
                        <th class="px-5 py-3 font-semibold">状態</th>
                        <th class="px-5 py-3 font-semibold">登録者</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($returns as $return)
                        @php
                            $firstDetail = $return->details->first();
                            $others = $return->details->count() - 1;
                            $hasDefective = $return->details->contains(fn ($detail) => $detail->condition === $defective);
                        @endphp
                        <tr class="border-b border-[#eef0f3] bg-white last:border-0">
                            <td class="px-5 py-3">
                                <a href="{{ route('returns.show', $return) }}" class="inline-flex h-9 items-center justify-center rounded-md bg-[#565d6b] px-3 text-[13px] font-semibold text-white">詳細</a>
                            </td>
                            <td class="whitespace-nowrap px-5 py-3 font-mono">{{ $return->return_no }}</td>
                            <td class="whitespace-nowrap px-5 py-3">{{ $return->return_date?->format('Y/m/d') }}</td>
                            <td class="whitespace-nowrap px-5 py-3 font-mono">
                                @can(\App\Enums\PermissionCode::ShipmentView->value)
                                    <a href="{{ route('shipments.show', $return->shipment_id) }}" class="text-[#2563eb] hover:underline">{{ $return->shipment?->shipment_no }}</a>
                                @else
                                    {{ $return->shipment?->shipment_no }}
                                @endcan
                            </td>
                            <td class="px-5 py-3">{{ $return->shipment?->order?->customer?->name ?? '—' }}</td>
                            <td class="whitespace-nowrap px-5 py-3">{{ $return->reason?->label() }}</td>
                            <td class="px-5 py-3">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span>{{ $firstDetail?->shipmentDetail?->orderDetail?->product_name }}</span>
                                    @if ($others > 0)
                                        <span class="text-[#8a90a0]">ほか {{ $others }} 件</span>
                                    @endif
                                    @if ($hasDefective)
                                        <x-badge tone="warning">不良品あり</x-badge>
                                    @endif
                                </div>
                            </td>
                            <td class="px-5 py-3"><x-inventory-document-status-badge :status="$return->status" /></td>
                            <td class="whitespace-nowrap px-5 py-3">{{ $return->createdBy?->name ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="px-5 py-6 text-center text-sm text-[#8a90a0]">該当する返品がありません。</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($returns->hasPages())
            <div class="border-t border-[#c0c4cc] px-5 py-3.5">
                <x-list-pager :paginator="$returns" />
            </div>
        @endif
    </div>
</x-app-layout>
