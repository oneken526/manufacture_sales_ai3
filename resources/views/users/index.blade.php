<x-app-layout title="ユーザー管理">

    <div class="mb-6">
        <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">認証・権限基盤 ／ ユーザー管理</p>
        <h1 class="text-[22px] font-bold tracking-tight">ユーザー管理</h1>
    </div>

    @if (session('status'))
        <x-alert>{{ session('status') }}</x-alert>
    @endif

    <x-search-panel :action="route('users.index')" :cols="3">
        <x-search-text name="name" label="氏名" placeholder="例：山田 太郎" />
        <x-search-text name="email" label="メールアドレス" placeholder="例：yamada@example.co.jp" />
        <x-search-select name="is_active" label="状態" :options="['1' => '在籍', '0' => '退職']" />
    </x-search-panel>

    <div class="overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#c0c4cc] px-5 py-3.5">
            @can(\App\Enums\PermissionCode::UserCreate->value)
                <a href="{{ route('users.create') }}" class="inline-flex h-9 items-center justify-center gap-1.5 rounded-md bg-[#ea580c] px-4 text-sm font-semibold text-white">＋ 新規追加</a>
            @else
                <span></span>
            @endcan
            <x-list-pager :paginator="$users" />
        </div>
        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-sm">
                <thead>
                    <tr class="border-b border-[#c0c4cc] text-left text-[#565d6b]">
                        <th class="px-5 py-3 font-semibold">操作</th>
                        <th class="px-5 py-3 font-semibold">氏名</th>
                        <th class="px-5 py-3 font-semibold">メールアドレス</th>
                        <th class="px-5 py-3 font-semibold">担当者</th>
                        <th class="px-5 py-3 font-semibold">ロール</th>
                        <th class="px-5 py-3 font-semibold">状態</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($users as $user)
                        <tr class="border-b border-[#eef0f3] bg-white last:border-0">
                            <td class="px-5 py-3">
                                <a href="{{ route('users.show', $user) }}" class="inline-flex h-9 items-center justify-center rounded-md bg-[#565d6b] px-3 text-[13px] font-semibold text-white">詳細</a>
                            </td>
                            <td class="px-5 py-3">{{ $user->name }}</td>
                            <td class="px-5 py-3">{{ $user->email }}</td>
                            <td class="px-5 py-3">{{ $user->is_staff ? $user->name : '（担当者ではない）' }}</td>
                            <td class="px-5 py-3">{{ $user->roles->pluck('name')->join('、') ?: '（未割り当て）' }}</td>
                            <td class="px-5 py-3">
                                @if ($user->is_active)
                                    <x-badge tone="teal">在籍</x-badge>
                                @else
                                    <x-badge tone="muted">退職</x-badge>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-5 py-6 text-center text-sm text-[#8a90a0]">該当するユーザーがいません。</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($users->hasPages())
            <div class="border-t border-[#c0c4cc] px-5 py-3.5">
                <x-list-pager :paginator="$users" />
            </div>
        @endif
    </div>
</x-app-layout>
