{{-- 受注ステータスのバッジ。一覧・詳細・編集フォーム・履歴の4箇所で同じ色分けを使うため部品にする。
     色の割り当てをBladeへ散らさず1箇所に集約する（数値コードは直書きせずenumで分岐する）。 --}}
@props(['status'])

@php
    $tone = match ($status) {
        \App\Enums\OrderStatus::Draft => 'neutral',
        \App\Enums\OrderStatus::Confirmed => 'accent',
        \App\Enums\OrderStatus::Allocated => 'accent',
        \App\Enums\OrderStatus::PartiallyShipped => 'accent',
        \App\Enums\OrderStatus::Shipped => 'teal',
        \App\Enums\OrderStatus::Cancelled => 'muted',
        default => 'neutral',
    };
@endphp

<x-badge :tone="$tone">{{ $status?->label() ?? '—' }}</x-badge>
