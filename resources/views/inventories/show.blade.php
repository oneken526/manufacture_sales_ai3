<x-app-layout title="在庫詳細">

    <a href="{{ route('inventories.index') }}" class="mb-3 inline-block text-sm text-[#565d6b] hover:underline">&larr; 在庫一覧に戻る</a>

    <div class="mb-4 flex items-center justify-between">
        <div>
            <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">マスタ管理 ／ 在庫</p>
            <h1 class="text-[22px] font-bold tracking-tight">在庫詳細</h1>
        </div>
        @if ($inventory->available_quantity > 0)
            <x-badge tone="teal">有効在庫あり</x-badge>
        @else
            <x-badge tone="muted">有効在庫なし</x-badge>
        @endif
    </div>

    @if (session('status'))
        <x-alert>{{ session('status') }}</x-alert>
    @endif

    @if (session('error'))
        <x-alert tone="error">{{ session('error') }}</x-alert>
    @endif

    <div class="mb-4 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
        <p class="mb-4 text-[15px] font-bold">対象</p>

        <div class="grid grid-cols-2 gap-4">
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">商品</p>
                <p class="text-sm">{{ $inventory->product?->code }}：{{ $inventory->product?->name }}</p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">倉庫</p>
                <p class="text-sm">{{ $inventory->warehouse?->code }}：{{ $inventory->warehouse?->name }}</p>
            </div>
        </div>
    </div>

    <div class="mb-4 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
        <p class="mb-1 text-[15px] font-bold">数量</p>
        <p class="mb-4 text-xs text-[#8a90a0]">数量は入庫・出庫・引当の処理で更新されます（この画面からは変更できません）。</p>

        <div class="grid grid-cols-3 gap-4">
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">実在庫数</p>
                <p class="text-sm">{{ number_format((float) $inventory->actual_quantity, 2) }} {{ $inventory->product?->unit }}</p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">引当残数</p>
                <p class="text-sm">{{ number_format((float) $inventory->allocated_quantity, 2) }} {{ $inventory->product?->unit }}</p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">有効在庫数</p>
                <p class="text-sm font-bold">{{ number_format($inventory->available_quantity, 2) }} {{ $inventory->product?->unit }}</p>
            </div>
        </div>
    </div>

    <div class="mb-6 overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
        <div class="border-b border-[#c0c4cc] px-[26px] py-4">
            <p class="text-[15px] font-bold">入出庫履歴</p>
            <p class="mt-1 text-xs text-[#8a90a0]">最新50件を表示します。訂正は既存の記録を書き換えず、相殺する記録を追加する運用です。</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-sm">
                <thead>
                    <tr class="border-b border-[#c0c4cc] text-left text-[#565d6b]">
                        <th class="px-[26px] py-3 font-semibold">発生日時</th>
                        <th class="px-5 py-3 font-semibold">区分</th>
                        <th class="px-5 py-3 text-right font-semibold">数量</th>
                        <th class="px-5 py-3 font-semibold">関連元</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($transactions as $transaction)
                        <tr class="border-b border-[#eef0f3] bg-white last:border-0">
                            <td class="px-[26px] py-3">{{ $transaction->occurred_at?->format('Y/m/d H:i') }}</td>
                            <td class="px-5 py-3">{{ $transaction->transaction_type?->label() }}</td>
                            <td class="px-5 py-3 text-right">{{ number_format((float) $transaction->quantity, 2) }}</td>
                            <td class="px-5 py-3">
                                @if ($transaction->reference_type)
                                    {{ $transaction->reference_type->label() }}（ID: {{ $transaction->reference_id }}）
                                @else
                                    <span class="text-[#8a90a0]">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="px-[26px] py-6 text-center text-sm text-[#8a90a0]">入出庫の記録はまだありません。</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="flex items-center justify-between">
        <a href="{{ route('inventories.index') }}" class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">一覧に戻る</a>
        {{-- 数量が残っている在庫レコードは削除できない（コントローラー側でも拒否する）。 --}}
        @can(\App\Enums\PermissionCode::InventoryDelete->value)
            @if ($inventory->isEmpty())
                <button type="button" onclick="document.getElementById('delete-inventory-form').requestSubmit()"
                    class="inline-flex h-9 items-center justify-center rounded-md bg-[#111111] px-4 text-sm font-semibold text-white">削除</button>
            @else
                <p class="m-0 text-xs text-[#8a90a0]">実在庫数・引当残数がいずれも0になると削除できます。</p>
            @endif
        @endcan
    </div>

    @can(\App\Enums\PermissionCode::InventoryDelete->value)
        @if ($inventory->isEmpty())
            <form id="delete-inventory-form" method="POST" action="{{ route('inventories.destroy', $inventory) }}"
                onsubmit="return confirm('この在庫レコードを削除します。よろしいですか？');" class="hidden">
                @csrf
                @method('DELETE')
            </form>
        @endif
    @endcan
</x-app-layout>
