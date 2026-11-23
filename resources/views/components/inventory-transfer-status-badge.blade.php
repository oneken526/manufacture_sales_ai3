{{-- 倉庫間移動の状態のバッジ（移動中＝accent、着荷済＝teal、取消済＝muted。004a design_transfer.html「移動一覧」）。

     status:      App\Enums\InventoryTransferStatus
     hasShortage: 着いた数が少なかった明細があるとき「差異あり」を添える --}}
@props(['status', 'hasShortage' => false])

<span class="inline-flex flex-wrap items-center gap-1.5">
    @if ($status === \App\Enums\InventoryTransferStatus::InTransit)
        <x-badge tone="accent">{{ $status->label() }}</x-badge>
    @elseif ($status === \App\Enums\InventoryTransferStatus::Arrived)
        <x-badge tone="teal">{{ $status->label() }}</x-badge>
    @elseif ($status === \App\Enums\InventoryTransferStatus::Cancelled)
        <x-badge tone="muted">{{ $status->label() }}</x-badge>
    @endif
    @if ($hasShortage)
        <x-badge tone="warning">差異あり</x-badge>
    @endif
</span>
