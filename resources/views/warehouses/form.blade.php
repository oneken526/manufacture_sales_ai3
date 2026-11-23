<x-app-layout :title="$warehouse->exists ? '倉庫編集' : '倉庫新規登録'" :narrow="true">

    <a href="{{ $warehouse->exists ? route('warehouses.show', $warehouse) : route('warehouses.index') }}" class="mb-3 inline-block text-sm text-[#565d6b] hover:underline">&larr; {{ $warehouse->exists ? '倉庫詳細に戻る' : '倉庫一覧に戻る' }}</a>

    <div class="mb-4 flex items-center justify-between">
        <div>
            <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">マスタ管理 ／ 倉庫マスタ</p>
            <h1 class="text-[22px] font-bold tracking-tight">{{ $warehouse->exists ? '倉庫編集' : '倉庫新規登録' }}</h1>
        </div>
        @if ($warehouse->exists)
            @if ($warehouse->is_active)
                <x-badge tone="teal">有効</x-badge>
            @else
                <x-badge tone="muted">無効</x-badge>
            @endif
        @endif
    </div>

    @if (session('status'))
        <x-alert>{{ session('status') }}</x-alert>
    @endif

    {{-- 残存在庫がある倉庫の無効化を拒否したときなど、update()がこの画面へ返すエラーを表示する。 --}}
    @if (session('error'))
        <x-alert tone="error">{{ session('error') }}</x-alert>
    @endif

    <div class="mb-5 rounded-r-md border-l-2 border-[#b45309] bg-[#b45309]/10 px-3.5 py-2.5 text-[13px] text-[#565d6b]">
        @if ($warehouse->exists)
            倉庫コードは伝票・集計から参照される識別子です。変更すると影響範囲が広いため、安易に変更しないでください。
        @else
            所属会社はログイン中のユーザーの会社が自動で設定されます。所属拠点は未選択のままでも登録できます。
        @endif
    </div>

    <form method="POST" action="{{ $warehouse->exists ? route('warehouses.update', $warehouse) : route('warehouses.store') }}">
        @csrf
        @if ($warehouse->exists)
            @method('PUT')
        @endif

        <div class="mb-4 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
            <p class="mb-4 text-[15px] font-bold">基本情報</p>

            <div class="mb-4 grid grid-cols-2 gap-4">
                <x-code-field resource="warehouse" label="倉庫コード" :value="$warehouse->code" />
                <div>
                    <label class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">倉庫名 <span class="text-[#b91c1c]">*</span></label>
                    <input type="text" name="name" value="{{ old('name', $warehouse->name) }}"
                        class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                    @error('name')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
            </div>

            <div class="mb-4">
                <label class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">所属拠点</label>
                <select name="office_id" class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                    <option value="">（拠点に紐づけない）</option>
                    @foreach ($offices as $office)
                        <option value="{{ $office->id }}" @selected((string) old('office_id', $warehouse->office_id) === (string) $office->id)>
                            {{ $office->code }}：{{ $office->name }}@unless ($office->is_active)（無効）@endunless
                        </option>
                    @endforeach
                </select>
                @error('office_id')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
            </div>

            {{-- 倉庫の区分（004a design.html S6・design_inventory.html「倉庫マスタの入力フォーム」）。
                 在庫の記録がある倉庫は区分を変えられない（サーバーでも確かめる）。そのときはラジオを無効にし、
                 今の値を hidden で送る（無効のラジオは送信されないため）。 --}}
            @php
                $currentType = (string) old('warehouse_type', $warehouse->warehouse_type?->value ?? \App\Enums\WarehouseType::Normal->value);
            @endphp
            <div class="mb-4">
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">倉庫の区分 <span class="text-[#b91c1c]">*</span></p>
                @if ($typeLocked)
                    <input type="hidden" name="warehouse_type" value="{{ $warehouse->warehouse_type?->value }}">
                @endif
                <div class="flex flex-wrap gap-4">
                    @foreach (\App\Enums\WarehouseType::options() as $value => $label)
                        <label class="flex h-9 items-center gap-2 text-sm{{ $typeLocked ? ' cursor-not-allowed opacity-50' : '' }}">
                            <input type="radio" name="{{ $typeLocked ? 'warehouse_type_display' : 'warehouse_type' }}" value="{{ $value }}"
                                @checked($currentType === (string) $value) @disabled($typeLocked)>
                            {{ $label }}
                        </label>
                    @endforeach
                </div>
                @if ($typeLocked)
                    <p class="mt-1.5 text-xs text-[#8a90a0]">在庫の記録があるため変更できません。</p>
                @else
                    <p class="mt-1.5 text-xs text-[#8a90a0]">不良品の倉庫は、入庫の倉庫・出荷の倉庫に選べません。在庫の記録ができたあとは変更できません。</p>
                @endif
                @error('warehouse_type')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
            </div>

            <div>
                <p class="mb-2 text-[13px] font-semibold text-[#565d6b]">状態</p>
                <div class="flex flex-wrap gap-4">
                    <x-checkbox-field name="is_inactive" :checked="$warehouse->exists ? ! $warehouse->is_active : false">無効にする</x-checkbox-field>
                </div>
            </div>
        </div>

        {{-- 削除は倉庫詳細画面に集約している（操作の入口を1箇所にするため）。 --}}
        <div class="flex gap-2">
            <button type="submit" class="inline-flex h-9 items-center justify-center rounded-md bg-[#b91c1c] px-4 text-sm font-semibold text-white">保存する</button>
            <a href="{{ $warehouse->exists ? route('warehouses.show', $warehouse) : route('warehouses.index') }}" class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">キャンセル</a>
        </div>
    </form>
</x-app-layout>
