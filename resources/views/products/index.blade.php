<x-app-layout title="商品マスタ">

    <div class="mb-6">
        <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">マスタ管理 ／ 商品マスタ</p>
        <h1 class="text-[22px] font-bold tracking-tight">商品マスタ</h1>
    </div>

    @if (session('status'))
        <x-alert>{{ session('status') }}</x-alert>
    @endif

    @if (session('error'))
        <x-alert tone="error">{{ session('error') }}</x-alert>
    @endif

    <x-search-panel :action="route('products.index')" :cols="6">
        <x-search-text name="code" label="商品コード" placeholder="例：P0001" class="col-span-3" />
        <x-search-text name="name" label="商品名" class="col-span-3" />
        <x-search-select name="category" label="商品カテゴリ" :options="array_combine($categoryOptions, $categoryOptions)" class="col-span-2" />
        <x-search-select name="tax_category" label="税区分" :options="\App\Enums\TaxCategory::options()" class="col-span-2" />
        <x-search-select name="status" label="状態" :options="['active' => '有効のみ', 'inactive' => '無効のみ（販売終了）', 'all' => 'すべて']" :blank="false" default="active" class="col-span-2" />
    </x-search-panel>

    <div class="overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#c0c4cc] px-5 py-3.5">
            @can(\App\Enums\PermissionCode::ProductCreate->value)
                <a href="{{ route('products.create') }}" class="inline-flex h-9 items-center justify-center gap-1.5 rounded-md bg-[#ea580c] px-4 text-sm font-semibold text-white">＋ 新規追加</a>
            @else
                <span></span>
            @endcan
            <x-list-pager :paginator="$products" />
        </div>
        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-sm">
                <thead>
                    <tr class="border-b border-[#c0c4cc] text-left text-[#565d6b]">
                        <th class="px-5 py-3 font-semibold">操作</th>
                        <th class="px-5 py-3 font-semibold">商品コード</th>
                        <th class="px-5 py-3 font-semibold">商品名</th>
                        <th class="px-5 py-3 font-semibold">規格</th>
                        <th class="px-5 py-3 font-semibold">単位</th>
                        <th class="px-5 py-3 font-semibold">標準単価</th>
                        <th class="px-5 py-3 font-semibold">税区分</th>
                        <th class="px-5 py-3 font-semibold">ロット</th>
                        <th class="px-5 py-3 font-semibold">状態</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($products as $product)
                        <tr class="border-b border-[#eef0f3] bg-white last:border-0">
                            <td class="px-5 py-3">
                                <a href="{{ route('products.show', $product) }}" class="inline-flex h-9 items-center justify-center rounded-md bg-[#565d6b] px-3 text-[13px] font-semibold text-white">詳細</a>
                            </td>
                            <td class="px-5 py-3 font-mono">{{ $product->code }}</td>
                            <td class="px-5 py-3">{{ $product->name }}</td>
                            <td class="px-5 py-3">{{ $product->spec ?: '—' }}</td>
                            <td class="px-5 py-3">{{ $product->unit }}</td>
                            <td class="px-5 py-3">{{ $product->standard_price === null ? '—' : number_format((float) $product->standard_price) . ' 円' }}</td>
                            <td class="px-5 py-3">{{ $product->tax_category?->label() ?? '—' }}</td>
                            <td class="px-5 py-3">
                                @if ($product->is_lot_managed)
                                    <x-badge tone="accent">ロット</x-badge>
                                @endif
                            </td>
                            <td class="px-5 py-3">
                                @if ($product->is_active)
                                    <x-badge tone="teal">有効</x-badge>
                                @else
                                    <x-badge tone="muted">販売終了</x-badge>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="px-5 py-6 text-center text-sm text-[#8a90a0]">該当する商品がありません。</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($products->hasPages())
            <div class="border-t border-[#c0c4cc] px-5 py-3.5">
                <x-list-pager :paginator="$products" />
            </div>
        @endif
    </div>
</x-app-layout>
