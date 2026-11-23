@php
    // 着いた数の初期値は出した数（入力エラーで戻ったときは入力した値）。差のある行は、差を赤字で即時に出す（画面内のみ）。
    $rows = $transfer->details->map(fn ($detail) => [
        'id' => $detail->id,
        'quantity' => \App\Support\Decimal::trimTrailingZeros((string) $detail->quantity),
        'arrived' => (string) old("details.{$detail->id}.arrived_quantity", \App\Support\Decimal::trimTrailingZeros((string) $detail->quantity)),
        'reason' => (string) old("details.{$detail->id}.shortage_reason", ''),
    ])->values()->all();
@endphp

<x-app-layout title="移動の着荷確定">

    <a href="{{ route('inventory-transfers.show', $transfer) }}" class="mb-3 inline-block text-sm text-[#565d6b] hover:underline">&larr; 移動詳細に戻る</a>

    <div class="mb-4">
        <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">在庫管理 ／ 倉庫間移動</p>
        <h1 class="text-[22px] font-bold tracking-tight">移動の着荷確定</h1>
    </div>

    @if (session('error'))
        <x-alert tone="error">{{ session('error') }}</x-alert>
    @endif

    @if ($errors->any())
        <x-alert tone="error">入力内容を確認してください。</x-alert>
    @endif

    <form method="POST" action="{{ route('inventory-transfers.arrival.update', $transfer) }}"
        x-data="{
            rows: @js($rows),
            shortage(row) {
                const diff = Number(row.quantity) - Number(row.arrived === '' ? 0 : row.arrived);
                return diff > 0 ? Math.round(diff * 100) / 100 : 0;
            },
            hasShortage() {
                return this.rows.some((row) => this.shortage(row) > 0);
            },
        }"
        x-on:submit="if (hasShortage() && ! confirm('着いた数が少ない行があります。差は在庫調整（移動差異）として記録します。よろしいですか？')) $event.preventDefault()">
        @csrf
        @method('PATCH')
        {{-- 画面を開いた時点のバージョン。着荷確定のときに一致しなければ競合として扱う。 --}}
        <input type="hidden" name="version" value="{{ old('version', $transfer->version) }}">

        <div class="mb-4 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
            <div class="grid grid-cols-4 gap-4">
                <div>
                    <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">移動番号</p>
                    <p class="flex h-9 items-center font-mono text-sm">{{ $transfer->transfer_no }}</p>
                </div>
                <div>
                    <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">移動元 → 移動先</p>
                    <p class="flex h-9 items-center text-sm">{{ $transfer->fromWarehouse?->name }} → {{ $transfer->toWarehouse?->name }}</p>
                </div>
                <div>
                    <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">出庫日</p>
                    <p class="flex h-9 items-center text-sm">{{ $transfer->transfer_date?->format('Y/m/d') }}</p>
                </div>
                <div>
                    <label for="arrival-date" class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">着荷日 <span class="text-[#b91c1c]">*</span></label>
                    <input type="date" id="arrival-date" name="arrival_date" value="{{ old('arrival_date', now()->format('Y-m-d')) }}"
                        class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                    @error('arrival_date')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
            </div>
        </div>

        <div class="mb-4 overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
            <div class="border-b border-[#c0c4cc] px-[26px] py-4">
                <p class="text-[15px] font-bold">明細</p>
                <p class="mt-1 text-xs text-[#8a90a0]">着いた数を入れてください。出した数より少ない行は、差の理由（破損・紛失）を選びます。差は在庫調整（移動差異）として記録します。</p>
            </div>
            @error('details')<p class="px-[26px] pt-4 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-sm">
                    <thead>
                        <tr class="border-b border-[#c0c4cc] text-left whitespace-nowrap text-[#565d6b]">
                            <th class="px-3 py-3 font-semibold">行</th>
                            <th class="px-3 py-3 font-semibold">商品</th>
                            <th class="px-3 py-3 font-semibold">ロット</th>
                            <th class="px-3 py-3 text-right font-semibold">出した数</th>
                            <th class="px-3 py-3 font-semibold">着いた数 <span class="text-[#b91c1c]">*</span></th>
                            <th class="px-3 py-3 font-semibold">差の理由</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($transfer->details as $index => $detail)
                            <tr class="border-b border-[#eef0f3] align-top last:border-0">
                                <td class="px-3 py-3"><div class="flex h-9 items-center">{{ $detail->line_no }}</div></td>
                                <td class="px-3 py-3"><div class="flex h-9 items-center">{{ $detail->product?->code }} {{ $detail->product?->name }}</div></td>
                                <td class="px-3 py-3">
                                    <div class="flex h-9 items-center whitespace-nowrap">
                                        @if ($detail->lot)
                                            {{ $detail->lot->lot_no }}<span class="ml-1 text-xs text-[#8a90a0]">（期限 {{ $detail->lot->expiry_date?->format('Y-m-d') ?? 'なし' }}）</span>
                                        @else
                                            <span class="text-[#8a90a0]">—</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="px-3 py-3"><div class="flex h-9 items-center justify-end whitespace-nowrap">{{ \App\Support\Decimal::formatQuantity((string) $detail->quantity) }} {{ $detail->product?->unit }}</div></td>
                                <td class="px-3 py-3">
                                    <div class="flex items-center gap-3 whitespace-nowrap">
                                        {{-- ブラウザの吹き出しで止めないよう step="any" にし、min・max は付けない（範囲はサーバーが確かめる）。 --}}
                                        <input type="number" step="any" name="details[{{ $detail->id }}][arrived_quantity]" x-model="rows[{{ $index }}].arrived"
                                            class="h-9 w-[110px] rounded-md border border-[#c0c4cc] bg-white px-2 text-right text-sm">
                                        <span class="text-sm text-[#565d6b]">{{ $detail->product?->unit }}</span>
                                        <span x-show="shortage(rows[{{ $index }}]) > 0" x-cloak class="text-sm font-semibold text-[#b91c1c]" x-text="`差 −${shortage(rows[{{ $index }}])}`"></span>
                                    </div>
                                    @error("details.{$detail->id}.arrived_quantity")<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                                </td>
                                <td class="px-3 py-3">
                                    {{-- 少なくないときは送信しない（無効にする）。 --}}
                                    <select name="details[{{ $detail->id }}][shortage_reason]" x-model="rows[{{ $index }}].reason"
                                        x-bind:disabled="shortage(rows[{{ $index }}]) <= 0"
                                        class="h-9 w-[140px] rounded-md border border-[#c0c4cc] bg-white px-2 text-sm disabled:cursor-not-allowed disabled:bg-[#f5f7fa]">
                                        <option value="">選択してください</option>
                                        @foreach (\App\Enums\AdjustmentReason::shortageReasons() as $reason)
                                            <option value="{{ $reason->value }}">{{ $reason->label() }}</option>
                                        @endforeach
                                    </select>
                                    @error("details.{$detail->id}.shortage_reason")<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="flex gap-2">
            <button type="submit" class="inline-flex h-9 items-center justify-center rounded-md bg-[#2563eb] px-4 text-sm font-semibold text-white">着荷確定</button>
            <a href="{{ route('inventory-transfers.show', $transfer) }}" class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">戻る</a>
        </div>
    </form>
</x-app-layout>
