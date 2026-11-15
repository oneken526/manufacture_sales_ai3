<x-app-layout title="ロール管理">

    <div class="mb-6">
        <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">認証・権限基盤 ／ ロール管理</p>
        <h1 class="text-[22px] font-bold tracking-tight">ロール管理</h1>
    </div>

    @if (session('status'))
        <x-alert>{{ session('status') }}</x-alert>
    @endif

    <x-search-panel :action="route('roles.index')" :cols="2">
        <x-search-text name="name" label="ロール名" placeholder="例：営業担当" />
        <x-search-select name="type" label="種別" :options="['shared' => '全社共通', 'own' => '自社']" />
    </x-search-panel>

    <div class="overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#c0c4cc] px-5 py-3.5">
            @can(\App\Enums\PermissionCode::RoleCreate->value)
                <a href="{{ route('roles.create') }}" class="inline-flex h-9 items-center justify-center gap-1.5 rounded-md bg-[#ea580c] px-4 text-sm font-semibold text-white">＋ 新規追加</a>
            @else
                <span></span>
            @endcan
            <x-list-pager :paginator="$roles" />
        </div>
        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-sm">
                <thead>
                    <tr class="border-b border-[#c0c4cc] text-left text-[#565d6b]">
                        <th class="px-5 py-3 font-semibold">操作</th>
                        <th class="px-5 py-3 font-semibold">ロール名</th>
                        <th class="px-5 py-3 font-semibold">種別</th>
                        <th class="px-5 py-3 font-semibold">説明</th>
                        <th class="px-5 py-3 font-semibold">権限数</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($roles as $role)
                        <tr class="border-b border-[#eef0f3] bg-white last:border-0">
                            <td class="px-5 py-3">
                                <a href="{{ route('roles.show', $role) }}" class="inline-flex h-9 items-center justify-center rounded-md bg-[#565d6b] px-3 text-[13px] font-semibold text-white">詳細</a>
                            </td>
                            <td class="px-5 py-3">{{ $role->name }}</td>
                            <td class="px-5 py-3">
                                @if (is_null($role->company_id))
                                    <x-badge tone="accent">全社共通</x-badge>
                                @else
                                    <x-badge tone="neutral">自社</x-badge>
                                @endif
                            </td>
                            <td class="px-5 py-3">{{ $role->description ?: '（説明なし）' }}</td>
                            <td class="px-5 py-3">{{ $role->permissions_count }}件</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-5 py-6 text-center text-sm text-[#8a90a0]">該当するロールがありません。</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($roles->hasPages())
            <div class="border-t border-[#c0c4cc] px-5 py-3.5">
                <x-list-pager :paginator="$roles" />
            </div>
        @endif
    </div>
</x-app-layout>
