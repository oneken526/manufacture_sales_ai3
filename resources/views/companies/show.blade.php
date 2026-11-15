@php
    $canManageAll = auth()->user()->can(\App\Enums\PermissionCode::CompanyManageAll->value);
    $isOwnCompany = $company->getKey() === auth()->user()->company_id;
@endphp

<x-app-layout title="会社詳細">

    @if ($canManageAll)
        <a href="{{ route('companies.index') }}" class="mb-3 inline-block text-sm text-[#565d6b] hover:underline">&larr; 会社一覧に戻る</a>
    @endif

    <div class="mb-4 flex items-center justify-between">
        <div>
            <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">マスタ管理 ／ 会社マスタ</p>
            <h1 class="text-[22px] font-bold tracking-tight">会社詳細</h1>
        </div>
        <div class="flex gap-2">
            @if ($isOwnCompany)
                <x-badge tone="neutral">自社</x-badge>
            @endif
            @if ($company->is_active)
                <x-badge tone="teal">有効</x-badge>
            @else
                <x-badge tone="muted">無効</x-badge>
            @endif
        </div>
    </div>

    @if (session('status'))
        <x-alert>{{ session('status') }}</x-alert>
    @endif

    @if (session('error'))
        <x-alert tone="error">{{ session('error') }}</x-alert>
    @endif

    <div class="mb-6 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
        <p class="mb-4 text-[15px] font-bold">基本情報</p>

        <div class="mb-4 grid grid-cols-2 gap-4">
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">会社コード</p>
                <p class="font-mono text-sm">{{ $company->code }}</p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">会社名</p>
                <p class="text-sm">{{ $company->name }}</p>
            </div>
        </div>

        <div class="grid grid-cols-2 gap-4">
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">グループ会社</p>
                <p class="text-sm">{{ $company->is_group_company ? 'グループ会社として扱う' : '対象外' }}</p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">状態</p>
                <p class="text-sm">{{ $company->is_active ? '有効' : '無効' }}</p>
            </div>
        </div>
    </div>

    <div class="flex items-center justify-between">
        <div class="flex gap-2">
            @if ($canEdit)
                <a href="{{ route('companies.edit', $company) }}" class="inline-flex h-9 items-center justify-center rounded-md bg-[#16a34a] px-4 text-sm font-semibold text-white">編集</a>
            @endif
            @if ($canManageAll)
                <a href="{{ route('companies.index') }}" class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">一覧に戻る</a>
            @endif
        </div>
        {{-- 自社はログイン中のユーザーの所属先のため削除できない（コントローラー側でも拒否する）。 --}}
        @if ($canManageAll && ! $isOwnCompany)
            <button type="button" onclick="document.getElementById('delete-company-form').requestSubmit()"
                class="inline-flex h-9 items-center justify-center rounded-md bg-[#111111] px-4 text-sm font-semibold text-white">削除</button>
        @endif
    </div>

    @if ($canManageAll && ! $isOwnCompany)
        <form id="delete-company-form" method="POST" action="{{ route('companies.destroy', $company) }}"
            onsubmit="return confirm('この会社を削除します。よろしいですか？');" class="hidden">
            @csrf
            @method('DELETE')
        </form>
    @endif
</x-app-layout>
