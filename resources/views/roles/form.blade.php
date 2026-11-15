<x-app-layout :title="$role->exists ? 'ロール編集' : 'ロール新規登録'" :narrow="true">

    <a href="{{ $role->exists ? route('roles.show', $role) : route('roles.index') }}" class="mb-3 inline-block text-sm text-[#565d6b] hover:underline">&larr; {{ $role->exists ? 'ロール詳細に戻る' : 'ロール一覧に戻る' }}</a>

    <div class="mb-4 flex items-center justify-between">
        <div>
            <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">認証・権限基盤 ／ ロール管理</p>
            <h1 class="text-[22px] font-bold tracking-tight">{{ $role->exists ? 'ロール編集' : 'ロール新規登録' }}</h1>
        </div>
        {{-- 新規作成するロールは必ず自社ロールになる（company_idはコントローラーが自動設定する）。 --}}
        @if ($role->exists && is_null($role->company_id))
            <x-badge tone="accent">全社共通</x-badge>
        @else
            <x-badge tone="neutral">自社</x-badge>
        @endif
    </div>

    @if (session('status'))
        <x-alert>{{ session('status') }}</x-alert>
    @endif

    @unless ($role->exists)
        <div class="mb-5 rounded-r-md border-l-2 border-[#b45309] bg-[#b45309]/10 px-3.5 py-2.5 text-[13px] text-[#565d6b]">
            新規作成するロールは常に自社のロールになります（全社共通ロールはシーダーで投入されたもののみで、UIからは作成できません）。
        </div>
    @endunless

    <form method="POST" action="{{ $role->exists ? route('roles.update', $role) : route('roles.store') }}">
        @csrf
        @if ($role->exists)
            @method('PUT')
        @endif

        <div class="mb-4 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
            <p class="mb-4 text-[15px] font-bold">基本情報</p>

            <div class="mb-4">
                <label class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">ロール名 <span class="text-[#b91c1c]">*</span></label>
                <input type="text" name="name" value="{{ old('name', $role->name) }}"
                    class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                @error('name')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">説明</label>
                <input type="text" name="description" value="{{ old('description', $role->description) }}"
                    class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                @error('description')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
            </div>
        </div>

        <div class="mb-6 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
            <p class="mb-1 text-[15px] font-bold">割り当て権限</p>
            <p class="mb-4 text-xs text-[#8a90a0]">「編集」は作成・更新・削除の3つの権限をまとめて付与・剥奪します（DB上の権限コードは分かれたままです）。</p>

            <div class="flex flex-col gap-5">
                @foreach ($resourceGroups as $key => $group)
                    @php
                        $manageValues = array_map(fn ($code) => $code->value, $group['manage']);
                        $manageDefaultChecked = $manageValues !== [] && count(array_intersect($manageValues, $checkedPermissionNames)) === count($manageValues);
                        $manageAll = $group['manage_all'] ?? [];
                        $manageAllValues = array_map(fn ($code) => $code->value, $manageAll);
                        $manageAllDefaultChecked = $manageAllValues !== [] && count(array_intersect($manageAllValues, $checkedPermissionNames)) === count($manageAllValues);
                    @endphp
                    <div>
                        <p class="mb-2 text-[13px] font-semibold text-[#565d6b]">{{ $group['label'] }}</p>
                        <div class="flex flex-wrap gap-4">
                            <x-checkbox-field name="permissions[{{ $key }}][view]" :checked="in_array($group['view']->value, $checkedPermissionNames)">参照</x-checkbox-field>
                            @if ($group['manage'] !== [])
                                <x-checkbox-field name="permissions[{{ $key }}][manage]" :checked="$manageDefaultChecked">{{ $group['manage_label'] ?? '編集（作成・更新・削除）' }}</x-checkbox-field>
                            @endif
                            {{-- 自社の範囲を超える権限は「編集」と分けて表示する（誤って全社権限を付与しないため）。 --}}
                            @if ($manageAll !== [])
                                <x-checkbox-field name="permissions[{{ $key }}][manage_all]" :checked="$manageAllDefaultChecked">{{ $group['manage_all_label'] ?? '全社管理' }}</x-checkbox-field>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        {{-- 削除はロール詳細画面に集約している（操作の入口を1箇所にするため）。 --}}
        <div class="flex gap-2">
            <button type="submit" class="inline-flex h-9 items-center justify-center rounded-md bg-[#b91c1c] px-4 text-sm font-semibold text-white">保存する</button>
            <a href="{{ $role->exists ? route('roles.show', $role) : route('roles.index') }}" class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">キャンセル</a>
        </div>
    </form>
</x-app-layout>
