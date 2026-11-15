<x-app-layout title="価格マスタ">

    <div class="mb-6">
        <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">マスタ管理 ／ 価格マスタ</p>
        <h1 class="text-[22px] font-bold tracking-tight">価格マスタ</h1>
    </div>

    @if (session('status'))
        <x-alert>{{ session('status') }}</x-alert>
    @endif

    @if (session('error'))
        <x-alert tone="error">{{ session('error') }}</x-alert>
    @endif

    <x-search-panel :action="route('prices.index')" :cols="3">
        {{-- 得意先・商品はコード・名称の一部で絞り込んで選ぶ（見積・受注・在庫の一覧と同じ）。 --}}
        <x-search-combobox name="customer_id" label="得意先" :items="$customers" :prepend="['shared' => '全得意先共通のみ']" />
        <x-search-combobox name="product_id" label="商品" :items="$products" />
        <x-search-text name="effective_on" label="適用日" type="date" hint="指定した日に有効な価格だけを表示します。" />
    </x-search-panel>

    <div class="overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#c0c4cc] px-5 py-3.5">
            @can(\App\Enums\PermissionCode::PriceCreate->value)
                <a href="{{ route('prices.create') }}" class="inline-flex h-9 items-center justify-center gap-1.5 rounded-md bg-[#ea580c] px-4 text-sm font-semibold text-white">＋ 新規追加</a>
            @else
                <span></span>
            @endcan
            {{-- ページネーションの単位は商品。1商品にぶら下がる価格はページ内に必ず揃う。 --}}
            <x-list-pager :paginator="$productsWithPrices" unit="商品" :suffix="'（価格'.$priceCountInPage.'件）'" />
        </div>
        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-sm">
                <thead>
                    <tr class="border-b border-[#c0c4cc] text-left text-[#565d6b]">
                        <th class="px-5 py-3 font-semibold">操作</th>
                        <th class="px-5 py-3 font-semibold">得意先</th>
                        <th class="px-5 py-3 font-semibold">単価</th>
                        <th class="px-5 py-3 font-semibold">適用期間</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($productsWithPrices as $product)
                        {{-- 商品の見出し行。同じ商品の価格をこの下にまとめる。 --}}
                        <tr class="border-b border-[#c0c4cc] bg-[#f5f6f8]">
                            <td colspan="4" class="px-5 py-2.5">
                                <div class="flex flex-wrap items-center gap-3">
                                    <span class="font-mono text-[13px] text-[#8a90a0]">{{ $product->code }}</span>
                                    <span class="text-sm font-bold">{{ $product->name }}</span>
                                    @if ($product->spec)
                                        <span class="text-xs text-[#8a90a0]">{{ $product->spec }}</span>
                                    @endif
                                    <span class="text-xs text-[#565d6b]">
                                        標準単価 {{ $product->standard_price === null ? '未設定' : number_format((float) $product->standard_price) . ' 円' }}
                                    </span>
                                    @unless ($product->is_active)
                                        <x-badge tone="muted">販売終了</x-badge>
                                    @endunless
                                </div>
                            </td>
                        </tr>
                        @foreach ($product->prices as $price)
                            <tr class="border-b border-[#eef0f3] bg-white">
                                <td class="px-5 py-3">
                                    <a href="{{ route('prices.show', $price) }}" class="inline-flex h-9 items-center justify-center rounded-md bg-[#565d6b] px-3 text-[13px] font-semibold text-white">詳細</a>
                                </td>
                                <td class="px-5 py-3">
                                    @if ($price->customer)
                                        {{ $price->customer->name }}
                                    @else
                                        <x-badge tone="neutral">全得意先共通</x-badge>
                                    @endif
                                </td>
                                <td class="px-5 py-3">{{ number_format((float) $price->unit_price) }} 円</td>
                                <td class="px-5 py-3">
                                    {{ $price->valid_from?->format('Y/m/d') }} 〜 {{ $price->valid_to?->format('Y/m/d') ?? '無期限' }}
                                </td>
                            </tr>
                        @endforeach
                    @empty
                        <tr>
                            <td colspan="4" class="px-5 py-6 text-center text-sm text-[#8a90a0]">該当する価格がありません。</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($productsWithPrices->hasPages())
            <div class="border-t border-[#c0c4cc] px-5 py-3.5">
                <x-list-pager :paginator="$productsWithPrices" unit="商品" :suffix="'（価格'.$priceCountInPage.'件）'" />
            </div>
        @endif
    </div>

    <p class="mt-3 text-xs text-[#8a90a0]">
        一覧には得意先ごとに、基準日（適用日を指定しなければ今日）の単価を1件だけ表示します。基準日に有効な価格が無い場合は、次に始まる価格を表示します。過去・将来の価格は詳細画面で確認できます。
        得意先を指定して検索すると、その得意先の価格に加えて全得意先共通の価格も表示します（見積・受注でその得意先に使われる単価が分かるようにするため）。
    </p>
    <p class="mt-1 text-xs text-[#8a90a0]">
        同じ商品に複数の価格が設定されている場合、対象日の単価は「優先順位が高い → 適用開始日が新しい → 後から登録した」順で1件に決まります。得意先を指定した個別価格の優先順位は{{ \App\Models\Price::PRIORITY_CUSTOMER }}、全得意先共通は{{ \App\Models\Price::PRIORITY_SHARED }}です。
    </p>
</x-app-layout>
