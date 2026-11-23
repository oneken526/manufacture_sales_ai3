{{-- ロットの期限の状態のバッジ（004a design.html S5「期限の状態」）。
     期限切れは赤いバッジ、期限間近は橙のバッジ。期限内・期限なしは何も出さない。
     判定は Lot::expiryStatus() の1か所（表示のたびに今日で判定する）。商品の関連を先に読み込んでおくこと。

     lot: ロット（null なら何も出さない） --}}
@props(['lot' => null])

@php
    $status = $lot?->expiryStatus();
@endphp

@if ($status === \App\Enums\LotExpiryStatus::Expired)
    <x-badge tone="danger">{{ $status->label() }}</x-badge>
@elseif ($status === \App\Enums\LotExpiryStatus::NearExpiry)
    <x-badge tone="warning">{{ $status->label() }}</x-badge>
@endif
