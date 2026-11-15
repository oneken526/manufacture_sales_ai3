{{-- 画面上部の通知表示。保存完了などの成功系（status）、操作を拒否したときのエラー系（error）、
     処理は成功したが確認を促したいときの警告系（warning）を扱う。

     使い方:
       <x-alert>{{ session('status') }}</x-alert>
       <x-alert tone="error">{{ session('error') }}</x-alert>
       <x-alert tone="warning">{{ session('warning') }}</x-alert> --}}
@props(['tone' => 'status'])

@php
    $tones = [
        'status' => 'border-[#0d9488]/30 bg-[#0d9488]/10 text-[#0d9488]',
        'error' => 'border-[#b91c1c]/30 bg-[#b91c1c]/10 text-[#b91c1c]',
        'warning' => 'border-[#b45309]/30 bg-[#b45309]/10 text-[#b45309]',
    ];
    $toneClass = $tones[$tone] ?? $tones['status'];
@endphp

<div {{ $attributes->merge(['class' => "mb-4 rounded-md border px-4 py-2 text-sm {$toneClass}"]) }}>{{ $slot }}</div>
