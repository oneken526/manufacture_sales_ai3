@php
    use App\Enums\AdjustmentReason;
    use App\Support\StockDocumentForm;

    $alpineConfig = [
        'rows' => StockDocumentForm::rows(StockDocumentForm::ADJUSTMENT_FIELDS, old('details'), $initialRows),
        'rowErrors' => StockDocumentForm::rowErrors($errors->getBag('default')),
        'products' => $products,
        'blankRow' => StockDocumentForm::ADJUSTMENT_FIELDS,
        'lotOptions' => $lotOptions,
        'stocks' => $stocks,
        'warehouseId' => (string) old('warehouse_id', $initialWarehouseId),
        'reason' => (string) old('reason'),
        // 増やせる理由（画面の「増」の有効・無効。サーバーも同じ AdjustmentReason の判定で確かめる）。
        'increaseReasons' => collect(AdjustmentReason::cases())->filter(fn ($reason) => $reason->allowsIncrease())->map->value->values()->all(),
    ];
@endphp

<x-app-layout title="在庫調整の登録">

    <a href="{{ route('inventory-adjustments.index') }}" class="mb-3 inline-block text-sm text-[#565d6b] hover:underline">&larr; 在庫調整一覧に戻る</a>

    <div class="mb-4">
        <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">在庫管理 ／ 在庫調整</p>
        <h1 class="text-[22px] font-bold tracking-tight">在庫調整の登録</h1>
    </div>

    @if (session('error'))
        <x-alert tone="error">{{ session('error') }}</x-alert>
    @endif

    @if ($errors->any())
        <x-alert tone="error">入力内容を確認してください。</x-alert>
    @endif

    <form method="POST" action="{{ route('inventory-adjustments.store') }}" x-data="stockDocumentForm(@js($alpineConfig))">
        @csrf

        <div class="mb-4 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
            <p class="mb-4 text-[15px] font-bold">在庫調整</p>

            <div class="mb-4 grid grid-cols-4 gap-4">
                <div>
                    <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">調整番号</p>
                    <p class="flex h-9 items-center font-mono text-sm text-[#8a90a0]">（保存時に採番されます）</p>
                </div>
                <div>
                    <label for="adjustment-date" class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">調整日 <span class="text-[#b91c1c]">*</span></label>
                    <input type="date" id="adjustment-date" name="adjustment_date" value="{{ old('adjustment_date', now()->format('Y-m-d')) }}"
                        class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                    @error('adjustment_date')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="warehouse-id" class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">倉庫 <span class="text-[#b91c1c]">*</span></label>
                    {{-- 自社の有効な倉庫（通常・不良品の両方）。選んだ倉庫に在庫のあるロットを先に並べ、現在の数を出す。 --}}
                    <select id="warehouse-id" name="warehouse_id" x-model="warehouseId" class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                        <option value="">選択してください</option>
                        @foreach ($warehouses as $warehouse)
                            <option value="{{ $warehouse->id }}" @selected((string) old('warehouse_id', $initialWarehouseId) === (string) $warehouse->id)>
                                {{ $warehouse->code }}：{{ $warehouse->name }}@if ($warehouse->isDefective())（不良品）@endif
                            </option>
                        @endforeach
                    </select>
                    @error('warehouse_id')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="reason" class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">理由 <span class="text-[#b91c1c]">*</span></label>
                    {{-- 移動差異は選択肢に出さない（差異は着荷確定が作る）。減だけの理由では、明細の「増」を選べない。 --}}
                    <select id="reason" name="reason" x-model="reason" x-on:change="onReasonChange()" class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                        <option value="">選択してください</option>
                        @foreach (AdjustmentReason::cases() as $reason)
                            <option value="{{ $reason->value }}" @selected((string) old('reason') === (string) $reason->value)>
                                {{ $reason->label() }}{{ $reason->allowsIncrease() ? '（増・減）' : '（減だけ）' }}
                            </option>
                        @endforeach
                    </select>
                    @error('reason')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
            </div>

            <div>
                <label for="note" class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">
                    備考 <span x-show="String(reason) === '{{ AdjustmentReason::Other->value }}'" x-cloak class="text-[#b91c1c]">*</span>
                </label>
                <textarea id="note" name="note" rows="2" maxlength="500"
                    class="w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 py-2 text-sm">{{ old('note') }}</textarea>
                <p class="mt-1 text-xs text-[#8a90a0]">理由が「その他」のときは必ず書いてください（500文字まで）。</p>
                @error('note')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
            </div>
        </div>

        <div class="mb-4 overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
            <div class="flex items-center justify-between border-b border-[#c0c4cc] px-[26px] py-4">
                <div>
                    <p class="text-[15px] font-bold">明細</p>
                    <p class="mt-1 text-xs text-[#8a90a0]">減らせる数は、その在庫の有効在庫（実在庫 − 引当残数）までです。現在の数は参考で、保存のときに改めて確かめます。同じ商品・同じロットの行は1行にまとめてください（100行まで）。</p>
                </div>
                <button type="button" x-on:click="addRow()" class="inline-flex h-9 shrink-0 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">行を追加</button>
            </div>

            @error('details')<p class="px-[26px] pt-4 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror

            <x-stock-detail-rows mode="adjustment" />
        </div>

        <div class="flex gap-2">
            <button type="submit" class="inline-flex h-9 items-center justify-center rounded-md bg-[#b91c1c] px-4 text-sm font-semibold text-white">登録する</button>
            <a href="{{ route('inventory-adjustments.index') }}" class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">戻る</a>
        </div>
    </form>

    @include('partials.stock-form-script')
</x-app-layout>
