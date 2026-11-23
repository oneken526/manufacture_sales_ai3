@php
    // 差（数えた数 − 帳簿の数）の集計。ここで初めて帳簿の数と差を出す。
    $uncounted = $stocktake->details->whereNull('counted_quantity')->count();
    $differenceRows = 0;
    $increase = '0.00';
    $decrease = '0.00';

    foreach ($stocktake->details as $detail) {
        $difference = $detail->difference();

        if ($difference === null || bccomp($difference, '0', 2) === 0) {
            continue;
        }

        $differenceRows++;
        bccomp($difference, '0', 2) > 0 ? $increase = bcadd($increase, $difference, 2) : $decrease = bcadd($decrease, $difference, 2);
    }
@endphp

<x-app-layout title="差の確認・確定">

    <a href="{{ route('stocktakes.show', $stocktake) }}" class="mb-3 inline-block text-sm text-[#565d6b] hover:underline">&larr; 棚卸詳細に戻る</a>

    <div class="mb-4">
        <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">在庫管理 ／ 棚卸</p>
        <h1 class="text-[22px] font-bold tracking-tight">差の確認・確定（{{ $stocktake->stocktake_no }}・{{ $stocktake->warehouse?->name }}）</h1>
    </div>

    @if (session('error'))
        <x-alert tone="error">{{ session('error') }}</x-alert>
    @endif

    <div x-data="{ onlyDifference: false }">
        <div class="mb-4 flex flex-wrap items-center gap-6 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-4 text-sm">
            <span>全 {{ $stocktake->details->count() }} 行</span>
            <span>差のある行 {{ $differenceRows }} 行</span>
            <span class="text-[#16a34a]">増えた数の合計 +{{ \App\Support\Decimal::formatQuantity($increase) }}</span>
            <span class="text-[#b91c1c]">減った数の合計 {{ \App\Support\Decimal::formatQuantity($decrease) }}</span>
            <label class="ml-auto flex h-9 items-center gap-2">
                <input type="checkbox" x-model="onlyDifference">
                差のある行だけ
            </label>
        </div>

        <div class="mb-4 overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-sm">
                    <thead>
                        <tr class="border-b border-[#c0c4cc] text-left whitespace-nowrap text-[#565d6b]">
                            <th class="px-4 py-3 font-semibold">行</th>
                            <th class="px-4 py-3 font-semibold">商品</th>
                            <th class="px-4 py-3 font-semibold">ロット</th>
                            <th class="px-4 py-3 text-right font-semibold">帳簿の数</th>
                            <th class="px-4 py-3 text-right font-semibold">数えた数</th>
                            <th class="px-4 py-3 text-right font-semibold">差</th>
                            <th class="px-4 py-3 font-semibold">注意</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($stocktake->details as $detail)
                            @php
                                $difference = $detail->difference();
                                $sign = $difference === null ? 0 : bccomp($difference, '0', 2);
                                $allocatedQuantity = $allocated[\App\Services\Inventory\StockLine::keyOf($stocktake->warehouse_id, $detail->product_id, $detail->lot_id)] ?? '0.00';
                                // 確定後の実在庫（数えた数）が引当残数を下回る（S8。004a の時点では引当は0）。
                                $belowAllocated = $detail->counted_quantity !== null && bccomp((string) $detail->counted_quantity, $allocatedQuantity, 2) < 0;
                            @endphp
                            <tr class="border-b border-[#eef0f3] whitespace-nowrap last:border-0" @if ($sign === 0 && $detail->counted_quantity !== null) x-show="! onlyDifference" @endif>
                                <td class="px-4 py-3">{{ $detail->line_no }}</td>
                                <td class="min-w-[160px] px-4 py-3 whitespace-normal">
                                    <span class="font-mono text-[13px] text-[#8a90a0]">{{ $detail->product?->code }}</span>
                                    {{ $detail->product?->name }}
                                    @if ($detail->is_added)
                                        <x-badge tone="neutral">追加した行</x-badge>
                                    @endif
                                </td>
                                <td class="px-4 py-3">{{ $detail->lot?->lot_no ?? '—' }}</td>
                                <td class="px-4 py-3 text-right">{{ \App\Support\Decimal::formatQuantity((string) $detail->book_quantity) }}</td>
                                <td class="px-4 py-3 text-right">
                                    @if ($detail->counted_quantity === null)
                                        <span class="font-semibold text-[#b91c1c]">未入力</span>
                                    @else
                                        {{ \App\Support\Decimal::formatQuantity((string) $detail->counted_quantity) }} {{ $detail->product?->unit }}
                                    @endif
                                </td>
                                <td @class(['px-4 py-3 text-right', 'text-[#16a34a]' => $sign > 0, 'text-[#b91c1c]' => $sign < 0])>
                                    {{ $difference === null || $sign === 0 ? '—' : ($sign > 0 ? '+' : '').\App\Support\Decimal::formatQuantity($difference) }}
                                </td>
                                <td class="px-4 py-3">
                                    @if ($belowAllocated)
                                        <x-badge tone="warning">引当 {{ \App\Support\Decimal::formatQuantity($allocatedQuantity) }} を下回ります</x-badge>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <form method="POST" action="{{ route('stocktakes.confirm', $stocktake) }}"
        onsubmit="return confirm('差のある {{ $differenceRows }} 行を在庫に反映して棚卸を確定します。確定すると元に戻せません。よろしいですか？');">
        @csrf
        @method('PATCH')
        <input type="hidden" name="version" value="{{ $stocktake->version }}">

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('stocktakes.count', $stocktake) }}" class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">実数の入力に戻る</a>
            <button type="submit" @disabled($uncounted > 0)
                class="inline-flex h-9 items-center justify-center rounded-md bg-[#2563eb] px-4 text-sm font-semibold text-white disabled:opacity-40">確定</button>
            @if ($uncounted > 0)
                <span class="text-xs text-[#b91c1c]">未入力の行が {{ $uncounted }} 行あります</span>
            @endif
        </div>
    </form>
</x-app-layout>
