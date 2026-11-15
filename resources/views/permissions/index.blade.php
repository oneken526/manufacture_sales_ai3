<x-app-layout title="権限一覧">

    <div class="mb-6">
        <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">認証・権限基盤 ／ 権限一覧</p>
        <h1 class="text-[22px] font-bold tracking-tight">権限一覧</h1>
    </div>

    <div class="mb-5 rounded-r-md border-l-2 border-[#b45309] bg-[#b45309]/10 px-3.5 py-2.5 text-[13px] text-[#565d6b]">
        参照専用の画面です。権限はUIから新規作成・編集・削除できません（コード内で定義した権限コード一覧をシーダーで登録する運用です）。
    </div>

    <div class="overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
        <div class="flex items-center justify-end border-b border-[#c0c4cc] px-5 py-3.5">
            <p class="m-0 text-sm text-[#8a90a0]">全{{ $permissions->count() }}件</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-sm">
                <thead>
                    <tr class="border-b border-[#c0c4cc] text-left text-[#565d6b]">
                        <th class="px-5 py-3 font-semibold">権限コード</th>
                        <th class="px-5 py-3 font-semibold">説明</th>
                        <th class="px-5 py-3 font-semibold">割り当てロール</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($permissions as $permission)
                        <tr class="border-b border-[#eef0f3] bg-white last:border-0">
                            <td class="px-5 py-3">{{ $permission->name }}</td>
                            <td class="px-5 py-3">{{ $permission->description }}</td>
                            <td class="px-5 py-3">
                                @forelse ($permission->roles as $role)
                                    <x-badge tone="accent" class="mb-1 mr-1">{{ $role->name }}</x-badge>
                                @empty
                                    <span class="text-[#8a90a0]">（未割り当て）</span>
                                @endforelse
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="3" class="px-5 py-6 text-center text-sm text-[#8a90a0]">権限が登録されていません。</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-app-layout>
