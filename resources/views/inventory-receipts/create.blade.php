@php
    use App\Support\StockDocumentForm;

    $alpineConfig = [
        'rows' => StockDocumentForm::rows(StockDocumentForm::RECEIPT_FIELDS, old('details')),
        'rowErrors' => StockDocumentForm::rowErrors($errors->getBag('default')),
        'products' => $products,
        'blankRow' => StockDocumentForm::RECEIPT_FIELDS,
        'lotLookupUrl' => route('lots.lookup'),
    ];
    $currentType = (string) old('receipt_type', \App\Enums\ReceiptType::Purchase->value);
@endphp

<x-app-layout title="入庫の登録">

    <a href="{{ route('inventory-receipts.index') }}" class="mb-3 inline-block text-sm text-[#565d6b] hover:underline">&larr; 入庫一覧に戻る</a>

    <div class="mb-4">
        <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">在庫管理 ／ 入庫</p>
        <h1 class="text-[22px] font-bold tracking-tight">入庫の登録</h1>
    </div>

    @if (session('error'))
        <x-alert tone="error">{{ session('error') }}</x-alert>
    @endif

    @if ($errors->any())
        <x-alert tone="error">入力内容を確認してください。</x-alert>
    @endif

    <form method="POST" action="{{ route('inventory-receipts.store') }}" x-data="stockDocumentForm(@js($alpineConfig))">
        @csrf

        <div class="mb-4 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
            <p class="mb-4 text-[15px] font-bold">入庫</p>

            <div class="mb-4 grid grid-cols-3 gap-4">
                <div>
                    <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">入庫番号</p>
                    <p class="flex h-9 items-center font-mono text-sm text-[#8a90a0]">（保存時に採番されます）</p>
                </div>
                <div>
                    <label for="receipt-date" class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">入庫日 <span class="text-[#b91c1c]">*</span></label>
                    <input type="date" id="receipt-date" name="receipt_date" value="{{ old('receipt_date', now()->format('Y-m-d')) }}"
                        class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                    @error('receipt_date')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="warehouse-id" class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">倉庫 <span class="text-[#b91c1c]">*</span></label>
                    {{-- 自社の有効な通常の倉庫だけ（不良品の倉庫には入庫しない。design.html S6）。 --}}
                    <select id="warehouse-id" name="warehouse_id" class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                        <option value="">選択してください</option>
                        @foreach ($warehouses as $warehouse)
                            <option value="{{ $warehouse->id }}" @selected((string) old('warehouse_id') === (string) $warehouse->id)>{{ $warehouse->code }}：{{ $warehouse->name }}</option>
                        @endforeach
                    </select>
                    @error('warehouse_id')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
            </div>

            <div class="grid grid-cols-3 gap-4">
                <div>
                    <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">区分 <span class="text-[#b91c1c]">*</span></p>
                    <div class="flex flex-wrap gap-4">
                        @foreach (\App\Enums\ReceiptType::options() as $value => $label)
                            <label class="flex h-9 items-center gap-2 text-sm">
                                <input type="radio" name="receipt_type" value="{{ $value }}" @checked($currentType === (string) $value)>
                                {{ $label }}
                            </label>
                        @endforeach
                    </div>
                    @error('receipt_type')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
                <div class="col-span-2">
                    <label for="note" class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">備考</label>
                    <textarea id="note" name="note" rows="2" maxlength="500"
                        class="w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 py-2 text-sm">{{ old('note') }}</textarea>
                    <p class="mt-1 text-xs text-[#8a90a0]">仕入れ先・納品書の番号などを書く欄です（500文字まで）。</p>
                    @error('note')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
            </div>
        </div>

        <div class="mb-4 overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
            <div class="flex items-center justify-between border-b border-[#c0c4cc] px-[26px] py-4">
                <div>
                    <p class="text-[15px] font-bold">明細</p>
                    <p class="mt-1 text-xs text-[#8a90a0]">ロット管理する商品の行だけ、ロット番号・賞味期限・製造日を入力できます。同じ商品・同じロット番号の行は1行にまとめてください（100行まで）。</p>
                </div>
                <button type="button" x-on:click="addRow()" class="inline-flex h-9 shrink-0 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">行を追加</button>
            </div>

            @error('details')<p class="px-[26px] pt-4 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror

            <x-stock-detail-rows mode="receipt" />
        </div>

        <div class="flex gap-2">
            <button type="submit" class="inline-flex h-9 items-center justify-center rounded-md bg-[#b91c1c] px-4 text-sm font-semibold text-white">登録する</button>
            <a href="{{ route('inventory-receipts.index') }}" class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">戻る</a>
        </div>
    </form>

    @include('partials.stock-form-script')
</x-app-layout>
