{{-- コンボボックス（文字を入力して候補を絞り込み、1つを選ぶ入力欄。動作は resources/js/combobox.js）。

     得意先・商品のように件数の多い選択肢を、コードや名称の一部で探して選ぶために使う。
     呼び出し側は x-model で値を結び、選び直したときの処理は x-on:combobox-change で受ける。

     options:  選択肢の配列を返すAlpineの式（各要素は { value, label }）
     name:     送信名を返すAlpineの式（明細行のように行ごとに変わる名前を組み立てられるようにするため）
     disabled: 送信しない条件のAlpineの式。区分によって隠す欄が値を送らないようにする
               （x-show は表示を切るだけで送信は止まらないため。document-detail-rows と同じ考え方）
     inputId:  入力欄のid（label の for と結ぶ）
     value:    初期値。x-model で結ばない使い方（一覧の検索条件）で、クエリパラメータの値を渡す
     submitOnEnter: 候補リストが閉じているときの Enter でフォームを送信するか（一覧の検索条件で使う） --}}
@props(['options', 'name', 'disabled' => 'false', 'inputId' => null, 'placeholder' => '選択してください', 'value' => null, 'submitOnEnter' => false])

<div {{ $attributes->merge(['class' => 'relative']) }}
    x-data="combobox({ options: {{ $options }}, value: {{ \Illuminate\Support\Js::from($value) }}, submitOnEnter: {{ $submitOnEnter ? 'true' : 'false' }} })" x-modelable="value"
    x-on:click.outside="open && cancel()"
    x-on:focusout="if (open && ! $el.contains($event.relatedTarget)) cancel()">
    <input type="hidden" x-bind:name="{{ $name }}" x-bind:value="value" x-bind:disabled="{{ $disabled }}">
    <input type="text" x-ref="input" @if ($inputId) id="{{ $inputId }}" @endif
        x-model="query" placeholder="{{ $placeholder }}" autocomplete="off"
        role="combobox" aria-autocomplete="list" x-bind:aria-expanded="open"
        x-on:focus="$el.select()"
        x-on:click="open || show()"
        x-on:input="onInput()"
        x-on:keydown.arrow-down.prevent="move(1)"
        x-on:keydown.arrow-up.prevent="move(-1)"
        x-on:keydown.enter.prevent="confirm()"
        x-on:keydown.escape.prevent="cancel()"
        class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
    <ul x-ref="panel" x-show="open" x-cloak role="listbox" x-bind:style="panelStyle"
        class="fixed z-50 max-w-[480px] overflow-y-auto rounded-md border border-[#c0c4cc] bg-white py-1 text-sm shadow-lg">
        <template x-for="(option, index) in filtered()" x-bind:key="option.value">
            {{-- mousedown で入力欄のフォーカスを外さない（外れると確定前に閉じてしまうため）。 --}}
            <li role="option" x-bind:data-index="index" x-bind:aria-selected="String(option.value) === String(value)"
                x-on:mousedown.prevent x-on:click="select(option)" x-on:mouseenter="activeIndex = index"
                x-bind:class="index === activeIndex ? 'bg-[#2563eb] text-white' : (String(option.value) === String(value) ? 'bg-[#eef0f3]' : '')"
                class="cursor-pointer whitespace-nowrap px-3 py-1.5" x-text="option.label"></li>
        </template>
        <li x-show="filtered().length === 0" class="px-3 py-1.5 text-[#8a90a0]">該当する候補がありません</li>
    </ul>
</div>
