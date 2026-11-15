{{-- 検索条件のテキスト入力（design.html S8）。<x-search-panel>の中に置く。

     検索条件は全て任意入力のため必須マークは付けない（.claude/design-standards.md）。
     入力値はクエリパラメータから直接読む（request()）。一覧の条件はミドルウェアがURLへ戻すため、
     ここではセッションを読まない（x-search-panel のコメント）。「クリア」では default の値に戻す（data-default）。

     name:        送信名。絞り込み条件のキーになる（例 quotation_no）
     label:       項目名
     placeholder: 入力例。前方一致検索の項目では何を打てば絞れるかを示す
     default:     未指定時に入れておく値（通常は不要）
     type:        入力の種類。単一の日付で絞る項目（価格の適用日など）は date を渡す。
                  開始・終了の範囲で絞る項目は x-search-date-range を使う
     hint:        入力欄の下に出す補足文 --}}
@props([
    'name',
    'label',
    'placeholder' => null,
    'default' => null,
    'type' => 'text',
    'hint' => null,
])

@php
    $inputId = 'search-'.str_replace(['[]', '[', ']', '.', '_'], ['', '-', '', '-', '-'], $name);
@endphp

<div {{ $attributes->only('class') }}>
    <label for="{{ $inputId }}" class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">{{ $label }}</label>
    <input type="{{ $type }}" id="{{ $inputId }}" name="{{ $name }}" value="{{ request($name, $default) }}" data-default="{{ $default }}"
        @if ($placeholder) placeholder="{{ $placeholder }}" @endif
        class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
    @if ($hint)
        <p class="mt-1.5 text-xs text-[#8a90a0]">{{ $hint }}</p>
    @endif
</div>
