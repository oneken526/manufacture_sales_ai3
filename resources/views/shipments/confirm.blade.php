@php
    use App\Support\Decimal;

    // 確定数の初期値は指示数（入力エラーで戻ったときは入力した値）。指示より少ない行は「残り n は引当のまま受注に残ります」を出す。
    $rows = $shipment->details->map(fn ($detail) => [
        'instructed' => Decimal::trimTrailingZeros((string) $detail->instructed_quantity),
        'quantity' => (string) old("lines.{$detail->id}.quantity", Decimal::trimTrailingZeros((string) $detail->instructed_quantity)),
    ])->values()->all();
@endphp

<x-app-layout title="出荷確定">

    <a href="{{ route('shipments.show', $shipment) }}" class="mb-3 inline-block text-sm text-[#565d6b] hover:underline">&larr; 出荷詳細に戻る</a>

    <div class="mb-4">
        <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">出荷 ／ 出荷確定</p>
        <h1 class="text-[22px] font-bold tracking-tight">出荷確定</h1>
    </div>

    {{-- 棚卸中の倉庫は確定できない（ボタンは出す。押すとサービスで止まる。design_shipment.html「出荷確定」）。 --}}
    @if ($stocktake !== null)
        <x-alert tone="error">この倉庫は棚卸中のため、出荷確定できません（棚卸番号 {{ $stocktake->stocktake_no }}）。</x-alert>
    @endif

    @if (session('error'))
        <x-alert tone="error">{{ session('error') }}</x-alert>
    @endif

    @if ($errors->any())
        <x-alert tone="error">入力内容を確認してください。</x-alert>
    @endif

    <form method="POST" action="{{ route('shipments.confirmation.store', $shipment) }}"
        x-data="{
            rows: @js($rows),
            rest(row) {
                const diff = Number(row.instructed) - Number(row.quantity === '' ? 0 : row.quantity);
                return diff > 0 ? Math.round(diff * 100) / 100 : 0;
            },
        }"
        onsubmit="return confirm('出荷を確定します。在庫が減ります。指示より少ない行の残りは引当のまま受注に残ります。よろしいですか？');">
        @csrf
        <input type="hidden" name="version" value="{{ old('version', $shipment->version) }}">

        <div class="mb-4 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
            <div class="grid grid-cols-4 gap-4">
                <div>
                    <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">出荷番号</p>
                    <p class="flex h-9 items-center font-mono text-sm">{{ $shipment->shipment_no }}</p>
                </div>
                <div>
                    <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">受注番号・得意先</p>
                    <p class="flex h-9 items-center text-sm"><span class="font-mono">{{ $shipment->order?->order_no }}</span>　{{ $shipment->order?->customer?->name }}</p>
                </div>
                <div>
                    <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">倉庫・出荷予定日</p>
                    <p class="flex h-9 items-center text-sm">{{ $shipment->warehouse?->name }}　{{ $shipment->planned_shipment_date?->format('Y/m/d') }}</p>
                </div>
                <div>
                    <label for="shipment-date" class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">出荷日 <span class="text-[#b91c1c]">*</span></label>
                    <input type="date" id="shipment-date" name="shipment_date" value="{{ old('shipment_date', now()->format('Y-m-d')) }}"
                        class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                    @error('shipment_date')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
            </div>
        </div>

        <div class="mb-4 overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
            <div class="border-b border-[#c0c4cc] px-[26px] py-4">
                <p class="text-[15px] font-bold">明細</p>
                <p class="mt-1 text-xs text-[#8a90a0]">実際に出した数を入れてください。指示より少ない行の残りは、引当のまま受注に残り、次の出荷指示で出します。出せなかった行は0を入れます。</p>
            </div>
            @error('lines')<p class="px-[26px] pt-4 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-sm">
                    <thead>
                        <tr class="border-b border-[#c0c4cc] text-left whitespace-nowrap text-[#565d6b]">
                            <th class="px-3 py-3 font-semibold">行</th>
                            <th class="px-3 py-3 font-semibold">商品</th>
                            <th class="px-3 py-3 font-semibold">ロット</th>
                            <th class="px-3 py-3 font-semibold">賞味期限</th>
                            <th class="px-3 py-3 text-right font-semibold">指示数</th>
                            <th class="px-3 py-3 font-semibold">確定数 <span class="text-[#b91c1c]">*</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($shipment->details as $index => $detail)
                            @php $lot = $detail->inventory?->lot; @endphp
                            <tr class="border-b border-[#eef0f3] align-top last:border-0">
                                <td class="px-3 py-3"><div class="flex h-9 items-center">{{ $detail->line_no }}</div></td>
                                <td class="px-3 py-3"><div class="flex h-9 items-center">{{ $detail->orderDetail?->product?->code }} {{ $detail->orderDetail?->product_name }}</div></td>
                                <td class="px-3 py-3"><div class="flex h-9 items-center font-mono">{{ $lot?->lot_no ?? '—' }}</div></td>
                                <td class="px-3 py-3">
                                    <div class="flex h-9 items-center gap-2 whitespace-nowrap">
                                        <span>{{ $lot?->expiry_date?->format('Y/m/d') ?? '—' }}</span>
                                        <x-lot-expiry-badge :lot="$lot" />
                                    </div>
                                </td>
                                <td class="px-3 py-3"><div class="flex h-9 items-center justify-end whitespace-nowrap">{{ Decimal::formatQuantity((string) $detail->instructed_quantity) }} {{ $detail->orderDetail?->unit }}</div></td>
                                <td class="px-3 py-3">
                                    <div class="flex items-center gap-3 whitespace-nowrap">
                                        <input type="number" step="any" name="lines[{{ $detail->id }}][quantity]" x-model="rows[{{ $index }}].quantity"
                                            class="h-9 w-[110px] rounded-md border border-[#c0c4cc] bg-white px-2 text-right text-sm">
                                        <span class="text-sm text-[#565d6b]">{{ $detail->orderDetail?->unit }}</span>
                                        <span x-show="rest(rows[{{ $index }}]) > 0" x-cloak class="text-sm text-[#b45309]" x-text="`残り ${rest(rows[{{ $index }}])} は引当のまま受注に残ります`"></span>
                                    </div>
                                    @error("lines.{$detail->id}.quantity")<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="flex gap-2">
            <button type="submit" class="inline-flex h-9 items-center justify-center rounded-md bg-[#2563eb] px-4 text-sm font-semibold text-white">出荷確定</button>
            <a href="{{ route('shipments.show', $shipment) }}" class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">戻る</a>
        </div>
    </form>
</x-app-layout>
