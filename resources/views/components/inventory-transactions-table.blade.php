{{-- 入出庫履歴の表（004a design_inventory.html「入出庫履歴の列」）。在庫詳細とロット詳細で共用する。

     transactions:    InventoryTransaction のページ分割の結果（reversed_by_exists 付き。ロット詳細は inventory.warehouse も読む）
     referenceLinks:  App\Support\InventoryReferenceLinks::resolve() の結果
     showWarehouse:   倉庫の列を出すか（ロット詳細は、ロットのすべての在庫の行の履歴を1つの表で出すため）
     unit:            増減に付ける単位 --}}
@props([
    'transactions',
    'referenceLinks' => [],
    'showWarehouse' => false,
    'unit' => null,
])

<div class="overflow-x-auto">
    <table class="w-full border-collapse text-sm">
        <thead>
            <tr class="border-b border-[#c0c4cc] text-left text-[#565d6b]">
                <th class="whitespace-nowrap px-[26px] py-3 font-semibold">発生日時</th>
                @if ($showWarehouse)
                    <th class="whitespace-nowrap px-5 py-3 font-semibold">倉庫</th>
                @endif
                <th class="whitespace-nowrap px-5 py-3 font-semibold">区分</th>
                <th class="whitespace-nowrap px-5 py-3 text-right font-semibold">増減</th>
                <th class="whitespace-nowrap px-5 py-3 font-semibold">関連伝票</th>
                <th class="whitespace-nowrap px-5 py-3 font-semibold">取消</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($transactions as $transaction)
                @php
                    $sign = bccomp((string) $transaction->quantity, '0', 2);
                    $link = $referenceLinks[\App\Support\InventoryReferenceLinks::key($transaction)] ?? null;
                @endphp
                <tr class="border-b border-[#eef0f3] bg-white last:border-0">
                    <td class="whitespace-nowrap px-[26px] py-3">{{ $transaction->occurred_at?->format('Y/m/d H:i') }}</td>
                    @if ($showWarehouse)
                        <td class="px-5 py-3">{{ $transaction->inventory?->warehouse?->name }}</td>
                    @endif
                    {{-- 関連元が出荷の引当解除（区分4）は、出荷確定で引当を消し込んだ行（004b design.html S6。区分の値は4のまま、表示だけ変える）。 --}}
                    <td class="whitespace-nowrap px-5 py-3">
                        @if ($transaction->transaction_type === \App\Enums\InventoryTransactionType::Release && $transaction->reference_type === \App\Enums\InventoryReferenceType::Shipment)
                            出荷による引当の消し込み
                        @else
                            {{ $transaction->transaction_type?->label() }}
                        @endif
                    </td>
                    {{-- 符号付き（＋は緑、−は赤）。引当・引当解除は引当残数の増減のため「（引当）」と添える。 --}}
                    <td @class([
                        'whitespace-nowrap px-5 py-3 text-right',
                        'text-[#16a34a]' => $sign > 0,
                        'text-[#b91c1c]' => $sign < 0,
                    ])>
                        {{ $sign > 0 ? '+' : '' }}{{ \App\Support\Decimal::formatStock((string) $transaction->quantity) }}{{ $unit ? ' '.$unit : '' }}
                        @if ($transaction->transaction_type?->affectsAllocated())
                            <span class="text-xs text-[#8a90a0]">（引当）</span>
                        @endif
                    </td>
                    <td class="whitespace-nowrap px-5 py-3">
                        @if ($link)
                            <span class="text-[#565d6b]">{{ $transaction->reference_type->label() }}</span>
                            <a href="{{ $link['url'] }}" class="font-mono text-[13px] text-[#2563eb] hover:underline">{{ $link['number'] }}</a>
                        @elseif ($transaction->reference_type)
                            {{ $transaction->reference_type->label() }}（ID: {{ $transaction->reference_id }}）
                        @else
                            <span class="text-[#8a90a0]">—</span>
                        @endif
                    </td>
                    <td class="whitespace-nowrap px-5 py-3">
                        @if ($transaction->isReversal())
                            <x-badge tone="muted">取消</x-badge>
                        @elseif ($transaction->reversed_by_exists)
                            <x-badge tone="muted">取消済</x-badge>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="{{ $showWarehouse ? 6 : 5 }}" class="px-[26px] py-6 text-center text-sm text-[#8a90a0]">入出庫の記録はまだありません。</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
