<x-app-layout title="ロール詳細">

    <a href="{{ route('roles.index') }}" class="mb-3 inline-block text-sm text-[#565d6b] hover:underline">&larr; ロール一覧に戻る</a>

    <div class="mb-4 flex items-center justify-between">
        <div>
            <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">認証・権限基盤 ／ ロール管理</p>
            <h1 class="text-[22px] font-bold tracking-tight">ロール詳細</h1>
        </div>
        @if (is_null($role->company_id))
            <x-badge tone="accent">全社共通</x-badge>
        @else
            <x-badge tone="neutral">自社</x-badge>
        @endif
    </div>

    @if (session('status'))
        <x-alert>{{ session('status') }}</x-alert>
    @endif

    @if (session('error'))
        <x-alert tone="error">{{ session('error') }}</x-alert>
    @endif

    <div class="mb-4 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
        <p class="mb-4 text-[15px] font-bold">基本情報</p>

        <div class="mb-4">
            <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">ロール名</p>
            <p class="text-sm">{{ $role->name }}</p>
        </div>
        <div class="mb-4">
            <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">説明</p>
            <p class="text-sm">{{ $role->description ?: '（説明なし）' }}</p>
        </div>
        <div>
            <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">種別</p>
            <p class="text-sm">{{ is_null($role->company_id) ? '全社共通（シーダーで投入された初期ロール）' : '自社' }}</p>
        </div>
    </div>

    <div class="mb-6 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
        <p class="mb-1 text-[15px] font-bold">割り当て権限</p>
        <p class="mb-4 text-xs text-[#8a90a0]">「編集」は作成・更新・削除の3つの権限をまとめて表します。</p>

        <div class="flex flex-col gap-4">
            @foreach ($resourceGroups as $group)
                @php
                    // そのチェックの権限コードをすべて持つものだけをバッジで出す（並びは PermissionCode::checkboxes()）。
                    $grantedCheckboxes = array_filter(
                        \App\Enums\PermissionCode::checkboxes($group),
                        fn (array $checkbox) => count(array_intersect(array_map(fn ($code) => $code->value, $checkbox['codes']), $grantedPermissionNames)) === count($checkbox['codes'])
                    );
                @endphp
                <div>
                    <p class="mb-2 text-[13px] font-semibold text-[#565d6b]">{{ $group['label'] }}</p>
                    <div class="flex flex-wrap gap-2">
                        @forelse ($grantedCheckboxes as $checkbox)
                            <x-badge tone="accent">{{ $checkbox['label'] }}</x-badge>
                        @empty
                            <span class="text-sm text-[#8a90a0]">（権限なし）</span>
                        @endforelse
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    <div class="flex items-center justify-between">
        <div class="flex gap-2">
            @can(\App\Enums\PermissionCode::RoleUpdate->value)
                <a href="{{ route('roles.edit', $role) }}" class="inline-flex h-9 items-center justify-center rounded-md bg-[#16a34a] px-4 text-sm font-semibold text-white">編集</a>
            @endcan
            <a href="{{ route('roles.index') }}" class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">一覧に戻る</a>
        </div>
        {{-- 全社共通ロールは他社にも紐づくため削除できない（コントローラー側でも拒否する）。 --}}
        @if (! is_null($role->company_id))
            @can(\App\Enums\PermissionCode::RoleDelete->value)
                <button type="button" onclick="document.getElementById('delete-role-form').requestSubmit()"
                    class="inline-flex h-9 items-center justify-center rounded-md bg-[#111111] px-4 text-sm font-semibold text-white">削除</button>
            @endcan
        @endif
    </div>

    @if (! is_null($role->company_id))
        @can(\App\Enums\PermissionCode::RoleDelete->value)
            <form id="delete-role-form" method="POST" action="{{ route('roles.destroy', $role) }}"
                onsubmit="return confirm('このロールを削除します。よろしいですか？');" class="hidden">
                @csrf
                @method('DELETE')
            </form>
        @endcan
    @endif
</x-app-layout>
