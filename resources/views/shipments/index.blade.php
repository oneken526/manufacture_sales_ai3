@php
    // まとめて確定のチェックボックスは、出荷指示済の行だけ・shipment.confirm を持つとき（004b design_shipment.html「出荷一覧」）。
    $canConfirm = auth()->user()->can(\App\Enums\PermissionCode::ShipmentConfirm->value);
    $hasInstructed = $shipments->contains(fn ($shipment) => $shipment->isInstructed());
@endphp

<x-app-layout title="出荷一覧">

    <div class="mb-6">
        <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">出荷 ／ 出荷一覧</p>
        <h1 class="text-[22px] font-bold tracking-tight">出荷一覧</h1>
    </div>

    @if (session('status'))
        <x-alert>{{ session('status') }}</x-alert>
    @endif

    @if (session('error'))
        <x-alert tone="error">{{ session('error') }}</x-alert>
    @endif

    {{-- まとめて確定で確定できなかった出荷（理由つき）。 --}}
    @if (session('bulk_failed'))
        <x-alert tone="error">
            確定できなかった出荷 {{ count(session('bulk_failed')) }} 件：
            @foreach (session('bulk_failed') as $failed)
                <span class="block">{{ $failed['shipment_no'] }}：{{ $failed['message'] }}</span>
            @endforeach
        </x-alert>
    @endif

    @if ($errors->any())
        <x-alert tone="error">{{ $errors->first() }}</x-alert>
    @endif

    {{-- 検索条件（004b design_shipment.html「出荷一覧」）。状態は出荷指示済にチェックが初期値。 --}}
    <x-search-panel :action="route('shipments.index')" :cols="3">
        <x-search-text name="shipment_no" label="出荷番号" placeholder="例：SH202611（前方一致）" />
        <x-search-text name="order_no" label="受注番号" placeholder="例：SO202611（前方一致）" />
        <x-search-combobox name="customer_id" label="得意先" :items="$customerOptions" />
        <x-search-select name="warehouse_id" label="倉庫" :options="$warehouseOptions" />
        <x-search-date-range name="planned_date" label="出荷予定日" class="col-span-2" />
        <x-search-combobox name="product_id" label="商品" :items="$productOptions" />
        <x-search-date-range name="shipment_date" label="出荷日" class="col-span-2" />
        <x-search-checkbox-group name="status[]" label="状態" :options="\App\Enums\ShipmentStatus::options()" :default="$defaultStatuses" />
    </x-search-panel>

    <div class="overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#c0c4cc] px-5 py-3.5">
            <div class="flex flex-wrap items-center gap-2">
                @can(\App\Enums\PermissionCode::ShipmentInstruct->value)
                    <a href="{{ route('shipment-instructions.bulk.create') }}" class="inline-flex h-9 items-center justify-center gap-1.5 rounded-md bg-[#ea580c] px-4 text-sm font-semibold text-white">＋ 出荷指示の一括作成</a>
                @endcan
                {{-- まとめて確定（指示どおりの数で確定。数が違う出荷は出荷詳細から1件ずつ確定する）。 --}}
                @if ($canConfirm && $hasInstructed)
                    <form id="bulk-confirm-form" method="POST" action="{{ route('shipments.bulk-confirmation.store') }}" class="flex items-center gap-2"
                        onsubmit="const n = this.ownerDocument.querySelectorAll('input[form=bulk-confirm-form][name=\'shipment_ids[]\']:checked').length; return confirm(`選んだ ${n} 件の出荷を、指示どおりの数で確定します。在庫が減ります。よろしいですか？`);">
                        @csrf
                        <label for="bulk-shipment-date" class="text-[13px] font-semibold text-[#565d6b]">出荷日 <span class="text-[#b91c1c]">*</span></label>
                        <input type="date" id="bulk-shipment-date" name="shipment_date" value="{{ old('shipment_date', now()->format('Y-m-d')) }}"
                            class="h-9 rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                        <button type="submit" class="inline-flex h-9 items-center justify-center rounded-md bg-[#2563eb] px-4 text-sm font-semibold text-white">選んだ出荷を指示どおりに確定</button>
                    </form>
                @endif
            </div>
            <x-list-pager :paginator="$shipments" />
        </div>
        @if ($canConfirm && $hasInstructed)
            <p class="border-b border-[#c0c4cc] px-5 py-2.5 text-xs text-[#8a90a0]">数が指示と違う出荷は、まとめて確定に入れず、出荷詳細から1件ずつ確定してください。</p>
        @endif
        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-sm">
                <thead>
                    <tr class="border-b border-[#c0c4cc] text-left whitespace-nowrap text-[#565d6b]">
                        @if ($canConfirm)
                            <th class="px-5 py-3 font-semibold">
                                @if ($hasInstructed)
                                    <label class="flex items-center gap-2">
                                        <input type="checkbox" onchange="document.querySelectorAll('input[form=bulk-confirm-form][name=\'shipment_ids[]\']').forEach((box) => box.checked = this.checked)">
                                        すべて選ぶ
                                    </label>
                                @endif
                            </th>
                        @endif
                        <th class="px-5 py-3 font-semibold">操作</th>
                        <th class="px-5 py-3 font-semibold">出荷番号</th>
                        <th class="px-5 py-3 font-semibold">状態</th>
                        <th class="px-5 py-3 font-semibold">出荷予定日</th>
                        <th class="px-5 py-3 font-semibold">出荷日</th>
                        <th class="px-5 py-3 font-semibold">受注番号</th>
                        <th class="px-5 py-3 font-semibold">得意先</th>
                        <th class="px-5 py-3 font-semibold">倉庫</th>
                        <th class="px-5 py-3 font-semibold">届け先</th>
                        <th class="px-5 py-3 font-semibold">明細</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($shipments as $shipment)
                        @php
                            $firstDetail = $shipment->details->first();
                            $others = $shipment->details->count() - 1;
                            // 予定日が今日より前の出荷指示済は遅れ（amber の文字）。
                            $late = $shipment->isInstructed() && $shipment->planned_shipment_date?->lt(today());
                        @endphp
                        <tr class="border-b border-[#eef0f3] bg-white last:border-0">
                            @if ($canConfirm)
                                <td class="px-5 py-3">
                                    @if ($shipment->isInstructed())
                                        <input type="checkbox" form="bulk-confirm-form" name="shipment_ids[]" value="{{ $shipment->id }}">
                                    @endif
                                </td>
                            @endif
                            <td class="px-5 py-3">
                                <a href="{{ route('shipments.show', $shipment) }}" class="inline-flex h-9 items-center justify-center rounded-md bg-[#565d6b] px-3 text-[13px] font-semibold text-white">詳細</a>
                            </td>
                            <td class="whitespace-nowrap px-5 py-3 font-mono">{{ $shipment->shipment_no }}</td>
                            <td class="whitespace-nowrap px-5 py-3">
                                <div class="flex items-center gap-1.5">
                                    <x-shipment-status-badge :status="$shipment->status" />
                                    @if ($shipment->hasExpiredLot())
                                        <x-badge tone="danger">期限切れ</x-badge>
                                    @endif
                                </div>
                            </td>
                            <td @class(['whitespace-nowrap px-5 py-3', 'font-semibold text-[#b45309]' => $late])>{{ $shipment->planned_shipment_date?->format('Y/m/d') }}</td>
                            <td class="whitespace-nowrap px-5 py-3">{{ $shipment->shipment_date?->format('Y/m/d') ?? '—' }}</td>
                            <td class="whitespace-nowrap px-5 py-3 font-mono">
                                @can(\App\Enums\PermissionCode::OrderView->value)
                                    <a href="{{ route('orders.show', $shipment->order_id) }}" class="text-[#2563eb] hover:underline">{{ $shipment->order?->order_no }}</a>
                                @else
                                    {{ $shipment->order?->order_no }}
                                @endcan
                            </td>
                            <td class="px-5 py-3">{{ $shipment->order?->customer?->name ?? '—' }}</td>
                            <td class="px-5 py-3">{{ $shipment->warehouse?->name }}</td>
                            <td class="px-5 py-3">{{ $shipment->deliveryAddress?->name ?? '得意先の住所' }}</td>
                            <td class="px-5 py-3">
                                {{ $firstDetail?->orderDetail?->product_name }}
                                @if ($others > 0)
                                    <span class="text-[#8a90a0]">ほか {{ $others }} 件</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $canConfirm ? 11 : 10 }}" class="px-5 py-6 text-center text-sm text-[#8a90a0]">該当する出荷がありません。</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($shipments->hasPages())
            <div class="border-t border-[#c0c4cc] px-5 py-3.5">
                <x-list-pager :paginator="$shipments" />
            </div>
        @endif
    </div>
</x-app-layout>
