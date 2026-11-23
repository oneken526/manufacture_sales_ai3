@php
    use App\Support\StockDocumentForm;

    $alpineConfig = [
        'rows' => StockDocumentForm::rows(StockDocumentForm::TRANSFER_FIELDS, old('details')),
        'rowErrors' => StockDocumentForm::rowErrors($errors->getBag('default')),
        'products' => $products,
        'blankRow' => StockDocumentForm::TRANSFER_FIELDS,
        'lotOptions' => $lotOptions,
        'stocks' => $stocks,
        // ロットの並びと「移動元の数」の参考は、移動元の倉庫で見る。
        'warehouseId' => (string) old('from_warehouse_id'),
        'lotOptionMode' => 'transfer',
    ];
@endphp

<x-app-layout title="移動の出庫">

    <a href="{{ route('inventory-transfers.index') }}" class="mb-3 inline-block text-sm text-[#565d6b] hover:underline">&larr; 移動一覧に戻る</a>

    <div class="mb-4">
        <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">在庫管理 ／ 倉庫間移動</p>
        <h1 class="text-[22px] font-bold tracking-tight">移動の出庫</h1>
    </div>

    @if (session('error'))
        <x-alert tone="error">{{ session('error') }}</x-alert>
    @endif

    @if ($errors->any())
        <x-alert tone="error">入力内容を確認してください。</x-alert>
    @endif

    <form method="POST" action="{{ route('inventory-transfers.store') }}" x-data="stockDocumentForm(@js($alpineConfig))">
        @csrf

        <div class="mb-4 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
            <p class="mb-4 text-[15px] font-bold">移動</p>

            <div class="mb-4 grid grid-cols-4 gap-4">
                <div>
                    <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">移動番号</p>
                    <p class="flex h-9 items-center font-mono text-sm text-[#8a90a0]">（保存時に採番されます）</p>
                </div>
                <div>
                    <label for="transfer-date" class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">出庫日 <span class="text-[#b91c1c]">*</span></label>
                    <input type="date" id="transfer-date" name="transfer_date" value="{{ old('transfer_date', now()->format('Y-m-d')) }}"
                        class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                    @error('transfer_date')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="from-warehouse-id" class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">移動元 <span class="text-[#b91c1c]">*</span></label>
                    <select id="from-warehouse-id" name="from_warehouse_id" x-model="warehouseId" class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                        <option value="">選択してください</option>
                        @foreach ($warehouses as $warehouse)
                            <option value="{{ $warehouse->id }}" @selected((string) old('from_warehouse_id') === (string) $warehouse->id)>
                                {{ $warehouse->code }}：{{ $warehouse->name }}@if ($warehouse->isDefective())（不良品）@endif
                            </option>
                        @endforeach
                    </select>
                    @error('from_warehouse_id')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="to-warehouse-id" class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">移動先 <span class="text-[#b91c1c]">*</span></label>
                    <select id="to-warehouse-id" name="to_warehouse_id" class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                        <option value="">選択してください</option>
                        @foreach ($warehouses as $warehouse)
                            <option value="{{ $warehouse->id }}" @selected((string) old('to_warehouse_id') === (string) $warehouse->id)>
                                {{ $warehouse->code }}：{{ $warehouse->name }}@if ($warehouse->isDefective())（不良品）@endif
                            </option>
                        @endforeach
                    </select>
                    @error('to_warehouse_id')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
            </div>

            <div>
                <label for="note" class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">備考</label>
                <textarea id="note" name="note" rows="2" maxlength="500"
                    class="w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 py-2 text-sm">{{ old('note') }}</textarea>
                <p class="mt-1 text-xs text-[#8a90a0]">運送会社・送り状の番号などを書く欄です（500文字まで）。</p>
                @error('note')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
            </div>
        </div>

        <div class="mb-4 overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
            <div class="flex items-center justify-between border-b border-[#c0c4cc] px-[26px] py-4">
                <div>
                    <p class="text-[15px] font-bold">明細</p>
                    <p class="mt-1 text-xs text-[#8a90a0]">出せる数は移動元の有効在庫までです（保存のときに改めて確かめます）。ロットは移動元に在庫のあるものを期限の近い順に出します。移動先の在庫は着荷確定で増えます。</p>
                </div>
                <button type="button" x-on:click="addRow()" class="inline-flex h-9 shrink-0 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">行を追加</button>
            </div>

            @error('details')<p class="px-[26px] pt-4 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror

            <x-stock-detail-rows mode="transfer" />
        </div>

        <div class="flex gap-2">
            <button type="submit" class="inline-flex h-9 items-center justify-center rounded-md bg-[#b91c1c] px-4 text-sm font-semibold text-white">出庫する</button>
            <a href="{{ route('inventory-transfers.index') }}" class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">戻る</a>
        </div>
    </form>

    @include('partials.stock-form-script')
</x-app-layout>
