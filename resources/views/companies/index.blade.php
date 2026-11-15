<x-app-layout title="会社マスタ">

    <div class="mb-6">
        <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">マスタ管理 ／ 会社マスタ</p>
        <h1 class="text-[22px] font-bold tracking-tight">会社マスタ</h1>
    </div>

    @if (session('status'))
        <x-alert>{{ session('status') }}</x-alert>
    @endif

    @if (session('error'))
        <x-alert tone="error">{{ session('error') }}</x-alert>
    @endif

    <x-search-panel :action="route('companies.index')" :cols="2">
        <x-search-text name="code" label="会社コード" placeholder="例：CO0001" />
        <x-search-text name="name" label="会社名" />
        <x-search-select name="is_group_company" label="グループ会社" :options="['1' => 'グループ会社のみ', '0' => 'グループ会社以外']" />
        <x-search-select name="status" label="状態" :options="['active' => '有効のみ', 'inactive' => '無効のみ', 'all' => 'すべて']" :blank="false" default="active" />
    </x-search-panel>

    <div class="overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#c0c4cc] px-5 py-3.5">
            @can(\App\Enums\PermissionCode::CompanyManageAll->value)
                <a href="{{ route('companies.create') }}" class="inline-flex h-9 items-center justify-center gap-1.5 rounded-md bg-[#ea580c] px-4 text-sm font-semibold text-white">＋ 新規追加</a>
            @else
                <span></span>
            @endcan
            <x-list-pager :paginator="$companies" />
        </div>
        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-sm">
                <thead>
                    <tr class="border-b border-[#c0c4cc] text-left text-[#565d6b]">
                        <th class="px-5 py-3 font-semibold">操作</th>
                        <th class="px-5 py-3 font-semibold">会社コード</th>
                        <th class="px-5 py-3 font-semibold">会社名</th>
                        <th class="px-5 py-3 font-semibold">グループ会社</th>
                        <th class="px-5 py-3 font-semibold">状態</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($companies as $company)
                        <tr class="border-b border-[#eef0f3] bg-white last:border-0">
                            <td class="px-5 py-3">
                                <a href="{{ route('companies.show', $company) }}" class="inline-flex h-9 items-center justify-center rounded-md bg-[#565d6b] px-3 text-[13px] font-semibold text-white">詳細</a>
                            </td>
                            <td class="px-5 py-3 font-mono">{{ $company->code }}</td>
                            <td class="px-5 py-3">{{ $company->name }}</td>
                            <td class="px-5 py-3">
                                @if ($company->is_group_company)
                                    <x-badge tone="accent">グループ会社</x-badge>
                                @else
                                    <span class="text-[#8a90a0]">—</span>
                                @endif
                            </td>
                            <td class="px-5 py-3">
                                @if ($company->is_active)
                                    <x-badge tone="teal">有効</x-badge>
                                @else
                                    <x-badge tone="muted">無効</x-badge>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-5 py-6 text-center text-sm text-[#8a90a0]">該当する会社がありません。</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($companies->hasPages())
            <div class="border-t border-[#c0c4cc] px-5 py-3.5">
                <x-list-pager :paginator="$companies" />
            </div>
        @endif
    </div>
</x-app-layout>
