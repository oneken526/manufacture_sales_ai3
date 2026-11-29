@php
    use App\Enums\ReturnCondition;
    use App\Enums\ReturnReason;
    use App\Services\Fulfillment\ReturnRecorder;
    use App\Support\Decimal;

    // 行ごとの初期値（入力エラーで戻ったときは入力した値）。良品／不良品を変えると、入れる倉庫の選択肢と初期値が入れ替わる。
    $rows = $lines->map(function ($detail) use ($defaultGoodWarehouseId, $defaultDefectiveWarehouseId) {
        $condition = (int) old("lines.{$detail->id}.condition", ReturnCondition::Good->value);

        return [
            'id' => $detail->id,
            'quantity' => (string) old("lines.{$detail->id}.quantity", ''),
            'condition' => (string) $condition,
            'warehouse_id' => (string) old("lines.{$detail->id}.warehouse_id", $condition === ReturnCondition::Defective->value ? $defaultDefectiveWarehouseId : $defaultGoodWarehouseId),
        ];
    })->values()->all();
@endphp

<x-app-layout title="返品の登録">

    <a href="{{ route('shipments.show', $shipment) }}" class="mb-3 inline-block text-sm text-[#565d6b] hover:underline">&larr; 出荷詳細に戻る</a>

    <div class="mb-4">
        <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">出荷 ／ 返品</p>
        <h1 class="text-[22px] font-bold tracking-tight">返品の登録</h1>
    </div>

    @if (session('error'))
        <x-alert tone="error">{{ session('error') }}</x-alert>
    @endif

    @if ($errors->any())
        <x-alert tone="error">入力内容を確認してください。</x-alert>
    @endif

    <form method="POST" action="{{ route('shipments.returns.store', $shipment) }}"
        x-data="{
            rows: @js($rows),
            reason: @js((string) old('reason', '')),
            good: @js($goodWarehouses),
            defective: @js($defectiveWarehouses),
            defaultGood: @js((string) $defaultGoodWarehouseId),
            defaultDefective: @js((string) ($defaultDefectiveWarehouseId ?? '')),
            other: @js((string) ReturnReason::Other->value),
            optionsFor(row) { return row.condition === @js((string) ReturnCondition::Defective->value) ? this.defective : this.good; },
            onConditionChange(row) { row.warehouse_id = row.condition === @js((string) ReturnCondition::Defective->value) ? this.defaultDefective : this.defaultGood; },
        }">
        @csrf

        <div class="mb-4 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
            <div class="mb-4 grid grid-cols-4 gap-4">
                <div>
                    <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">元の出荷</p>
                    <p class="flex h-9 items-center text-sm"><span class="font-mono">{{ $shipment->shipment_no }}</span>　出荷日 {{ $shipment->shipment_date?->format('Y/m/d') }}</p>
                </div>
                <div>
                    <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">受注番号・得意先</p>
                    <p class="flex h-9 items-center text-sm"><span class="font-mono">{{ $shipment->order?->order_no }}</span>　{{ $shipment->order?->customer?->name }}</p>
                </div>
                <div>
                    <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">届け先</p>
                    <p class="flex h-9 items-center text-sm">{{ $shipment->deliveryAddress?->name ?? '得意先の住所' }}</p>
                </div>
                <div>
                    <label for="return-date" class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">返品日 <span class="text-[#b91c1c]">*</span></label>
                    <input type="date" id="return-date" name="return_date" value="{{ old('return_date', now()->format('Y-m-d')) }}"
                        class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                    @error('return_date')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
            </div>

            <div class="grid grid-cols-4 gap-4">
                <div>
                    <label for="reason" class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">理由 <span class="text-[#b91c1c]">*</span></label>
                    <select id="reason" name="reason" x-model="reason" class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                        <option value="">選択してください</option>
                        @foreach (ReturnReason::options() as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('reason')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
                <div class="col-span-3">
                    {{-- 理由が「その他」のときだけ必須（ラベルの「 *」を理由に合わせて出し分ける）。 --}}
                    <label for="note" class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">備考 <span x-show="reason === other" x-cloak class="text-[#b91c1c]">*</span></label>
                    <input type="text" id="note" name="note" value="{{ old('note') }}" maxlength="500"
                        class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                    @error('note')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
            </div>
        </div>

        <div class="mb-4 overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
            <div class="border-b border-[#c0c4cc] px-[26px] py-4">
                <p class="text-[15px] font-bold">明細</p>
                <p class="mt-1 text-xs text-[#8a90a0]">戻ってきた数を入れ、良品か不良品かを選びます。良品は通常の倉庫、不良品は不良品の倉庫に、元のロットで入ります。元の受注は変わりません。</p>
            </div>
            @error('lines')<p class="px-[26px] pt-4 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-sm">
                    <thead>
                        <tr class="border-b border-[#c0c4cc] text-left whitespace-nowrap text-[#565d6b]">
                            <th class="px-3 py-3 font-semibold">商品</th>
                            <th class="px-3 py-3 font-semibold">ロット</th>
                            <th class="px-3 py-3 font-semibold">賞味期限</th>
                            <th class="px-3 py-3 text-right font-semibold">確定数</th>
                            <th class="px-3 py-3 text-right font-semibold">返品済み</th>
                            <th class="px-3 py-3 text-right font-semibold">返品できる数</th>
                            <th class="px-3 py-3 font-semibold">返品する数</th>
                            <th class="px-3 py-3 font-semibold">良品／不良品</th>
                            <th class="px-3 py-3 font-semibold">入れる倉庫</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($lines as $index => $detail)
                            @php $lot = $detail->inventory?->lot; @endphp
                            <tr class="border-b border-[#eef0f3] align-top last:border-0">
                                <td class="px-3 py-3"><div class="flex h-9 items-center">{{ $detail->orderDetail?->product?->code }} {{ $detail->orderDetail?->product_name }}</div></td>
                                <td class="px-3 py-3"><div class="flex h-9 items-center font-mono">{{ $lot?->lot_no ?? '—' }}</div></td>
                                <td class="px-3 py-3">
                                    <div class="flex h-9 items-center gap-2 whitespace-nowrap">
                                        <span>{{ $lot?->expiry_date?->format('Y/m/d') ?? '—' }}</span>
                                        <x-lot-expiry-badge :lot="$lot" />
                                    </div>
                                </td>
                                <td class="px-3 py-3"><div class="flex h-9 items-center justify-end">{{ Decimal::formatQuantity((string) $detail->quantity) }}</div></td>
                                <td class="px-3 py-3"><div class="flex h-9 items-center justify-end">{{ Decimal::formatQuantity($detail->returnedQuantity()) }}</div></td>
                                <td class="px-3 py-3"><div class="flex h-9 items-center justify-end">{{ Decimal::formatQuantity(ReturnRecorder::returnableQuantity($detail)) }}</div></td>
                                <td class="px-3 py-3">
                                    <div class="flex items-center gap-2 whitespace-nowrap">
                                        {{-- ブラウザの吹き出しで止めないよう step="any" にし、min・max は付けない（範囲はサーバーが確かめる）。 --}}
                                        <input type="number" step="any" name="lines[{{ $detail->id }}][quantity]" x-model="rows[{{ $index }}].quantity"
                                            class="h-9 w-[100px] rounded-md border border-[#c0c4cc] bg-white px-2 text-right text-sm">
                                        <span class="text-sm text-[#565d6b]">{{ $detail->orderDetail?->unit }}</span>
                                    </div>
                                    @error("lines.{$detail->id}.quantity")<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                                </td>
                                <td class="px-3 py-3">
                                    <div class="flex h-9 items-center gap-4 whitespace-nowrap">
                                        @foreach (ReturnCondition::options() as $value => $label)
                                            <label class="flex items-center gap-2 text-sm">
                                                <input type="radio" name="lines[{{ $detail->id }}][condition]" value="{{ $value }}"
                                                    x-model="rows[{{ $index }}].condition" x-on:change="onConditionChange(rows[{{ $index }}])">
                                                {{ $label }}
                                            </label>
                                        @endforeach
                                    </div>
                                    @error("lines.{$detail->id}.condition")<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                                </td>
                                <td class="px-3 py-3">
                                    <select name="lines[{{ $detail->id }}][warehouse_id]" x-model="rows[{{ $index }}].warehouse_id"
                                        class="h-9 w-[180px] rounded-md border border-[#c0c4cc] bg-white px-2 text-sm">
                                        <option value="">選択してください</option>
                                        <template x-for="warehouse in optionsFor(rows[{{ $index }}])" x-bind:key="warehouse.value">
                                            <option x-bind:value="String(warehouse.value)" x-text="warehouse.label" x-bind:selected="String(warehouse.value) === String(rows[{{ $index }}].warehouse_id)"></option>
                                        </template>
                                    </select>
                                    @error("lines.{$detail->id}.warehouse_id")<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="flex gap-2">
            <button type="submit" class="inline-flex h-9 items-center justify-center rounded-md bg-[#b91c1c] px-4 text-sm font-semibold text-white">登録する</button>
            <a href="{{ route('shipments.show', $shipment) }}" class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">戻る</a>
        </div>
    </form>
</x-app-layout>
