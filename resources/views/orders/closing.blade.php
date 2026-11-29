@php
    use App\Services\Fulfillment\OrderCloser;
    use App\Support\Decimal;

    // 受注残のある区分1の行だけを出す（004b design_order.html「打ち切り」）。
    $lines = $order->productDetails()->filter(fn ($detail) => bccomp($detail->remainingQuantity(), '0', 2) > 0)->values();
@endphp

<x-app-layout title="打ち切り">

    <a href="{{ route('orders.show', $order) }}" class="mb-3 inline-block text-sm text-[#565d6b] hover:underline">&larr; 受注詳細に戻る</a>

    <div class="mb-4">
        <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">販売管理 ／ 受注</p>
        <h1 class="text-[22px] font-bold tracking-tight">打ち切り</h1>
    </div>

    @if (session('error'))
        <x-alert tone="error">{{ session('error') }}</x-alert>
    @endif

    @if ($errors->any())
        <x-alert tone="error">入力内容を確認してください。</x-alert>
    @endif

    <form method="POST" action="{{ route('orders.closing.store', $order) }}"
        onsubmit="return confirm('入れた数を打ち切ります。打ち切った数は出荷しません（取り消せません）。引当がある場合は外して在庫に戻します。よろしいですか？');">
        @csrf
        <input type="hidden" name="version" value="{{ old('version', $order->version) }}">

        <div class="mb-4 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
            <div class="mb-4 grid grid-cols-3 gap-4">
                <div>
                    <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">受注番号</p>
                    <p class="flex h-9 items-center font-mono text-sm">{{ $order->order_no }}</p>
                </div>
                <div>
                    <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">得意先</p>
                    <p class="flex h-9 items-center text-sm">{{ $order->customer?->name }}</p>
                </div>
                <div>
                    <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">納期</p>
                    <p class="flex h-9 items-center text-sm">{{ $order->delivery_date?->format('Y/m/d') }}</p>
                </div>
            </div>
            <div>
                <label for="reason" class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">理由 <span class="text-[#b91c1c]">*</span></label>
                <input type="text" id="reason" name="reason" value="{{ old('reason') }}" maxlength="200" placeholder="例：得意先の都合で残りは不要になった"
                    class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                @error('reason')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
            </div>
        </div>

        <div class="mb-4 overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
            <div class="border-b border-[#c0c4cc] px-[26px] py-4">
                <p class="text-[15px] font-bold">明細</p>
                <p class="mt-1 text-xs text-[#8a90a0]">もう出荷しない数を行ごとに入れます（空の行は打ち切りません）。打ち切れるのは、受注残から出荷指示中の数を引いた数までです。受注の金額は変わりません。</p>
            </div>
            @error('lines')<p class="px-[26px] pt-4 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-sm">
                    <thead>
                        <tr class="border-b border-[#c0c4cc] text-left whitespace-nowrap text-[#565d6b]">
                            <th class="px-3 py-3 font-semibold">行</th>
                            <th class="px-3 py-3 font-semibold">商品</th>
                            <th class="px-3 py-3 text-right font-semibold">受注数</th>
                            <th class="px-3 py-3 text-right font-semibold">出荷済数</th>
                            <th class="px-3 py-3 text-right font-semibold">打切数</th>
                            <th class="px-3 py-3 text-right font-semibold">指示中</th>
                            <th class="px-3 py-3 text-right font-semibold">引当数</th>
                            <th class="px-3 py-3 text-right font-semibold">打ち切れる数</th>
                            <th class="px-3 py-3 font-semibold">打ち切る数</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($lines as $detail)
                            @php $closable = OrderCloser::closableQuantity($detail); @endphp
                            <tr class="border-b border-[#eef0f3] align-top last:border-0" x-data="{ quantity: @js((string) old('lines.'.$detail->id.'.quantity', '')) }">
                                <td class="px-3 py-3"><div class="flex h-9 items-center">{{ $detail->line_no }}</div></td>
                                <td class="px-3 py-3"><div class="flex h-9 items-center">{{ $detail->product?->code }} {{ $detail->product_name }}</div></td>
                                <td class="px-3 py-3"><div class="flex h-9 items-center justify-end">{{ Decimal::formatQuantity((string) $detail->quantity) }}</div></td>
                                <td class="px-3 py-3"><div class="flex h-9 items-center justify-end">{{ Decimal::formatQuantity((string) $detail->shipped_quantity) }}</div></td>
                                <td class="px-3 py-3"><div class="flex h-9 items-center justify-end">{{ Decimal::formatQuantity((string) $detail->closed_quantity) }}</div></td>
                                <td class="px-3 py-3"><div class="flex h-9 items-center justify-end">{{ Decimal::formatQuantity($detail->instructedQuantity()) }}</div></td>
                                <td class="px-3 py-3"><div class="flex h-9 items-center justify-end">{{ Decimal::formatQuantity((string) $detail->allocated_quantity) }}</div></td>
                                <td class="px-3 py-3"><div class="flex h-9 items-center justify-end">{{ Decimal::formatQuantity($closable) }}</div></td>
                                <td class="px-3 py-3">
                                    <div class="flex items-center gap-2 whitespace-nowrap">
                                        {{-- ブラウザの吹き出しで止めないよう step="any" にし、min・max は付けない（範囲はサーバーが確かめる）。 --}}
                                        <input type="number" step="any" name="lines[{{ $detail->id }}][quantity]" x-model="quantity"
                                            class="h-9 w-[110px] rounded-md border border-[#c0c4cc] bg-white px-2 text-right text-sm">
                                        <span class="text-sm text-[#565d6b]">{{ $detail->unit }}</span>
                                        <button type="button" x-on:click="quantity = @js(Decimal::trimTrailingZeros($closable))"
                                            class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-3 text-[13px] font-semibold text-[#565d6b]">残りすべて</button>
                                    </div>
                                    @error('lines.'.$detail->id.'.quantity')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="flex gap-2">
            <button type="submit" class="inline-flex h-9 items-center justify-center rounded-md bg-[#b91c1c] px-4 text-sm font-semibold text-white">打ち切る</button>
            <a href="{{ route('orders.show', $order) }}" class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">戻る</a>
        </div>
    </form>
</x-app-layout>
