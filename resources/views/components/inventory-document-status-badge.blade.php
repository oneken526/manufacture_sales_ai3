{{-- 入庫・在庫調整の状態のバッジ（登録済＝teal、取消済＝muted。004a design_receipt.html）。

     status: App\Enums\InventoryDocumentStatus --}}
@props(['status'])

@if ($status === \App\Enums\InventoryDocumentStatus::Registered)
    <x-badge tone="teal">{{ $status->label() }}</x-badge>
@elseif ($status === \App\Enums\InventoryDocumentStatus::Cancelled)
    <x-badge tone="muted">{{ $status->label() }}</x-badge>
@endif
