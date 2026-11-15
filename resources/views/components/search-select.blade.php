{{-- 検索条件のセレクトボックス（design.html S8）。<x-search-panel>の中に置く。

     検索条件の選択肢は、入力フォームと違い無効化されたものも含める。過去の伝票を探すには
     無効化済みの得意先・担当者も条件に選べる必要があるため（design_quotation.html「選択肢」）。
     選択肢の取得はコントローラーの責務で、ここには絞り込み条件を書かない。

     name:        送信名
     label:       項目名
     options:     値 => 表示名 の配列（enumのoptions()をそのまま渡せる）
     placeholder: 未選択を表す空の選択肢の表示名
     blank:       空の選択肢を出すか。既定値を持ち「未選択」が無い項目（状態の 有効のみ／無効のみ／すべて
                  など）は :blank="false" を渡す。
                  ※ placeholder に null を渡しても空の選択肢は消えない。@props の既定値は「null なら
                    既定値を使う」で解決されるため、null では上書きできない。真偽値の blank で切り替える。
     default:     未指定時に選択しておく値。「クリア」でもこの値に戻す（data-default。未指定で空の選択肢が無い項目は先頭） --}}
@props([
    'name',
    'label',
    'options' => [],
    'placeholder' => 'すべて',
    'blank' => true,
    'default' => null,
])

@php
    $inputId = 'search-'.str_replace(['[]', '[', ']', '.', '_'], ['', '-', '', '-', '-'], $name);
    $current = request($name, $default);
@endphp

<div {{ $attributes->only('class') }}>
    <label for="{{ $inputId }}" class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">{{ $label }}</label>
    <select id="{{ $inputId }}" name="{{ $name }}" data-default="{{ $default }}" class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
        @if ($blank)
            <option value="">{{ $placeholder }}</option>
        @endif
        @foreach ($options as $value => $optionLabel)
            <option value="{{ $value }}" @selected((string) $current === (string) $value)>{{ $optionLabel }}</option>
        @endforeach
    </select>
</div>
