{{-- 一覧画面の検索パネル（design.html S8 / D11）。
     カード枠・入力部品を並べるグリッド・検索/クリアボタンをこの1箇所で担保し、
     呼び出し側は検索条件の入力部品だけを並べる。

     002までは9つの一覧画面が同じ検索フォームのマークアップをコピーして持っていた。
     003で2画面増えて11画面になるため共通部品化する。ただし既存9画面の置き換えは
     見積・受注の2画面で実際に使って形を固めてから行う（フェーズ5）。

     検索条件はGETでURLに載せ、一覧ごと（ルート名ごと）にセッションへ覚える（RememberListQuery）。
     詳細の「一覧に戻る」や保存・削除のあとに一覧へ戻ったときは、覚えた条件（ページ位置を含む）で開く。
     覚えた条件を初期化するのは、サイドメニューから一覧を開いたとき（?reset=1）だけ（2026-11-03 ユーザー判断。design.html S8）。

     「クリア」は画面の入力だけを各部品の初期の値に戻す（送信しない）。一覧の結果と覚えた条件は「検索」を押すまで
     変わらない（2026-11-03 ユーザー判断）。初期の値は各入力部品が data 属性で持つ（resources/js/search-panel.js）。

     action: 検索結果を表示するURL（一覧画面のURL）。
     cols:   入力部品を並べる列数。段ごとに列数が違う画面（1段目2列・2段目3列など）は 6 を指定し、
             各部品に col-span-3（＝2列の1つ分）・col-span-2（＝3列の1つ分）を付ける。
             6列グリッドの span-3 / span-2 は、2列・3列のグリッドと幅・間隔が一致する。 --}}
@props([
    'action',
    'cols' => 3,
])

@php
    // Tailwindはソースに現れたクラス名の文字列を収集するため、"grid-cols-".$cols のように
    // 組み立てた名前ではCSSが出力されない。使う値をすべて書き並べておく。
    $gridClasses = [
        1 => 'grid-cols-1',
        2 => 'grid-cols-2',
        3 => 'grid-cols-3',
        4 => 'grid-cols-4',
        6 => 'grid-cols-6',
    ];
    $gridClass = $gridClasses[$cols] ?? $gridClasses[3];
@endphp

<div {{ $attributes->merge(['class' => 'mb-5 rounded-[10px] border border-[#c0c4cc] bg-white px-[22px] py-5']) }}>
    <form method="GET" action="{{ $action }}" x-data="searchPanel">
        <div class="mb-4 grid {{ $gridClass }} gap-4">
            {{ $slot }}
        </div>
        <div class="flex gap-2">
            <button type="submit" class="inline-flex h-9 items-center justify-center rounded-md bg-[#565d6b] px-4 text-sm font-semibold text-white">検索</button>
            <button type="button" x-on:click="clear()" class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">クリア</button>
        </div>
    </form>
</div>
