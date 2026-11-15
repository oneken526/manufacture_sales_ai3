{{-- ステータス表示等の小さなラベル。design-standards.mdのバッジ規約
     （高さ28px・文字12px/600・固定高さの中で垂直中央揃え）をこの1箇所で担保する。

     tone: teal   … 在籍などの肯定的な状態
           muted  … 退職などの非活性な状態
           accent … 全社共通・ロール名などの区分
           neutral… 自社などの既定の区分 --}}
@props(['tone' => 'neutral'])

@php
    $tones = [
        'teal' => 'bg-[#0d9488]/10 text-[#0d9488]',
        'muted' => 'bg-[#eef1f5] text-[#8a90a0]',
        'accent' => 'bg-[#2563eb]/10 text-[#2563eb]',
        'neutral' => 'bg-[#eef1f5] text-[#565d6b]',
    ];
    $toneClass = $tones[$tone] ?? $tones['neutral'];
@endphp

<span {{ $attributes->merge(['class' => "inline-flex h-7 items-center rounded-full px-2.5 text-xs font-semibold {$toneClass}"]) }}>{{ $slot }}</span>
