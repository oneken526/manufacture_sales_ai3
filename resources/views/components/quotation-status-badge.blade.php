{{-- 見積ステータスのバッジ。一覧・詳細・編集フォームの3箇所で同じ色分けを使うため部品にする。
     色の割り当てをBladeへ散らさず1箇所に集約する（数値コードは直書きせずenumで分岐する）。 --}}
@props(['status'])

@php
    $tone = match ($status) {
        \App\Enums\QuotationStatus::Draft => 'neutral',
        \App\Enums\QuotationStatus::Presented => 'accent',
        \App\Enums\QuotationStatus::Ordered => 'teal',
        \App\Enums\QuotationStatus::Lost => 'muted',
        default => 'neutral',
    };
@endphp

<x-badge :tone="$tone">{{ $status?->label() ?? '—' }}</x-badge>
