{{-- 検索条件のコンボボックス（design.html S8）。<x-search-panel>の中に、x-search-select と同じ並びで置く。

     得意先・商品のように件数の多い条件を、コードや名称の一部で絞り込んで選ぶ。入力フォームと同じ
     x-combobox を使い、候補の表示も同じ「コード 名称」にそろえる（OptionLabel。無効・削除済みには印を付ける）。

     候補の範囲（無効化・削除済みを含めるか）はコントローラーが決める。ここでは並べ替えも絞り込みもしない。
     空欄は「指定なし（絞り込まない）」で、空の値が送られる（セレクトの「すべて」と同じ）。
     初期値はクエリパラメータから入れるため、詳細画面から戻っても選んだ候補が表示される。
     候補リストが閉じているときの Enter で検索する（他の文字入力欄と同じ）。
     「クリア」では空欄（指定なし）に戻す（search-reset を受けて部品の reset() を呼ぶ）。

     name:        送信名（クエリパラメータ名）
     label:       項目名
     items:       code・name を持つモデルの集まり
     prepend:     items より前に置く特別な候補（値 => 表示名。価格マスタの「全得意先共通のみ」など）
     placeholder: 未入力のときの表示 --}}
@props([
    'name',
    'label',
    'items' => [],
    'prepend' => [],
    'placeholder' => 'すべて',
])

@php
    $inputId = 'search-'.str_replace(['[]', '[', ']', '.', '_'], ['', '-', '', '-', '-'], $name);
    $current = request($name);

    $options = [];

    foreach ($prepend as $value => $text) {
        $options[] = ['value' => (string) $value, 'label' => $text];
    }

    foreach ($items as $item) {
        $options[] = ['value' => (string) $item->getKey(), 'label' => \App\Support\OptionLabel::of($item)];
    }
@endphp

<div {{ $attributes->only('class') }}>
    <label for="{{ $inputId }}" class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">{{ $label }}</label>
    <x-combobox :input-id="$inputId" :placeholder="$placeholder"
        :options="\Illuminate\Support\Js::from($options)" :name="\Illuminate\Support\Js::from($name)"
        :value="is_string($current) ? $current : ''" :submit-on-enter="true"
        data-search-reset x-on:search-reset="reset('')" />
</div>
