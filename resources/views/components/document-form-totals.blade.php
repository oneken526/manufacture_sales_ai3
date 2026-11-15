{{-- 入力フォーム（見積・受注）の明細の枠の右下に出す金額。

     得意先を選ぶと、入力中の明細をサーバーへ送り、保存と同じ計算で試算した金額欄（詳細画面と同じ
     x-document-totals 部品をサーバーで描画した HTML）を表示する（2026-10-15 ユーザー判断。design.html S3）。
     得意先が未選択・計算できる行が無い・通信に失敗したときは、画面で足した税抜の小計と案内を出す。

     親の <form> に置いた x-data="documentForm(...)" のスコープ内で使う（totalsHtml・totalsGuide()・
     subtotalText() は partials/document-form-script が持つ）。 --}}
<div x-show="totalsHtml" x-html="totalsHtml"></div>
<div x-show="! totalsHtml" class="flex items-center justify-end gap-6 border-t border-[#c0c4cc] px-[26px] py-4">
    <p class="text-xs text-[#8a90a0]" x-text="totalsGuide()"></p>
    <div class="flex items-center gap-3">
        <span class="text-[13px] font-semibold text-[#565d6b]">小計（税抜）</span>
        <span class="text-base font-bold" x-text="subtotalText()"></span>
    </div>
</div>
