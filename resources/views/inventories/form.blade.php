<x-app-layout title="在庫レコード新規作成" :narrow="true">

    <a href="{{ route('inventories.index') }}" class="mb-3 inline-block text-sm text-[#565d6b] hover:underline">&larr; 在庫一覧に戻る</a>

    <div class="mb-4">
        <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">マスタ管理 ／ 在庫</p>
        <h1 class="text-[22px] font-bold tracking-tight">在庫レコード新規作成</h1>
    </div>

    @if (session('status'))
        <x-alert>{{ session('status') }}</x-alert>
    @endif

    @if (session('error'))
        <x-alert tone="error">{{ session('error') }}</x-alert>
    @endif

    <div class="mb-5 rounded-r-md border-l-2 border-[#b45309] bg-[#b45309]/10 px-3.5 py-2.5 text-[13px] text-[#565d6b]">
        在庫は「商品 × 倉庫」の組み合わせごとに1件だけ登録できます。<strong>数量は0で作成</strong>され、以降は入庫・出庫・引当の処理で更新されます（この画面では数量を入力できません）。<br>
        過去に削除した組み合わせを指定した場合は、その在庫レコードを<strong>復活</strong>させます（数量は0にリセットされ、過去の入出庫履歴はそのまま残ります）。
    </div>

    <form method="POST" action="{{ route('inventories.store') }}">
        @csrf

        <div class="mb-6 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
            <p class="mb-4 text-[15px] font-bold">対象</p>

            <div class="mb-4">
                <label class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">商品 <span class="text-[#b91c1c]">*</span></label>
                <select name="product_id" class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                    <option value="">（選択してください）</option>
                    @foreach ($products as $product)
                        @php
                            $productLabel = $product->code.'：'.$product->name.($product->spec ? '（'.$product->spec.'）' : '');
                        @endphp
                        <option value="{{ $product->id }}" @selected((string) old('product_id') === (string) $product->id)>{{ $productLabel }}</option>
                    @endforeach
                </select>
                @error('product_id')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">倉庫 <span class="text-[#b91c1c]">*</span></label>
                <select name="warehouse_id" class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                    <option value="">（選択してください）</option>
                    @foreach ($warehouses as $warehouse)
                        <option value="{{ $warehouse->id }}" @selected((string) old('warehouse_id') === (string) $warehouse->id)>{{ $warehouse->code }}：{{ $warehouse->name }}</option>
                    @endforeach
                </select>
                @error('warehouse_id')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
            </div>
        </div>

        {{-- 削除は在庫詳細画面に集約している（操作の入口を1箇所にするため）。 --}}
        <div class="flex gap-2">
            <button type="submit" class="inline-flex h-9 items-center justify-center rounded-md bg-[#b91c1c] px-4 text-sm font-semibold text-white">保存する</button>
            <a href="{{ route('inventories.index') }}" class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">キャンセル</a>
        </div>
    </form>
</x-app-layout>
