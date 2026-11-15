<x-app-layout title="拠点マスタ">

    <div class="mb-6">
        <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">マスタ管理 ／ 拠点マスタ</p>
        <h1 class="text-[22px] font-bold tracking-tight">拠点マスタ</h1>
    </div>

    @if (session('status'))
        <x-alert>{{ session('status') }}</x-alert>
    @endif

    @if (session('error'))
        <x-alert tone="error">{{ session('error') }}</x-alert>
    @endif

    <x-search-panel :action="route('offices.index')" :cols="3">
        <x-search-text name="code" label="拠点コード" placeholder="例：OF0001" />
        <x-search-text name="name" label="拠点名" />
        <x-search-select name="status" label="状態" :options="['active' => '有効のみ', 'inactive' => '無効のみ', 'all' => 'すべて']" :blank="false" default="active" />
    </x-search-panel>

    <div class="overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#c0c4cc] px-5 py-3.5">
            @can(\App\Enums\PermissionCode::OfficeCreate->value)
                <a href="{{ route('offices.create') }}" class="inline-flex h-9 items-center justify-center gap-1.5 rounded-md bg-[#ea580c] px-4 text-sm font-semibold text-white">＋ 新規追加</a>
            @else
                <span></span>
            @endcan
            <x-list-pager :paginator="$offices" />
        </div>
        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-sm">
                <thead>
                    <tr class="border-b border-[#c0c4cc] text-left text-[#565d6b]">
                        <th class="px-5 py-3 font-semibold">操作</th>
                        <th class="px-5 py-3 font-semibold">拠点コード</th>
                        <th class="px-5 py-3 font-semibold">拠点名</th>
                        <th class="px-5 py-3 font-semibold">状態</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($offices as $office)
                        <tr class="border-b border-[#eef0f3] bg-white last:border-0">
                            <td class="px-5 py-3">
                                <a href="{{ route('offices.show', $office) }}" class="inline-flex h-9 items-center justify-center rounded-md bg-[#565d6b] px-3 text-[13px] font-semibold text-white">詳細</a>
                            </td>
                            <td class="px-5 py-3 font-mono">{{ $office->code }}</td>
                            <td class="px-5 py-3">{{ $office->name }}</td>
                            <td class="px-5 py-3">
                                @if ($office->is_active)
                                    <x-badge tone="teal">有効</x-badge>
                                @else
                                    <x-badge tone="muted">無効</x-badge>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="px-5 py-6 text-center text-sm text-[#8a90a0]">該当する拠点がありません。</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($offices->hasPages())
            <div class="border-t border-[#c0c4cc] px-5 py-3.5">
                <x-list-pager :paginator="$offices" />
            </div>
        @endif
    </div>
</x-app-layout>
