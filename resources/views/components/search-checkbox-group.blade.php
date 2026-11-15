{{-- 検索条件のチェックボックス群（design.html S8）。<x-search-panel>の中に置く。

     ステータスのように複数選択（IN）で絞る条件に使う。未選択時は絞り込まない。
     既定では終了状態（キャンセル・失注）を除外し、チェックで含められるようにする（S8）。

     ■ 「初回表示」と「全部外して検索した」の区別
     チェックが外れたチェックボックスは送信されないため、送信名が1つも来ないという状態は
     「初回表示」と「利用者が全部外して検索した」の両方で起きる。前者は既定値（$default）を
     チェックしたいが、後者で既定値へ戻すと外したチェックが勝手に復活する。
     そこで同じ送信名の空の値をhiddenで必ず送り、送信名が来ているかどうかで両者を区別する。
     （フォーム画面のx-checkbox-fieldはold()とsession()->hasOldInput()で同じ問題を解いているが、
      検索条件はPOSTのold()ではなくクエリパラメータを読むため、同じ仕組みは使えない。）

     ■ コントローラー側の受け取り
     hiddenの空文字が必ず1件含まれるため、絞り込みに使う前に空の値を除くこと。

         $statuses = array_filter((array) $request->query('status', []), fn ($v) => $v !== '');

         if ($statuses !== []) {
             $query->whereIn('status', $statuses);
         }

     name:    送信名。複数選択は "status[]"、単一のON/OFFは "expired" のように書く
     label:   項目名。単一のON/OFFで選択肢側に文言を持たせる場合はnullにできる
     options: 値 => 表示名 の配列（enumのoptions()をそのまま渡せる）
     default: 初回表示でチェックしておく値の配列。「クリア」でもこの状態に戻す（data-default-checked） --}}
@props([
    'name',
    'label' => null,
    'options' => [],
    'default' => [],
])

@php
    // "status[]" のような配列形式の送信名からクエリパラメータのキーを取り出す。
    $queryKey = str_replace('[]', '', $name);

    // hiddenを必ず送っているため、キーが来ていれば検索が実行されたことになる。
    $selected = request()->has($queryKey)
        ? (array) request($queryKey)
        : (array) $default;

    $selected = array_map('strval', $selected);
    $defaults = array_map('strval', (array) $default);
@endphp

<div {{ $attributes->only('class') }}>
    @if ($label !== null)
        <span class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">{{ $label }}</span>
    @endif

    {{-- 全てのチェックを外して検索した場合でも送信名が届くようにする（上記の区別のため）。 --}}
    <input type="hidden" name="{{ $name }}" value="">

    <div class="flex flex-wrap gap-4">
        @foreach ($options as $value => $optionLabel)
            <label class="flex h-9 items-center gap-2 text-sm">
                <input type="checkbox" name="{{ $name }}" value="{{ $value }}"
                    data-default-checked="{{ in_array((string) $value, $defaults, true) ? '1' : '0' }}"
                    @checked(in_array((string) $value, $selected, true))>
                {{ $optionLabel }}
            </label>
        @endforeach
    </div>
</div>
