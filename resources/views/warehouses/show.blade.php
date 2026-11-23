<x-app-layout title="倉庫詳細">

    <a href="{{ route('warehouses.index') }}" class="mb-3 inline-block text-sm text-[#565d6b] hover:underline">&larr; 倉庫一覧に戻る</a>

    <div class="mb-4 flex items-center justify-between">
        <div>
            <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">マスタ管理 ／ 倉庫マスタ</p>
            <h1 class="text-[22px] font-bold tracking-tight">倉庫詳細</h1>
        </div>
        @if ($warehouse->is_active)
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

    <div class="mb-6 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
        <p class="mb-4 text-[15px] font-bold">基本情報</p>

        <div class="mb-4 grid grid-cols-2 gap-4">
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">倉庫コード</p>
                <p class="font-mono text-sm">{{ $warehouse->code }}</p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">倉庫名</p>
                <p class="text-sm">{{ $warehouse->name }}</p>
            </div>
        </div>

        <div class="grid grid-cols-2 gap-4">
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">所属拠点</p>
                <p class="text-sm">{{ $warehouse->office?->name ?? '（拠点に紐づけない）' }}</p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">倉庫の区分</p>
                <p class="flex items-center gap-2 text-sm">{{ $warehouse->warehouse_type?->label() }} <x-warehouse-type-badge :warehouse="$warehouse" /></p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">状態</p>
                <p class="text-sm">{{ $warehouse->is_active ? '有効' : '無効' }}</p>
            </div>
        </div>
    </div>

    <div class="flex items-center justify-between">
        <div class="flex gap-2">
            @can(\App\Enums\PermissionCode::WarehouseUpdate->value)
                <a href="{{ route('warehouses.edit', $warehouse) }}" class="inline-flex h-9 items-center justify-center rounded-md bg-[#16a34a] px-4 text-sm font-semibold text-white">編集</a>
            @endcan
            <a href="{{ route('warehouses.index') }}" class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">一覧に戻る</a>
        </div>
        @can(\App\Enums\PermissionCode::WarehouseDelete->value)
            <button type="button" onclick="document.getElementById('delete-warehouse-form').requestSubmit()"
                class="inline-flex h-9 items-center justify-center rounded-md bg-[#111111] px-4 text-sm font-semibold text-white">削除</button>
        @endcan
    </div>

    @can(\App\Enums\PermissionCode::WarehouseDelete->value)
        <form id="delete-warehouse-form" method="POST" action="{{ route('warehouses.destroy', $warehouse) }}"
            onsubmit="return confirm('この倉庫を削除します。よろしいですか？');" class="hidden">
            @csrf
            @method('DELETE')
        </form>
    @endcan
</x-app-layout>
