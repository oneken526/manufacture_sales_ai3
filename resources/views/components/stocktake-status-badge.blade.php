{{-- 実地棚卸の状態のバッジ（実施中＝accent、確定済＝teal、取りやめ＝muted。004a design_stocktake.html「棚卸一覧」）。

     status: App\Enums\StocktakeStatus --}}
@props(['status'])

@if ($status === \App\Enums\StocktakeStatus::InProgress)
    <x-badge tone="accent">{{ $status->label() }}</x-badge>
@elseif ($status === \App\Enums\StocktakeStatus::Confirmed)
    <x-badge tone="teal">{{ $status->label() }}</x-badge>
@elseif ($status === \App\Enums\StocktakeStatus::Cancelled)
    <x-badge tone="muted">{{ $status->label() }}</x-badge>
@endif
