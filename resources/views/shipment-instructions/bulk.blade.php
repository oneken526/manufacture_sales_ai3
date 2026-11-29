<x-app-layout title="出荷指示の一括作成">

    <div class="mb-6">
        <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">出荷 ／ 出荷指示の一括作成</p>
        <h1 class="text-[22px] font-bold tracking-tight">出荷指示の一括作成</h1>
    </div>

    @if (session('status'))
        <x-alert>{{ session('status') }}</x-alert>
    @endif

    @if (session('bulk_failed'))
        <x-alert tone="error">
            作れなかった受注 {{ count(session('bulk_failed')) }} 件：
            @foreach (session('bulk_failed') as $failed)
                <span class="block">{{ $failed['order_no'] }}：{{ $failed['message'] }}</span>
            @endforeach
        </x-alert>
    @endif

    @if ($errors->any())
        <x-alert tone="error">{{ $errors->first() }}</x-alert>
    @endif

    {{-- 対象の受注を探す（004b design_shipment.html「出荷指示の一括作成」）。倉庫は必須。 --}}
    <x-search-panel :action="route('shipment-instructions.bulk.create')" :cols="3">
        {{-- 倉庫を選ぶまでは一覧を出さない（1つの出荷＝1受注×1倉庫のため）。 --}}
        <x-search-select name="warehouse_id" label="倉庫" :options="$warehouseOptions" placeholder="選んでください" />
        <x-search-text name="delivery_date_to" label="納期（この日まで）" type="date" />

        <x-search-combobox name="customer_id" label="得意先" :items="$customerOptions" />
    </x-search-panel>

    @if ($warehouse === null)
        <div class="rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6 text-sm text-[#8a90a0]">倉庫を選んでください。</div>
    @else
        <form method="POST" action="{{ route('shipment-instructions.bulk.store') }}"
            x-data="{ all: true }"
            onsubmit="const n = this.querySelectorAll('input[name=\'order_ids[]\']:checked').length; return confirm('選んだ ' + n + ' 件の受注について、' + @js($warehouse->name) + ' の出荷指示を作ります。よろしいですか？');">
            @csrf
            <input type="hidden" name="warehouse_id" value="{{ $warehouse->id }}">

            <div class="overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
                <div class="flex flex-wrap items-end justify-between gap-3 border-b border-[#c0c4cc] px-5 py-3.5">
                    <div>
                        <p class="text-[15px] font-bold">対象の受注（{{ $warehouse->name }}）</p>
                        <p class="mt-1 text-xs text-[#8a90a0]">選んだ受注ごとに、指示していない引当をすべて指示数にして出荷指示を作ります（期限切れのロットは入れません）。数を減らしたいときは、作ったあとに出荷指示を修正してください。</p>
                    </div>
                    <div class="flex items-end gap-2">
                        <div>
                            <label for="planned-shipment-date" class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">出荷予定日 <span class="text-[#b91c1c]">*</span></label>
                            <input type="date" id="planned-shipment-date" name="planned_shipment_date" value="{{ old('planned_shipment_date', now()->format('Y-m-d')) }}"
                                class="h-9 rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                        </div>
                        <button type="submit" class="inline-flex h-9 items-center justify-center rounded-md bg-[#b91c1c] px-4 text-sm font-semibold text-white">選んだ受注の出荷指示を作る</button>
                    </div>
                </div>
                @if ($overLimit)
                    <p class="border-b border-[#c0c4cc] px-5 py-3 text-xs text-[#b45309]">対象が {{ $limit }} 件を超えています。条件を絞ってください（先頭の {{ $limit }} 件を出しています）。</p>
                @endif
                <div class="overflow-x-auto">
                    <table class="w-full border-collapse text-sm">
                        <thead>
                            <tr class="border-b border-[#c0c4cc] text-left whitespace-nowrap text-[#565d6b]">
                                <th class="px-5 py-3 font-semibold">
                                    <label class="flex items-center gap-2">
                                        <input type="checkbox" x-model="all" x-on:change="$root.querySelectorAll('input[name=\'order_ids[]\']').forEach((box) => box.checked = all)">
                                        すべて選ぶ
                                    </label>
                                </th>
                                <th class="px-5 py-3 font-semibold">受注番号</th>
                                <th class="px-5 py-3 font-semibold">得意先</th>
                                <th class="px-5 py-3 font-semibold">納期</th>
                                <th class="px-5 py-3 font-semibold">届け先</th>
                                <th class="px-5 py-3 font-semibold">指示する内容</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($rows as $row)
                                @php
                                    $order = $row['order'];
                                    $summary = $row['summary'];
                                    $address = $order->deliveryAddress ?? $order->customer?->deliveryAddresses->firstWhere('is_default', true);
                                @endphp
                                <tr class="border-b border-[#eef0f3] bg-white last:border-0">
                                    <td class="px-5 py-3">
                                        <input type="checkbox" name="order_ids[]" value="{{ $order->id }}" checked>
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-3 font-mono">
                                        <a href="{{ route('orders.show', $order) }}" class="text-[#2563eb] hover:underline">{{ $order->order_no }}</a>
                                    </td>
                                    <td class="px-5 py-3">{{ $order->customer?->name }}</td>
                                    <td class="whitespace-nowrap px-5 py-3">{{ $order->delivery_date?->format('Y/m/d') ?? '—' }}</td>
                                    <td class="px-5 py-3">{{ $address?->name ?? '得意先の住所' }}</td>
                                    <td class="whitespace-nowrap px-5 py-3">
                                        {{ $summary['lines'] }}行（合計 {{ \App\Support\Decimal::formatQuantity($summary['total']) }}）
                                        @if ($summary['expired'] > 0)
                                            <span class="text-[#b91c1c]">期限切れのロット {{ $summary['expired'] }} 行は除く</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="px-5 py-6 text-center text-sm text-[#8a90a0]">出荷指示を作れる受注がありません。</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </form>
    @endif
</x-app-layout>
