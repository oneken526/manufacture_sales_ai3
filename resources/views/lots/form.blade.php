<x-app-layout title="ロットの期限の訂正" :narrow="true">

    <a href="{{ route('lots.show', $lot) }}" class="mb-3 inline-block text-sm text-[#565d6b] hover:underline">&larr; ロット詳細に戻る</a>

    <div class="mb-4">
        <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">在庫管理 ／ ロット</p>
        <h1 class="text-[22px] font-bold tracking-tight">ロットの期限の訂正</h1>
    </div>

    @if (session('error'))
        <x-alert tone="error">{{ session('error') }}</x-alert>
    @endif

    <div class="mb-5 rounded-r-md border-l-2 border-[#b45309] bg-[#b45309]/10 px-3.5 py-2.5 text-[13px] text-[#565d6b]">
        賞味期限・製造日だけを直せます。商品・ロット番号は変えられません。在庫の数は変わりません。
    </div>

    <form method="POST" action="{{ route('lots.update', $lot) }}">
        @csrf
        @method('PUT')

        <div class="mb-6 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
            <div class="mb-4 grid grid-cols-2 gap-4">
                <div>
                    <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">商品</p>
                    <p class="flex h-9 items-center text-sm">{{ $lot->product?->code }}：{{ $lot->product?->name }}</p>
                </div>
                <div>
                    <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">ロット番号</p>
                    <p class="flex h-9 items-center font-mono text-sm">{{ $lot->lot_no }}</p>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label for="expiry_date" class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">
                        賞味期限@if ($lot->product?->expiry_required) <span class="text-[#b91c1c]">*</span>@endif
                    </label>
                    <input type="date" id="expiry_date" name="expiry_date" value="{{ old('expiry_date', $lot->expiry_date?->format('Y-m-d')) }}"
                        class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                    @error('expiry_date')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="manufactured_date" class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">製造日</label>
                    <input type="date" id="manufactured_date" name="manufactured_date" value="{{ old('manufactured_date', $lot->manufactured_date?->format('Y-m-d')) }}"
                        class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                    @error('manufactured_date')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
            </div>
        </div>

        <div class="flex gap-2">
            <button type="submit" class="inline-flex h-9 items-center justify-center rounded-md bg-[#b91c1c] px-4 text-sm font-semibold text-white">保存する</button>
            <a href="{{ route('lots.show', $lot) }}" class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">戻る</a>
        </div>
    </form>
</x-app-layout>
