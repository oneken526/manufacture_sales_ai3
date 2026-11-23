{{-- 倉庫の区分のバッジ（004a design.html S6）。不良品の倉庫に灰色のバッジ「不良品」を付ける。

     warehouse:   倉庫（null なら何も出さない）
     show-normal: 通常の倉庫にも「通常」の文字を出すか（倉庫一覧の区分の列で使う。在庫一覧などでは出さない） --}}
@props([
    'warehouse' => null,
    'showNormal' => false,
])

@if ($warehouse?->isDefective())
    <x-badge tone="neutral">不良品</x-badge>
@elseif ($warehouse !== null && $showNormal)
    <span class="text-sm">{{ $warehouse->warehouse_type?->label() }}</span>
@endif
