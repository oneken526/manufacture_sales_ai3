<x-app-layout title="在庫">

    <div class="mb-6">
        <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">マスタ管理 ／ 在庫</p>
        <h1 class="text-[22px] font-bold tracking-tight">在庫</h1>
    </div>

    @if (session('status'))
        <x-alert>{{ session('status') }}</x-alert>
    @endif

    @if (session('error'))
        <x-alert tone="error">{{ session('error') }}</x-alert>
    @endif

    <x-search-panel :action="route('inventories.index')" :cols="3">
        {{-- 商品はコード・名称の一部で絞り込んで選ぶ（価格・見積・受注の一覧と同じ）。 --}}
        <x-search-combobox name="product_id" label="商品" :items="$products" />
        <x-search-select name="warehouse_id" label="倉庫"
            :options="$warehouses->mapWithKeys(fn ($warehouse) => [$warehouse->id => $warehouse->code.'：'.$warehouse->name])->all()" />
        <x-search-select name="stock" label="在庫状況" :options="['in_stock' => '有効在庫あり', 'out_of_stock' => '有効在庫なし']" />
    </x-search-panel>

    <div class="overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#c0c4cc] px-5 py-3.5">
            @can(\App\Enums\PermissionCode::InventoryCreate->value)
                <a href="{{ route('inventories.create') }}" class="inline-flex h-9 items-center justify-center gap-1.5 rounded-md bg-[#ea580c] px-4 text-sm font-semibold text-white">＋ 在庫レコードを追加</a>
            @else
                <span></span>
            @endcan
            <x-list-pager :paginator="$inventories" />
        </div>
        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-sm">
                <thead>
                    <tr class="border-b border-[#c0c4cc] text-left text-[#565d6b]">
                        <th class="px-5 py-3 font-semibold">操作</th>
                        <th class="px-5 py-3 font-semibold">商品</th>
                        <th class="px-5 py-3 font-semibold">倉庫</th>
                        <th class="px-5 py-3 text-right font-semibold">実在庫数</th>
                        <th class="px-5 py-3 text-right font-semibold">引当残数</th>
                        <th class="px-5 py-3 text-right font-semibold">有効在庫数</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($inventories as $inventory)
                        <tr class="border-b border-[#eef0f3] bg-white last:border-0">
                            <td class="px-5 py-3">
                                <a href="{{ route('inventories.show', $inventory) }}" class="inline-flex h-9 items-center justify-center rounded-md bg-[#565d6b] px-3 text-[13px] font-semibold text-white">詳細</a>
                            </td>
                            <td class="px-5 py-3">
                                <span class="font-mono text-[13px] text-[#8a90a0]">{{ $inventory->product?->code }}</span>
                                {{ $inventory->product?->name }}
                            </td>
                            <td class="px-5 py-3">{{ $inventory->warehouse?->name }}</td>
                            <td class="px-5 py-3 text-right">{{ number_format((float) $inventory->actual_quantity, 2) }}</td>
                            <td class="px-5 py-3 text-right">{{ number_format((float) $inventory->allocated_quantity, 2) }}</td>
                            <td class="px-5 py-3 text-right font-semibold">{{ number_format($inventory->available_quantity, 2) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-5 py-6 text-center text-sm text-[#8a90a0]">該当する在庫がありません。</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($inventories->hasPages())
            <div class="border-t border-[#c0c4cc] px-5 py-3.5">
                <x-list-pager :paginator="$inventories" />
            </div>
        @endif
    </div>

    <p class="mt-3 text-xs text-[#8a90a0]">
        有効在庫数（販売可能数）＝ 実在庫数 − 引当残数。引当済みの数量は実在庫としては存在しますが、新たな受注には使えません。
        数量は入庫・出庫・引当の処理で更新されます（この画面からは変更できません）。
    </p>
</x-app-layout>
