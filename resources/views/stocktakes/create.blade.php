<x-app-layout title="棚卸の開始" :narrow="true">

    <a href="{{ route('stocktakes.index') }}" class="mb-3 inline-block text-sm text-[#565d6b] hover:underline">&larr; 棚卸一覧に戻る</a>

    <div class="mb-4">
        <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">在庫管理 ／ 棚卸</p>
        <h1 class="text-[22px] font-bold tracking-tight">棚卸の開始</h1>
    </div>

    @if (session('error'))
        <x-alert tone="error">{{ session('error') }}</x-alert>
    @endif

    {{-- 確認の文の倉庫名は、押した時点で選ばれている倉庫から読む（入力エラーで戻って選ばれたままのときも出るように。2026-11-23）。 --}}
    <form method="POST" action="{{ route('stocktakes.store') }}" x-data
        x-on:submit="if (! confirm(`${$refs.warehouse.selectedOptions[0]?.dataset.name || 'この倉庫'}の棚卸を開始します。確定または取りやめまで、この倉庫の在庫は動かせなくなります。よろしいですか？`)) $event.preventDefault()">
        @csrf

        <div class="mb-6 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
            <div class="mb-4 grid grid-cols-2 gap-4">
                <div>
                    <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">棚卸日</p>
                    {{-- 棚卸日は開始した日（当日）。入力させない。 --}}
                    <p class="flex h-9 items-center text-sm">{{ now()->format('Y/m/d') }}</p>
                </div>
                <div>
                    <label for="warehouse-id" class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">倉庫 <span class="text-[#b91c1c]">*</span></label>
                    <select id="warehouse-id" name="warehouse_id" x-ref="warehouse" class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                        <option value="">選択してください</option>
                        @foreach ($warehouses as $warehouse)
                            <option value="{{ $warehouse->id }}" data-name="{{ $warehouse->name }}" @selected((string) old('warehouse_id') === (string) $warehouse->id)>
                                {{ $warehouse->code }}：{{ $warehouse->name }}@if ($warehouse->isDefective())（不良品）@endif
                            </option>
                        @endforeach
                    </select>
                    @error('warehouse_id')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
            </div>

            <div class="mb-4">
                <label for="note" class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">備考</label>
                <textarea id="note" name="note" rows="2" maxlength="500"
                    class="w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 py-2 text-sm">{{ old('note') }}</textarea>
                @error('note')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
            </div>

            <p class="text-sm font-semibold text-[#b91c1c]">開始すると、確定または取りやめまで、この倉庫の入庫・出荷・在庫調整・移動・返品の入庫ができなくなります。</p>
        </div>

        <div class="flex gap-2">
            <button type="submit" class="inline-flex h-9 items-center justify-center rounded-md bg-[#b91c1c] px-4 text-sm font-semibold text-white">開始する</button>
            <a href="{{ route('stocktakes.index') }}" class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">戻る</a>
        </div>
    </form>
</x-app-layout>
