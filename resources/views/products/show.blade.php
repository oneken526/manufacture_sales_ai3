<x-app-layout title="商品詳細">

    <a href="{{ route('products.index') }}" class="mb-3 inline-block text-sm text-[#565d6b] hover:underline">&larr; 商品一覧に戻る</a>

    <div class="mb-4 flex items-center justify-between">
        <div>
            <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">マスタ管理 ／ 商品マスタ</p>
            <h1 class="text-[22px] font-bold tracking-tight">商品詳細</h1>
        </div>
        @if ($product->is_active)
            <x-badge tone="teal">有効</x-badge>
        @else
            <x-badge tone="muted">販売終了</x-badge>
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

        <div class="mb-4 grid grid-cols-2 gap-4">
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">商品コード</p>
                <p class="font-mono text-sm">{{ $product->code }}</p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">商品名</p>
                <p class="text-sm">{{ $product->name }}</p>
            </div>
        </div>

        <div class="grid grid-cols-2 gap-4">
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">規格</p>
                <p class="text-sm">{{ $product->spec ?: '（未登録）' }}</p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">単位</p>
                <p class="text-sm">{{ $product->unit }}</p>
            </div>
        </div>
    </div>

    <div class="mb-6 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
        <p class="mb-1 text-[15px] font-bold">単価・税区分</p>
        <p class="mb-4 text-xs text-[#8a90a0]">標準単価は基準値です。得意先別・期間別の単価は価格マスタが優先されます。</p>

        <div class="mb-4 grid grid-cols-2 gap-4">
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">標準単価</p>
                <p class="text-sm">{{ $product->standard_price === null ? '（未設定）' : number_format((float) $product->standard_price) . ' 円' }}</p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">仕入単価</p>
                <p class="text-sm">{{ $product->cost_price === null ? '（未設定）' : number_format((float) $product->cost_price) . ' 円' }}</p>
            </div>
        </div>

        <div class="grid grid-cols-2 gap-4">
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">税区分</p>
                <p class="text-sm">{{ $product->tax_category?->label() ?? '（未設定）' }}</p>
                {{-- 量り売りの商品だけ、見積・受注の明細の数量に小数を入力できる（2026-11-01 ユーザー判断）。 --}}
                <p class="mt-4 mb-1.5 text-[13px] font-semibold text-[#565d6b]">量り売り</p>
                <p class="text-sm">{{ $product->is_sold_by_weight ? 'する' : 'しない' }}</p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">商品カテゴリ</p>
                <p class="text-sm">{{ $product->category ?: '（未登録）' }}</p>
            </div>
        </div>
    </div>

    {{-- ロット管理の設定（004a design_inventory.html「商品マスタ・倉庫マスタに足す項目」）。 --}}
    <div class="mb-6 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
        <p class="mb-4 text-[15px] font-bold">在庫</p>

        <div class="grid grid-cols-3 gap-4">
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">ロット管理</p>
                <p class="text-sm">{{ $product->is_lot_managed ? 'する' : 'しない' }}</p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">賞味期限の必須</p>
                <p class="text-sm">{{ $product->is_lot_managed ? ($product->expiry_required ? '必須' : '任意') : '—' }}</p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">期限間近とする日数</p>
                <p class="text-sm">
                    @if (! $product->is_lot_managed)
                        —
                    @elseif ($product->expiry_warning_days === null)
                        {{ \App\Models\Lot::DEFAULT_EXPIRY_WARNING_DAYS }}日（空のときの既定）
                    @else
                        {{ $product->expiry_warning_days }}日
                    @endif
                </p>
            </div>
        </div>
    </div>

    <div class="flex items-center justify-between">
        <div class="flex gap-2">
            @can(\App\Enums\PermissionCode::ProductUpdate->value)
                <a href="{{ route('products.edit', $product) }}" class="inline-flex h-9 items-center justify-center rounded-md bg-[#16a34a] px-4 text-sm font-semibold text-white">編集</a>
            @endcan
            <a href="{{ route('products.index') }}" class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">一覧に戻る</a>
        </div>
        @can(\App\Enums\PermissionCode::ProductDelete->value)
            <button type="button" onclick="document.getElementById('delete-product-form').requestSubmit()"
                class="inline-flex h-9 items-center justify-center rounded-md bg-[#111111] px-4 text-sm font-semibold text-white">削除</button>
        @endcan
    </div>

    @can(\App\Enums\PermissionCode::ProductDelete->value)
        <form id="delete-product-form" method="POST" action="{{ route('products.destroy', $product) }}"
            onsubmit="return confirm('この商品を削除します。この商品に設定された価格（全得意先共通を含む）も併せて削除されます。販売終了の場合は削除ではなく「無効にする」を推奨します。よろしいですか？');" class="hidden">
            @csrf
            @method('DELETE')
        </form>
    @endcan
</x-app-layout>
