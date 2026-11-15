{{-- 検索条件の日付範囲（design.html S8）。<x-search-panel>の中に置く。

     開始・終了はそれぞれ独立した条件として送る。片側だけの入力でも成立させるため、
     コントローラー側もBETWEENを1つの条件として扱わず、入力された側だけを条件に積む。

     送信名は {name}_from / {name}_to になる（例 quotation_date → quotation_date_from / _to）。
     1つのグリッドセルに2つの入力が並ぶため、幅が足りない画面では呼び出し側で
     class="col-span-2" を付ける。

     name:  送信名の接頭辞（対象カラム名をそのまま使う）
     label: 項目名（「（開始）」「（終了）」は付けない。1項目として見せる）
     「クリア」ではどちらも空に戻す（data-default）。 --}}
@props([
    'name',
    'label',
])

@php
    $fromName = $name.'_from';
    $toName = $name.'_to';
    $fromId = 'search-'.str_replace('_', '-', $fromName);
    $toId = 'search-'.str_replace('_', '-', $toName);
@endphp

<div {{ $attributes->only('class') }}>
    <label for="{{ $fromId }}" class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">{{ $label }}</label>
    <div class="flex items-center gap-2">
        <input type="date" id="{{ $fromId }}" name="{{ $fromName }}" value="{{ request($fromName) }}" data-default=""
            class="h-9 w-full min-w-0 rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
        <span class="shrink-0 text-sm text-[#8a90a0]">〜</span>
        <input type="date" id="{{ $toId }}" name="{{ $toName }}" value="{{ request($toName) }}" data-default=""
            aria-label="{{ $label }}（終了）"
            class="h-9 w-full min-w-0 rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
    </div>
</div>
