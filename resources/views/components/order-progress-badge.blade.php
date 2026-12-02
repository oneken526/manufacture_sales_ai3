{{-- 受注の引当状況・出荷状況のバッジ（004b design_order.html「受注一覧」の表示列）。受注一覧・受注詳細で共用する。

     出すのは状況に意味があるステータスのときだけで、それ以外は「—」：
       引当状況 … 受注確定のときだけ（未引当＝muted・一部引当＝amber・引当済＝blue）
       出荷状況 … 受注確定・完了のとき（未出荷＝muted・一部出荷＝amber・出荷済＝teal）
     kind: allocation（引当状況）／shipment（出荷状況）。数値コードは直書きせず enum で分岐する。
     出すステータスは enum の meaningfulFor() に置き、受注一覧の絞り込み（OrderController）と共用する。 --}}
@props(['order', 'kind'])

@php
    use App\Enums\OrderAllocationStatus;
    use App\Enums\OrderShipmentStatus;

    if ($kind === 'allocation') {
        $value = in_array($order->status, OrderAllocationStatus::meaningfulFor(), true) ? $order->allocation_status : null;
        $tone = match ($value) {
            OrderAllocationStatus::Unallocated => 'muted',
            OrderAllocationStatus::PartiallyAllocated => 'warning',
            OrderAllocationStatus::Allocated => 'accent',
            default => null,
        };
    } else {
        $value = in_array($order->status, OrderShipmentStatus::meaningfulFor(), true) ? $order->shipment_status : null;
        $tone = match ($value) {
            OrderShipmentStatus::Unshipped => 'muted',
            OrderShipmentStatus::PartiallyShipped => 'warning',
            OrderShipmentStatus::Shipped => 'teal',
            default => null,
        };
    }
@endphp

@if ($value === null)
    <span class="text-[#8a90a0]">—</span>
@else
    <x-badge :tone="$tone">{{ $value->label() }}</x-badge>
@endif
