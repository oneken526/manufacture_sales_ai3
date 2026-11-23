<x-app-layout title="在庫詳細">

    <a href="{{ route('inventories.index') }}" class="mb-3 inline-block text-sm text-[#565d6b] hover:underline">&larr; 在庫一覧に戻る</a>

    @php
        $unit = $inventory->product?->unit;
        $available = $inventory->available_quantity;
    @endphp

    <div class="mb-4 flex items-center justify-between">
        <div>
            <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">在庫管理 ／ 在庫一覧</p>
            <h1 class="text-[22px] font-bold tracking-tight">在庫詳細</h1>
        </div>
        @if (bccomp($available, '0', 2) > 0)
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

    @if ($stocktake)
        <div class="mb-4 rounded-r-md border-l-2 border-[#b45309] bg-[#b45309]/10 px-3.5 py-2.5 text-[13px] text-[#b45309]">
            この倉庫は棚卸中です（<a href="{{ route('stocktakes.show', $stocktake) }}" class="font-mono font-semibold underline">{{ $stocktake->stocktake_no }}</a>）。在庫は動かせません。
        </div>
    @endif

    <div class="mb-4 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
        <p class="mb-4 text-[15px] font-bold">対象</p>

        <div class="grid grid-cols-3 gap-4">
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">商品</p>
                <p class="text-sm">{{ $inventory->product?->code }}：{{ $inventory->product?->name }}</p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">倉庫</p>
                <p class="flex flex-wrap items-center gap-2 text-sm">
                    {{ $inventory->warehouse?->code }}：{{ $inventory->warehouse?->name }}
                    <x-warehouse-type-badge :warehouse="$inventory->warehouse" />
                </p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">ロット</p>
                @if ($inventory->lot)
                    <p class="flex flex-wrap items-center gap-2 text-sm">
                        <a href="{{ route('lots.show', $inventory->lot) }}" class="font-mono text-[#2563eb] hover:underline">{{ $inventory->lot->lot_no }}</a>
                        <x-lot-expiry-badge :lot="$inventory->lot" />
                    </p>
                    <p class="mt-1 text-xs text-[#8a90a0]">
                        賞味期限 {{ $inventory->lot->expiry_date?->format('Y-m-d') ?? '—' }}
                        ／ 製造日 {{ $inventory->lot->manufactured_date?->format('Y-m-d') ?? '—' }}
                    </p>
                @else
                    <p class="text-sm text-[#8a90a0]">—（ロット管理しない商品）</p>
                @endif
            </div>
        </div>
    </div>

    <div class="mb-4 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
        <p class="mb-1 text-[15px] font-bold">数量</p>
        <p class="mb-4 text-xs text-[#8a90a0]">数は入庫・在庫調整・倉庫間移動・棚卸で変わります（この画面からは変更できません）。</p>

        <div class="grid grid-cols-4 gap-4">
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">実在庫数</p>
                <p class="text-sm">{{ \App\Support\Decimal::formatStock($inventory->actual_quantity) }} {{ $unit }}</p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">引当残数</p>
                <p class="text-sm">{{ \App\Support\Decimal::formatStock($inventory->allocated_quantity) }} {{ $unit }}</p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">有効在庫数</p>
                <p @class(['text-sm font-bold', 'text-[#b91c1c]' => bccomp($available, '0', 2) < 0])>{{ \App\Support\Decimal::formatStock($available) }} {{ $unit }}</p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">移動中（入荷待ち）</p>
                <p class="text-sm">
                    @if (bccomp($inTransit, '0', 2) === 0)
                        <span class="text-[#8a90a0]">—</span>
                    @else
                        {{ \App\Support\Decimal::formatStock($inTransit) }} {{ $unit }}
                    @endif
                </p>
            </div>
        </div>
    </div>

    <div class="mb-6 overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#c0c4cc] px-[26px] py-4">
            <div>
                <p class="text-[15px] font-bold">入出庫履歴</p>
                <p class="mt-1 text-xs text-[#8a90a0]">記録は書き換えません。取り消すと、取り消した元の記録を指す逆向きの記録が追加されます。</p>
            </div>
            <x-list-pager :paginator="$transactions" />
        </div>
        <x-inventory-transactions-table :transactions="$transactions" :reference-links="$referenceLinks" :unit="$unit" />
        @if ($transactions->hasPages())
            <div class="border-t border-[#c0c4cc] px-5 py-3.5">
                <x-list-pager :paginator="$transactions" />
            </div>
        @endif
    </div>

    <div class="flex items-center gap-2">
        {{-- この在庫の倉庫と1行目（商品・ロット）を入れて在庫調整の登録を開く（期限切れの在庫を廃棄するときなど。design_adjustment.html）。 --}}
        @can(\App\Enums\PermissionCode::InventoryUpdate->value)
            <a href="{{ route('inventory-adjustments.create', ['inventory_id' => $inventory->id]) }}" class="inline-flex h-9 items-center justify-center rounded-md bg-[#ea580c] px-4 text-sm font-semibold text-white">＋ 在庫調整を登録</a>
        @endcan
        <a href="{{ route('inventories.index') }}" class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">一覧に戻る</a>
    </div>
</x-app-layout>
