<x-app-layout title="棚卸詳細">

    <a href="{{ route('stocktakes.index') }}" class="mb-3 inline-block text-sm text-[#565d6b] hover:underline">&larr; 棚卸一覧に戻る</a>

    @php
        // 実施中は帳簿の数と差を出さない（数える人が帳簿の数につられないように。design.html D9）。
        $showBook = ! $stocktake->isInProgress();
    @endphp

    <div class="mb-4 flex items-center justify-between">
        <div>
            <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">在庫管理 ／ 棚卸</p>
            <h1 class="text-[22px] font-bold tracking-tight">棚卸詳細</h1>
        </div>
        <x-stocktake-status-badge :status="$stocktake->status" />
    </div>

    @if (session('status'))
        <x-alert>{{ session('status') }}</x-alert>
    @endif

    @if (session('error'))
        <x-alert tone="error">{{ session('error') }}</x-alert>
    @endif

    <div class="mb-4 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
        <p class="mb-4 text-[15px] font-bold">棚卸</p>

        <div class="mb-4 grid grid-cols-4 gap-4">
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">棚卸番号</p>
                <p class="font-mono text-sm">{{ $stocktake->stocktake_no }}</p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">倉庫</p>
                <p class="flex flex-wrap items-center gap-2 text-sm">{{ $stocktake->warehouse?->code }}：{{ $stocktake->warehouse?->name }} <x-warehouse-type-badge :warehouse="$stocktake->warehouse" /></p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">棚卸日</p>
                <p class="text-sm">{{ $stocktake->stocktake_date?->format('Y/m/d') }}</p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">進み具合</p>
                <p class="text-sm">入力済 {{ $stocktake->counted_count }} / 全 {{ $stocktake->details->count() }} 行</p>
            </div>
        </div>

        <div class="mb-4">
            <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">備考</p>
            <p class="text-sm whitespace-pre-line">{{ $stocktake->note ?: '—' }}</p>
        </div>

        <div class="grid grid-cols-3 gap-4">
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">開始</p>
                <p class="text-sm">{{ $stocktake->startedBy?->name ?? '—' }}（{{ $stocktake->created_at?->format('Y/m/d H:i') }}）</p>
            </div>
            @if ($stocktake->confirmed_at)
                <div>
                    <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">確定</p>
                    <p class="text-sm">{{ $stocktake->confirmedBy?->name ?? '—' }}（{{ $stocktake->confirmed_at->format('Y/m/d H:i') }}）</p>
                </div>
            @endif
            @if ($stocktake->cancelled_at)
                <div>
                    <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">取りやめ</p>
                    <p class="text-sm">{{ $stocktake->cancelledBy?->name ?? '—' }}（{{ $stocktake->cancelled_at->format('Y/m/d H:i') }}）</p>
                </div>
            @endif
        </div>
    </div>

    <div class="mb-6 overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
        <div class="border-b border-[#c0c4cc] px-[26px] py-4">
            <p class="text-[15px] font-bold">棚卸表</p>
            @unless ($showBook)
                <p class="mt-1 text-xs text-[#8a90a0]">実施中は帳簿の数と差を表示しません（差の確認の画面で表示します）。</p>
            @endunless
        </div>
        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-sm">
                <thead>
                    <tr class="border-b border-[#c0c4cc] text-left whitespace-nowrap text-[#565d6b]">
                        <th class="px-4 py-3 font-semibold">行</th>
                        <th class="px-4 py-3 font-semibold">商品</th>
                        <th class="px-4 py-3 font-semibold">ロット</th>
                        @if ($showBook)
                            <th class="px-4 py-3 text-right font-semibold">帳簿の数</th>
                        @endif
                        <th class="px-4 py-3 text-right font-semibold">数えた数</th>
                        @if ($showBook)
                            <th class="px-4 py-3 text-right font-semibold">差</th>
                        @endif
                        <th class="px-4 py-3 font-semibold">入力した人</th>
                        <th class="px-4 py-3 font-semibold"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($stocktake->details as $detail)
                        @php
                            $difference = $showBook ? $detail->difference() : null;
                            $sign = $difference === null ? 0 : bccomp($difference, '0', 2);
                        @endphp
                        <tr class="border-b border-[#eef0f3] whitespace-nowrap last:border-0">
                            <td class="px-4 py-3">{{ $detail->line_no }}</td>
                            <td class="min-w-[160px] px-4 py-3 whitespace-normal">
                                <span class="font-mono text-[13px] text-[#8a90a0]">{{ $detail->product?->code }}</span>
                                {{ $detail->product?->name }}
                            </td>
                            <td class="px-4 py-3">
                                @if ($detail->lot)
                                    {{ $detail->lot->lot_no }}<span class="ml-1 text-xs text-[#8a90a0]">（期限 {{ $detail->lot->expiry_date?->format('Y-m-d') ?? 'なし' }}）</span>
                                @else
                                    <span class="text-[#8a90a0]">—</span>
                                @endif
                            </td>
                            @if ($showBook)
                                <td class="px-4 py-3 text-right">{{ \App\Support\Decimal::formatQuantity((string) $detail->book_quantity) }}</td>
                            @endif
                            <td class="px-4 py-3 text-right">
                                @if ($detail->counted_quantity === null)
                                    <span class="text-[#b91c1c]">未入力</span>
                                @else
                                    {{ \App\Support\Decimal::formatQuantity((string) $detail->counted_quantity) }} {{ $detail->product?->unit }}
                                @endif
                            </td>
                            @if ($showBook)
                                <td @class(['px-4 py-3 text-right', 'text-[#16a34a]' => $sign > 0, 'text-[#b91c1c]' => $sign < 0])>
                                    {{ $difference === null || $sign === 0 ? '—' : ($sign > 0 ? '+' : '').\App\Support\Decimal::formatQuantity($difference) }}
                                </td>
                            @endif
                            <td class="px-4 py-3">{{ $detail->countedBy?->name ?? '—' }}</td>
                            <td class="px-4 py-3">
                                @if ($detail->is_added)
                                    <x-badge tone="neutral">追加した行</x-badge>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-4 py-6 text-center text-sm text-[#8a90a0]">棚卸表の行がありません（実在庫のある在庫が無い倉庫です）。数えて見つかった物は「実数の入力」で行を足してください。</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="flex gap-2">
        @can(\App\Enums\PermissionCode::InventoryUpdate->value)
            @if ($stocktake->isInProgress())
                <a href="{{ route('stocktakes.count', $stocktake) }}" class="inline-flex h-9 items-center justify-center rounded-md bg-[#16a34a] px-4 text-sm font-semibold text-white">実数の入力</a>
                <a href="{{ route('stocktakes.review', $stocktake) }}" class="inline-flex h-9 items-center justify-center rounded-md bg-[#2563eb] px-4 text-sm font-semibold text-white">差の確認へ</a>
                <button type="button" onclick="document.getElementById('stocktake-cancel-form').requestSubmit()"
                    class="inline-flex h-9 items-center justify-center rounded-md bg-[#565d6b] px-4 text-sm font-semibold text-white">取りやめる</button>
            @endif
        @endcan
        <a href="{{ route('stocktakes.index') }}" class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">一覧へ戻る</a>
    </div>

    @can(\App\Enums\PermissionCode::InventoryUpdate->value)
        @if ($stocktake->isInProgress())
            <form id="stocktake-cancel-form" method="POST" action="{{ route('stocktakes.cancel', $stocktake) }}"
                onsubmit="return confirm('この棚卸を取りやめます。入力した数は在庫に反映しません。よろしいですか？');" class="hidden">
                @csrf
                @method('PATCH')
                <input type="hidden" name="version" value="{{ $stocktake->version }}">
            </form>
        @endif
    @endcan
</x-app-layout>
