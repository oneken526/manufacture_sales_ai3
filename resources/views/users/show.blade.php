<x-app-layout title="ユーザー詳細">

    <a href="{{ route('users.index') }}" class="mb-3 inline-block text-sm text-[#565d6b] hover:underline">&larr; ユーザー一覧に戻る</a>

    <div class="mb-4 flex items-center justify-between">
        <div>
            <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">認証・権限基盤 ／ ユーザー管理</p>
            <h1 class="text-[22px] font-bold tracking-tight">ユーザー詳細</h1>
        </div>
        @if ($user->is_active)
            <x-badge tone="teal">在籍</x-badge>
        @else
            <x-badge tone="muted">退職</x-badge>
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

        <div class="grid grid-cols-2 gap-x-4 gap-y-4">
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">氏名</p>
                <p class="text-sm">{{ $user->name }}</p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">メールアドレス</p>
                <p class="text-sm">{{ $user->email }}</p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">退職フラグ</p>
                <p class="text-sm">{{ $user->is_active ? '在籍' : '退職済み' }}</p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">担当者としての計上</p>
                <p class="text-sm">{{ $user->is_staff ? '担当者として計上する' : '計上しない' }}</p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">所属拠点</p>
                <p class="text-sm">{{ $user->office?->name ?? '（拠点に所属しない）' }}</p>
            </div>
        </div>
    </div>

    <div class="mb-6 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
        <p class="mb-4 text-[15px] font-bold">割り当てロール</p>
        @if ($roleNames === [])
            <p class="text-sm text-[#8a90a0]">（未割り当て）</p>
        @else
            <div class="flex flex-wrap gap-2">
                @foreach ($roleNames as $roleName)
                    <x-badge tone="accent">{{ $roleName }}</x-badge>
                @endforeach
            </div>
        @endif
    </div>

    <div class="flex items-center justify-between">
        <div class="flex gap-2">
            @can(\App\Enums\PermissionCode::UserUpdate->value)
                <a href="{{ route('users.edit', $user) }}" class="inline-flex h-9 items-center justify-center rounded-md bg-[#16a34a] px-4 text-sm font-semibold text-white">編集</a>
            @endcan
            <a href="{{ route('users.index') }}" class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">一覧に戻る</a>
        </div>
        {{-- 自分自身は削除できない（コントローラー側でも拒否する）。 --}}
        @unless ($user->is(auth()->user()))
            @can(\App\Enums\PermissionCode::UserDelete->value)
                <button type="button" onclick="document.getElementById('delete-user-form').requestSubmit()"
                    class="inline-flex h-9 items-center justify-center rounded-md bg-[#111111] px-4 text-sm font-semibold text-white">削除</button>
            @endcan
        @endunless
    </div>

    @unless ($user->is(auth()->user()))
        @can(\App\Enums\PermissionCode::UserDelete->value)
            <form id="delete-user-form" method="POST" action="{{ route('users.destroy', $user) }}"
                onsubmit="return confirm('このユーザーを削除します。よろしいですか？');" class="hidden">
                @csrf
                @method('DELETE')
            </form>
        @endcan
    @endunless
</x-app-layout>
