<x-app-layout :title="$company->exists ? '会社編集' : '会社新規登録'" :narrow="true">

    <a href="{{ $company->exists ? route('companies.show', $company) : route('companies.index') }}" class="mb-3 inline-block text-sm text-[#565d6b] hover:underline">&larr; {{ $company->exists ? '会社詳細に戻る' : '会社一覧に戻る' }}</a>

    <div class="mb-4 flex items-center justify-between">
        <div>
            <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">マスタ管理 ／ 会社マスタ</p>
            <h1 class="text-[22px] font-bold tracking-tight">{{ $company->exists ? '会社編集' : '会社新規登録' }}</h1>
        </div>
        @if ($company->exists)
            @if ($company->is_active)
                <x-badge tone="teal">有効</x-badge>
            @else
                <x-badge tone="muted">無効</x-badge>
            @endif
        @endif
    </div>

    @if (session('status'))
        <x-alert>{{ session('status') }}</x-alert>
    @endif

    @if (session('error'))
        <x-alert tone="error">{{ session('error') }}</x-alert>
    @endif

    @if ($company->exists)
        <div class="mb-5 rounded-r-md border-l-2 border-[#b45309] bg-[#b45309]/10 px-3.5 py-2.5 text-[13px] text-[#565d6b]">
            会社コードは伝票・集計から参照される識別子です。変更すると影響範囲が広いため、安易に変更しないでください。
        </div>
    @endif

    <form method="POST" action="{{ $company->exists ? route('companies.update', $company) : route('companies.store') }}">
        @csrf
        @if ($company->exists)
            @method('PUT')
        @endif

        <div class="mb-4 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
            <p class="mb-4 text-[15px] font-bold">基本情報</p>

            <div class="mb-4 grid grid-cols-2 gap-4">
                <x-code-field resource="company" label="会社コード" :value="$company->code" />
                <div>
                    <label class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">会社名 <span class="text-[#b91c1c]">*</span></label>
                    <input type="text" name="name" value="{{ old('name', $company->name) }}"
                        class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                    @error('name')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
            </div>

            <div>
                <p class="mb-2 text-[13px] font-semibold text-[#565d6b]">区分</p>
                <div class="flex flex-wrap gap-4">
                    <x-checkbox-field name="is_group_company" :checked="(bool) old('is_group_company', $company->is_group_company)">グループ会社として扱う</x-checkbox-field>
                    <x-checkbox-field name="is_inactive" :checked="$company->exists ? ! $company->is_active : false">無効にする</x-checkbox-field>
                </div>
                <p class="mt-2 text-xs text-[#8a90a0]">グループ会社として扱う会社との取引は、会社間取引（内部取引）の判定対象になります。</p>
            </div>
        </div>

        {{-- 削除は会社詳細画面に集約している（操作の入口を1箇所にするため）。 --}}
        <div class="flex gap-2">
            <button type="submit" class="inline-flex h-9 items-center justify-center rounded-md bg-[#b91c1c] px-4 text-sm font-semibold text-white">保存する</button>
            <a href="{{ $company->exists ? route('companies.show', $company) : route('companies.index') }}" class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">キャンセル</a>
        </div>
    </form>
</x-app-layout>
