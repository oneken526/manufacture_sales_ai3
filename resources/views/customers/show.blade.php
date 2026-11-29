<x-app-layout title="得意先詳細">

    <a href="{{ route('customers.index') }}" class="mb-3 inline-block text-sm text-[#565d6b] hover:underline">&larr; 得意先一覧に戻る</a>

    <div class="mb-4 flex items-center justify-between">
        <div>
            <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">マスタ管理 ／ 得意先マスタ</p>
            <h1 class="text-[22px] font-bold tracking-tight">得意先詳細</h1>
        </div>
        <div class="flex gap-2">
            @if ($customer->is_group_company)
                <x-badge tone="accent">グループ会社</x-badge>
            @endif
            @if ($customer->is_active)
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

    <div class="mb-4 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
        <p class="mb-4 text-[15px] font-bold">基本情報</p>

        <div class="mb-4 grid grid-cols-2 gap-4">
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">得意先コード</p>
                <p class="font-mono text-sm">{{ $customer->code }}</p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">得意先名</p>
                <p class="text-sm">{{ $customer->name }}</p>
            </div>
        </div>

        <div>
            <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">住所（請求先住所）</p>
            <p class="text-sm">{{ $customer->address ?: '（未登録）' }}</p>
        </div>
    </div>

    <div class="mb-4 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
        <p class="mb-4 text-[15px] font-bold">取引条件</p>

        <div class="mb-4 grid grid-cols-2 gap-4">
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">与信限度額</p>
                <p class="text-sm">{{ $customer->credit_limit === null ? '（未設定）' : number_format((float) $customer->credit_limit) . ' 円' }}</p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">締め日</p>
                <p class="text-sm">{{ \App\Enums\ClosingDay::label($customer->closing_day) ?? '（未設定）' }}</p>
            </div>
        </div>

        <div class="grid grid-cols-2 gap-4">
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">支払条件</p>
                <p class="text-sm">{{ $customer->payment_terms ?: '（未設定）' }}</p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">端数処理方式</p>
                <p class="text-sm">{{ $customer->rounding_method?->label() ?? '（未設定）' }}</p>
            </div>
        </div>

        <div class="mt-4 grid grid-cols-2 gap-4">
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">既定の出荷倉庫</p>
                <p class="text-sm">{{ $customer->defaultWarehouse?->name ?? '—' }}</p>
            </div>
        </div>
    </div>

    <div class="mb-6 overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#c0c4cc] px-[26px] py-4">
            <div>
                <p class="text-[15px] font-bold">納品先</p>
                <p class="mt-1 text-xs text-[#8a90a0]">本社で請求し各店舗へ納品する場合など、1つの得意先に複数の納品先を登録できます。</p>
            </div>
            @can(\App\Enums\PermissionCode::CustomerUpdate->value)
                <a href="{{ route('customers.delivery-addresses.create', $customer) }}" class="inline-flex h-9 shrink-0 items-center justify-center rounded-md bg-[#ea580c] px-4 text-sm font-semibold text-white">＋ 納品先を追加</a>
            @endcan
        </div>
        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-sm">
                <thead>
                    <tr class="border-b border-[#c0c4cc] text-left text-[#565d6b]">
                        <th class="px-[26px] py-3 font-semibold">納品先名</th>
                        <th class="px-5 py-3 font-semibold">納品先住所</th>
                        <th class="px-5 py-3 font-semibold">既定</th>
                        <th class="px-5 py-3 font-semibold">操作</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($deliveryAddresses as $deliveryAddress)
                        <tr class="border-b border-[#eef0f3] bg-white last:border-0">
                            <td class="px-[26px] py-3">{{ $deliveryAddress->name }}</td>
                            <td class="px-5 py-3">{{ $deliveryAddress->address }}</td>
                            <td class="px-5 py-3">
                                @if ($deliveryAddress->is_default)
                                    <x-badge tone="accent">既定</x-badge>
                                @else
                                    <span class="text-[#8a90a0]">—</span>
                                @endif
                            </td>
                            <td class="px-5 py-3">
                                <div class="flex gap-2">
                                    @can(\App\Enums\PermissionCode::CustomerUpdate->value)
                                        <a href="{{ route('customers.delivery-addresses.edit', [$customer, $deliveryAddress]) }}" class="inline-flex h-9 items-center justify-center rounded-md bg-[#16a34a] px-3 text-[13px] font-semibold text-white">編集</a>
                                    @endcan
                                    @can(\App\Enums\PermissionCode::CustomerDelete->value)
                                        <button type="button" onclick="document.getElementById('delete-delivery-address-{{ $deliveryAddress->id }}').requestSubmit()"
                                            class="inline-flex h-9 items-center justify-center rounded-md bg-[#111111] px-3 text-[13px] font-semibold text-white">削除</button>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="px-[26px] py-6 text-center text-sm text-[#8a90a0]">納品先が登録されていません。</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @can(\App\Enums\PermissionCode::CustomerDelete->value)
        @foreach ($deliveryAddresses as $deliveryAddress)
            <form id="delete-delivery-address-{{ $deliveryAddress->id }}" method="POST"
                action="{{ route('customers.delivery-addresses.destroy', [$customer, $deliveryAddress]) }}"
                onsubmit="return confirm('この納品先を削除します。よろしいですか？');" class="hidden">
                @csrf
                @method('DELETE')
            </form>
        @endforeach
    @endcan

    <div class="flex items-center justify-between">
        <div class="flex gap-2">
            @can(\App\Enums\PermissionCode::CustomerUpdate->value)
                <a href="{{ route('customers.edit', $customer) }}" class="inline-flex h-9 items-center justify-center rounded-md bg-[#16a34a] px-4 text-sm font-semibold text-white">編集</a>
            @endcan
            <a href="{{ route('customers.index') }}" class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">一覧に戻る</a>
        </div>
        @can(\App\Enums\PermissionCode::CustomerDelete->value)
            <button type="button" onclick="document.getElementById('delete-customer-form').requestSubmit()"
                class="inline-flex h-9 items-center justify-center rounded-md bg-[#111111] px-4 text-sm font-semibold text-white">削除</button>
        @endcan
    </div>

    @can(\App\Enums\PermissionCode::CustomerDelete->value)
        <form id="delete-customer-form" method="POST" action="{{ route('customers.destroy', $customer) }}"
            onsubmit="return confirm('この得意先を削除します。登録されている納品先と、この得意先向けの価格も併せて削除されます。よろしいですか？');" class="hidden">
            @csrf
            @method('DELETE')
        </form>
    @endcan
</x-app-layout>
