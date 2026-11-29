{{-- 出荷の状態のバッジ（004b design_shipment.html「出荷一覧」の表示列）。出荷指示済＝blue・出荷済＝teal。
     一覧・詳細・受注詳細の出荷のカードで同じ色分けを使う（数値コードは直書きせず enum で分岐する）。 --}}
@props(['status'])

@php
    $tone = match ($status) {
        \App\Enums\ShipmentStatus::Instructed => 'accent',
        \App\Enums\ShipmentStatus::Shipped => 'teal',
        default => 'neutral',
    };
@endphp

<x-badge :tone="$tone">{{ $status?->label() ?? '—' }}</x-badge>
