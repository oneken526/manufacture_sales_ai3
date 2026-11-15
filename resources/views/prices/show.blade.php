<x-app-layout title="価格詳細">

    <a href="{{ route('prices.index') }}" class="mb-3 inline-block text-sm text-[#565d6b] hover:underline">&larr; 価格一覧に戻る</a>

    <div class="mb-4 flex items-center justify-between">
        <div>
            <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">マスタ管理 ／ 価格マスタ</p>
            <h1 class="text-[22px] font-bold tracking-tight">価格詳細</h1>
        </div>
        @if ($price->customer)
            <x-badge tone="accent">得意先別価格</x-badge>
        @else
            <x-badge tone="neutral">全得意先共通</x-badge>
        @endif
    </div>

    @if (session('status'))
        <x-alert>{{ session('status') }}</x-alert>
    @endif

    @if (session('error'))
        <x-alert tone="error">{{ session('error') }}</x-alert>
    @endif

    <div class="mb-4 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
        <p class="mb-4 text-[15px] font-bold">適用対象</p>

        <div class="grid grid-cols-2 gap-4">
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">得意先</p>
                <p class="text-sm">{{ $price->customer ? $price->customer->code . '：' . $price->customer->name : '全得意先共通' }}</p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">商品</p>
                <p class="text-sm">{{ $price->product ? $price->product->code . '：' . $price->product->name : '—' }}</p>
            </div>
        </div>
    </div>

    {{-- 同じ得意先・商品の価格のまとまり（2026-11-07 ユーザー判断）。どの価格の ID で開いても同じまとまりを出す。
         一覧は得意先ごとに基準日の1行だけを出すため、過去・将来の価格はここで確認する。直すときは「編集」でまとめて直す。 --}}
    <div class="mb-6 overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
        <div class="border-b border-[#c0c4cc] px-[26px] py-4">
            <p class="text-[15px] font-bold">この得意先・商品の価格</p>
            <p class="mt-1 text-xs text-[#8a90a0]">同じ得意先（全得意先共通の場合は共通の価格）・同じ商品の価格を、終了したものも含めて適用開始日の新しい順に表示します。適用終了日は自動で決まり、1つ新しい価格の開始日の前日です（いちばん新しい価格は無期限）。「適用中」は今日の見積・受注で使われる単価です（まだ始まっていない価格だけのときは「次に適用」）。</p>
        </div>
        <table class="w-full border-collapse text-sm">
            <thead>
                <tr class="border-b border-[#c0c4cc] text-left whitespace-nowrap text-[#565d6b]">
                    <th class="px-5 py-3 font-semibold">単価</th>
                    <th class="px-5 py-3 font-semibold">適用開始日</th>
                    <th class="px-5 py-3 font-semibold">適用終了日</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($samePrices as $samePrice)
                    {{-- 今日の基準で一覧に出る行（一覧と同じ決め方）に印を付ける。 --}}
                    @php $isShown = $samePrice->getKey() === $shownRowId; @endphp
                    <tr @class(['border-b border-[#eef0f3] last:border-0', 'bg-[#2563eb]/8' => $isShown])>
                        <td class="px-5 py-3">
                            {{ \App\Support\Decimal::formatAmount((string) $samePrice->unit_price) }} 円
                            @if ($isShown)
                                <x-badge tone="accent" class="ml-2">{{ $shownRowStarted ? '適用中' : '次に適用' }}</x-badge>
                            @endif
                        </td>
                        <td class="px-5 py-3">{{ $samePrice->valid_from?->format('Y/m/d') }}</td>
                        <td class="px-5 py-3">{{ $samePrice->valid_to?->format('Y/m/d') ?? '無期限' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    {{-- 削除は編集画面で行を消して保存する（1件ずつ削除する入口は持たない。2026-11-07 ユーザー判断）。 --}}
    <div class="flex gap-2">
        @can(\App\Enums\PermissionCode::PriceUpdate->value)
            <a href="{{ route('prices.edit', $price) }}" class="inline-flex h-9 items-center justify-center rounded-md bg-[#16a34a] px-4 text-sm font-semibold text-white">編集</a>
        @endcan
        <a href="{{ route('prices.index') }}" class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">一覧に戻る</a>
    </div>
</x-app-layout>
