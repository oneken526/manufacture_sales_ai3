@php
    use App\Support\Decimal;

    $editing = $shipment->exists;
    $title = $editing ? '出荷指示の修正' : '出荷指示の登録';
    $backUrl = $editing ? route('shipments.show', $shipment) : route('orders.show', $order);
@endphp

<x-app-layout :title="$title">

    <a href="{{ $backUrl }}" class="mb-3 inline-block text-sm text-[#565d6b] hover:underline">&larr; {{ $editing ? '出荷詳細に戻る' : '受注詳細に戻る' }}</a>

    <div class="mb-4">
        <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">出荷 ／ 出荷指示</p>
        <h1 class="text-[22px] font-bold tracking-tight">{{ $title }}</h1>
    </div>

    @if (session('error'))
        <x-alert tone="error">{{ session('error') }}</x-alert>
    @endif

    @if ($errors->any())
        <x-alert tone="error">入力内容を確認してください。</x-alert>
    @endif

    <form method="POST" action="{{ $editing ? route('shipments.update', $shipment) : route('orders.shipments.store', $order) }}">
        @csrf
        @if ($editing)
            @method('PUT')
        @else
            <input type="hidden" name="warehouse_id" value="{{ $warehouse->id }}">
        @endif
        {{-- 画面を開いた時点のバージョン（登録は受注の、修正は出荷の）。一致しなければ競合として扱う（004b design.html S11）。 --}}
        <input type="hidden" name="version" value="{{ old('version', $editing ? $shipment->version : $order->version) }}">

        <div class="mb-4 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
            <div class="mb-4 grid grid-cols-4 gap-4">
                <div>
                    <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">受注番号</p>
                    <p class="flex h-9 items-center font-mono text-sm">{{ $order->order_no }}</p>
                </div>
                <div>
                    <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">得意先</p>
                    <p class="flex h-9 items-center text-sm">{{ $order->customer?->name }}</p>
                </div>
                <div>
                    <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">受注の納期（目安）</p>
                    <p class="flex h-9 items-center text-sm">{{ $order->delivery_date?->format('Y/m/d') ?? '—' }}</p>
                </div>
                <div>
                    <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">倉庫</p>
                    <p class="flex h-9 items-center text-sm">{{ $warehouse->code }}：{{ $warehouse->name }}</p>
                </div>
            </div>

            <div class="grid grid-cols-4 gap-4">
                <div>
                    <label for="planned-shipment-date" class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">出荷予定日 <span class="text-[#b91c1c]">*</span></label>
                    <input type="date" id="planned-shipment-date" name="planned_shipment_date"
                        value="{{ old('planned_shipment_date', $shipment->planned_shipment_date?->format('Y-m-d')) }}"
                        class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                    @error('planned_shipment_date')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="delivery-address-id" class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">届け先</label>
                    {{-- その得意先の納品先から選ぶ。空＝得意先の住所（003 申し送り S1）。 --}}
                    <select id="delivery-address-id" name="delivery_address_id" class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                        <option value="">（得意先の住所）</option>
                        @foreach ($order->customer?->deliveryAddresses ?? [] as $address)
                            <option value="{{ $address->id }}" @selected((string) old('delivery_address_id', $shipment->delivery_address_id) === (string) $address->id)>
                                {{ $address->name }}@if ($address->is_default)（既定）@endif
                            </option>
                        @endforeach
                    </select>
                    @error('delivery_address_id')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
                <div class="col-span-2">
                    <label for="note" class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">備考</label>
                    <input type="text" id="note" name="note" value="{{ old('note', $shipment->note) }}" maxlength="500"
                        class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                    @error('note')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
            </div>
        </div>

        <div class="mb-4 overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
            <div class="border-b border-[#c0c4cc] px-[26px] py-4">
                <p class="text-[15px] font-bold">明細</p>
                <p class="mt-1 text-xs text-[#8a90a0]">引当のロットごとに指示数を入れます。0または空の行はこの出荷に入れません。期限切れのロットは出荷できません（出荷指示を取り消し、引当を解除して引き当て直します）。</p>
            </div>
            @error('lines')<p class="px-[26px] pt-4 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-sm">
                    <thead>
                        <tr class="border-b border-[#c0c4cc] text-left whitespace-nowrap text-[#565d6b]">
                            <th class="px-3 py-3 font-semibold">受注の行</th>
                            <th class="px-3 py-3 font-semibold">商品</th>
                            <th class="px-3 py-3 font-semibold">ロット</th>
                            <th class="px-3 py-3 font-semibold">賞味期限</th>
                            <th class="px-3 py-3 text-right font-semibold">引当数</th>
                            <th class="px-3 py-3 text-right font-semibold">指示できる数</th>
                            <th class="px-3 py-3 font-semibold">指示数</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($lines as $line)
                            @php
                                $allocation = $line['allocation'];
                                $lot = $allocation->inventory?->lot;
                                $initial = $editing ? $line['current'] : $line['instructable'];
                            @endphp
                            {{-- 各セルの1行目をそろえる（入力欄と同じ高さの枠の中で上下の真ん中に置く。design-standards.md）。 --}}
                            <tr class="border-b border-[#eef0f3] align-top last:border-0">
                                <td class="px-3 py-3"><div class="flex h-9 items-center">{{ $allocation->orderDetail->line_no }}</div></td>
                                <td class="px-3 py-3"><div class="flex h-9 items-center">{{ $allocation->orderDetail->product?->code }} {{ $allocation->orderDetail->product_name }}</div></td>
                                <td class="px-3 py-3"><div class="flex h-9 items-center font-mono">{{ $lot?->lot_no ?? '—' }}</div></td>
                                <td class="px-3 py-3">
                                    <div class="flex h-9 items-center gap-2 whitespace-nowrap">
                                        <span>{{ $lot?->expiry_date?->format('Y/m/d') ?? '—' }}</span>
                                        <x-lot-expiry-badge :lot="$lot" />
                                    </div>
                                </td>
                                <td class="px-3 py-3"><div class="flex h-9 items-center justify-end">{{ Decimal::formatQuantity((string) $allocation->quantity) }}</div></td>
                                <td class="px-3 py-3"><div class="flex h-9 items-center justify-end">{{ Decimal::formatQuantity($line['instructable']) }}</div></td>
                                <td class="px-3 py-3">
                                    <div class="flex items-center gap-2 whitespace-nowrap">
                                        {{-- ブラウザの吹き出しで止めないよう step="any" にし、min・max は付けない（範囲はサーバーが確かめる）。 --}}
                                        <input type="number" step="any" name="lines[{{ $allocation->id }}][quantity]"
                                            value="{{ old('lines.'.$allocation->id.'.quantity', Decimal::trimTrailingZeros($initial)) }}"
                                            class="h-9 w-[110px] rounded-md border border-[#c0c4cc] bg-white px-2 text-right text-sm">
                                        <span class="text-sm text-[#565d6b]">{{ $allocation->orderDetail->unit }}</span>
                                    </div>
                                    @error('lines.'.$allocation->id.'.quantity')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-3 py-6 text-center text-sm text-[#8a90a0]">指示できる引当がありません。</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="flex gap-2">
            <button type="submit" class="inline-flex h-9 items-center justify-center rounded-md bg-[#b91c1c] px-4 text-sm font-semibold text-white">{{ $editing ? '保存する' : '登録する' }}</button>
            <a href="{{ $backUrl }}" class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">戻る</a>
        </div>
    </form>
</x-app-layout>
