<x-app-layout title="拠点詳細">

    <a href="{{ route('offices.index') }}" class="mb-3 inline-block text-sm text-[#565d6b] hover:underline">&larr; 拠点一覧に戻る</a>

    <div class="mb-4 flex items-center justify-between">
        <div>
            <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">マスタ管理 ／ 拠点マスタ</p>
            <h1 class="text-[22px] font-bold tracking-tight">拠点詳細</h1>
        </div>
        @if ($office->is_active)
            <x-badge tone="teal">有効</x-badge>
        @else
            <x-badge tone="muted">無効</x-badge>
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

        <div class="mb-4 grid grid-cols-2 gap-4">
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">拠点コード</p>
                <p class="font-mono text-sm">{{ $office->code }}</p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">拠点名</p>
                <p class="text-sm">{{ $office->name }}</p>
            </div>
        </div>

        <div>
            <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">状態</p>
            <p class="text-sm">{{ $office->is_active ? '有効' : '無効' }}</p>
        </div>
    </div>

    <div class="mb-6 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
        <p class="mb-1 text-[15px] font-bold">この拠点を参照しているデータ</p>
        <p class="mb-4 text-xs text-[#8a90a0]">1件でも参照が残っている拠点は削除できません。</p>

        <div class="grid grid-cols-2 gap-4">
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">所属ユーザー</p>
                <p class="text-sm">{{ $userCount }}件</p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">所属倉庫</p>
                <p class="text-sm">{{ $warehouseCount }}件</p>
            </div>
        </div>
    </div>

    <div class="flex items-center justify-between">
        <div class="flex gap-2">
            @can(\App\Enums\PermissionCode::OfficeUpdate->value)
                <a href="{{ route('offices.edit', $office) }}" class="inline-flex h-9 items-center justify-center rounded-md bg-[#16a34a] px-4 text-sm font-semibold text-white">編集</a>
            @endcan
            <a href="{{ route('offices.index') }}" class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">一覧に戻る</a>
        </div>
        @can(\App\Enums\PermissionCode::OfficeDelete->value)
            <button type="button" onclick="document.getElementById('delete-office-form').requestSubmit()"
                class="inline-flex h-9 items-center justify-center rounded-md bg-[#111111] px-4 text-sm font-semibold text-white">削除</button>
        @endcan
    </div>

    @can(\App\Enums\PermissionCode::OfficeDelete->value)
        <form id="delete-office-form" method="POST" action="{{ route('offices.destroy', $office) }}"
            onsubmit="return confirm('この拠点を削除します。よろしいですか？');" class="hidden">
            @csrf
            @method('DELETE')
        </form>
    @endcan
</x-app-layout>
