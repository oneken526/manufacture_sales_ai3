{{-- 受注ステータスのバッジ。一覧・詳細・編集フォーム・履歴の4箇所で同じ色分けを使うため部品にする。
     色の割り当てをBladeへ散らさず1箇所に集約する（数値コードは直書きせずenumで分岐する）。
     完了は teal（004a の登録済と同じ「終わった」の色。004b design.html S2）。 --}}
@props(['status'])

@php
    $tone = match ($status) {
        \App\Enums\OrderStatus::Draft => 'neutral',
        \App\Enums\OrderStatus::Confirmed => 'accent',
        \App\Enums\OrderStatus::Completed => 'teal',
        \App\Enums\OrderStatus::Cancelled => 'muted',
        default => 'neutral',
    };
@endphp

<x-badge :tone="$tone">{{ $status?->label() ?? '—' }}</x-badge>
