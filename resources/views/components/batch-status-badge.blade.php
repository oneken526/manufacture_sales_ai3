{{-- バッチの実行の状態のバッジ（004b design_allocation_batch.html「実行履歴」）。実行中＝blue・正常終了＝teal・異常終了＝red。 --}}
@props(['status'])

@php
    $tone = match ($status) {
        \App\Enums\BatchExecutionStatus::Running => 'accent',
        \App\Enums\BatchExecutionStatus::Succeeded => 'teal',
        \App\Enums\BatchExecutionStatus::Failed => 'danger',
        default => 'neutral',
    };
@endphp

<x-badge :tone="$tone">{{ $status?->label() ?? '—' }}</x-badge>
