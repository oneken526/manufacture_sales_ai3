<x-app-layout :title="$product->exists ? '商品編集' : '商品新規登録'" :narrow="true">

    <a href="{{ $product->exists ? route('products.show', $product) : route('products.index') }}" class="mb-3 inline-block text-sm text-[#565d6b] hover:underline">&larr; {{ $product->exists ? '商品詳細に戻る' : '商品一覧に戻る' }}</a>

    <div class="mb-4 flex items-center justify-between">
        <div>
            <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">マスタ管理 ／ 商品マスタ</p>
            <h1 class="text-[22px] font-bold tracking-tight">{{ $product->exists ? '商品編集' : '商品新規登録' }}</h1>
        </div>
        @if ($product->exists)
            @if ($product->is_active)
                <x-badge tone="teal">有効</x-badge>
            @else
                <x-badge tone="muted">販売終了</x-badge>
            @endif
        @endif
    </div>

    @if (session('status'))
        <x-alert>{{ session('status') }}</x-alert>
    @endif

    @if (session('error'))
        <x-alert tone="error">{{ session('error') }}</x-alert>
    @endif

    <div class="mb-5 rounded-r-md border-l-2 border-[#b45309] bg-[#b45309]/10 px-3.5 py-2.5 text-[13px] text-[#565d6b]">
        @if ($product->exists)
            商品コードは伝票明細から参照される識別子です。変更すると影響範囲が広いため、安易に変更しないでください。販売を終了する場合は削除ではなく「無効にする」を使ってください。
        @else
            所属会社はログイン中のユーザーの会社が自動で設定されます。
        @endif
    </div>

    <form method="POST" action="{{ $product->exists ? route('products.update', $product) : route('products.store') }}">
        @csrf
        @if ($product->exists)
            @method('PUT')
        @endif

        <div class="mb-4 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
            <p class="mb-4 text-[15px] font-bold">基本情報</p>

            <div class="mb-4 grid grid-cols-2 gap-4">
                <x-code-field resource="product" label="商品コード" :value="$product->code" />
                <div>
                    <label class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">商品名 <span class="text-[#b91c1c]">*</span></label>
                    <input type="text" name="name" value="{{ old('name', $product->name) }}"
                        class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                    @error('name')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">規格</label>
                    <input type="text" name="spec" value="{{ old('spec', $product->spec) }}" placeholder="例：500ml / A4"
                        class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                    @error('spec')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">単位 <span class="text-[#b91c1c]">*</span></label>
                    <input type="text" name="unit" value="{{ old('unit', $product->unit) }}" placeholder="例：個 / 箱 / kg"
                        class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                    @error('unit')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
            </div>
        </div>

        <div class="mb-4 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
            <p class="mb-1 text-[15px] font-bold">単価・税区分</p>
            <p class="mb-4 text-xs text-[#8a90a0]">標準単価は見積・受注時の基準値です。得意先別・期間別の単価は価格マスタで設定し、そちらが優先されます。</p>

            <div class="mb-4 grid grid-cols-2 gap-4">
                {{-- ブラウザの吹き出しで止めないよう step="any" にし、min は付けない（0以上・小数2桁まではサーバーで確かめる）。 --}}
                <div>
                    <label class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">標準単価</label>
                    <input type="number" name="standard_price" step="any" value="{{ old('standard_price', $product->standard_price) }}"
                        class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                    @error('standard_price')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">仕入単価</label>
                    <input type="number" name="cost_price" step="any" value="{{ old('cost_price', $product->cost_price) }}"
                        class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                    @error('cost_price')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">税区分 <span class="text-[#b91c1c]">*</span></label>
                    <select name="tax_category" class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                        @foreach (\App\Enums\TaxCategory::options() as $value => $label)
                            <option value="{{ $value }}" @selected((string) old('tax_category', $product->tax_category?->value ?? \App\Enums\TaxCategory::Standard->value) === (string) $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('tax_category')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                    {{-- 量り売りの商品だけ、見積・受注の明細の数量に小数を入力できる（2026-11-01 ユーザー判断）。 --}}
                    <div class="mt-2">
                        <x-checkbox-field name="is_sold_by_weight" :checked="$product->is_sold_by_weight ?? false">量り売り（数量に小数を入力できる）</x-checkbox-field>
                    </div>
                    @error('is_sold_by_weight')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">商品カテゴリ</label>
                    <input type="text" name="category" list="product-category-options" value="{{ old('category', $product->category) }}" placeholder="例：文房具"
                        class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                    {{-- カテゴリマスタは持たないため、既存の登録値を入力候補として提示し表記ゆれを抑える。 --}}
                    <datalist id="product-category-options">
                        @foreach ($categoryOptions as $category)
                            <option value="{{ $category }}"></option>
                        @endforeach
                    </datalist>
                    @error('category')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
            </div>
        </div>

        {{-- ロット管理の設定（004a design_inventory.html「商品マスタ・倉庫マスタに足す項目」・design.html S5）。
             ロット管理のON・OFFで、期限の必須・期限間近の日数の有効・無効を切り替える（無効の入力は送信しない）。
             在庫の記録がある商品はロット管理を切り替えられない（サーバーでも確かめる）。そのときはチェックボックスを
             無効にし、今の値を hidden で送る（無効のチェックボックスは送信されず、OFF に変えたと扱われるため）。 --}}
        @php
            $lotManaged = session()->hasOldInput() ? (bool) old('is_lot_managed') : (bool) $product->is_lot_managed;
        @endphp
        <div class="mb-4 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6" x-data="{ lotManaged: @js($lotManaged) }">
            <p class="mb-4 text-[15px] font-bold">在庫</p>

            <div class="mb-4">
                @if ($lotSettingLocked)
                    <input type="hidden" name="is_lot_managed" value="{{ $product->is_lot_managed ? '1' : '0' }}">
                    <x-checkbox-field name="is_lot_managed_display" :checked="$product->is_lot_managed" :disabled="true">ロット管理する</x-checkbox-field>
                    <p class="mt-1.5 text-xs text-[#8a90a0]">在庫の記録があるため変更できません。</p>
                @else
                    {{-- x-checkbox-field は属性を label に付けるため、x-model を入力欄に付けられるよう直接書く。 --}}
                    <label class="flex h-9 items-center gap-2 text-sm">
                        <input type="checkbox" name="is_lot_managed" value="1" @checked($lotManaged) x-model="lotManaged">
                        ロット管理する
                    </label>
                    <p class="mt-1.5 text-xs text-[#8a90a0]">ONにすると、在庫をロット（賞味期限など）ごとに持ちます。在庫の記録ができたあとは変更できません。</p>
                @endif
                @error('is_lot_managed')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="flex h-9 items-center gap-2 text-sm" x-bind:class="lotManaged ? '' : 'cursor-not-allowed opacity-50'">
                        <input type="checkbox" name="expiry_required" value="1"
                            @checked(session()->hasOldInput() ? (bool) old('expiry_required') : (bool) $product->expiry_required)
                            x-bind:disabled="! lotManaged">
                        賞味期限を必須にする
                    </label>
                    @error('expiry_required')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">期限間近とする日数</label>
                    {{-- ブラウザの吹き出しで止めないよう step="any" にし、min・max は付けない（範囲はサーバーで確かめる）。 --}}
                    <input type="number" name="expiry_warning_days" step="any" value="{{ old('expiry_warning_days', $product->expiry_warning_days) }}"
                        x-bind:disabled="! lotManaged"
                        class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm disabled:cursor-not-allowed disabled:opacity-50">
                    <p class="mt-1.5 text-xs text-[#8a90a0]">空のときは30日</p>
                    @error('expiry_warning_days')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
            </div>
        </div>

        <div class="mb-6 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
            <p class="mb-2 text-[13px] font-semibold text-[#565d6b]">区分</p>
            <div class="flex flex-wrap gap-4">
                <x-checkbox-field name="is_inactive" :checked="$product->exists ? ! $product->is_active : false">無効にする（販売終了）</x-checkbox-field>
            </div>
            <p class="mt-2 text-xs text-[#8a90a0]">過去の伝票が参照しているため、販売終了した商品も削除せず無効にして残します。</p>
        </div>

        {{-- 削除は商品詳細画面に集約している（操作の入口を1箇所にするため）。 --}}
        <div class="flex gap-2">
            <button type="submit" class="inline-flex h-9 items-center justify-center rounded-md bg-[#b91c1c] px-4 text-sm font-semibold text-white">保存する</button>
            <a href="{{ $product->exists ? route('products.show', $product) : route('products.index') }}" class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">キャンセル</a>
        </div>
    </form>
</x-app-layout>
