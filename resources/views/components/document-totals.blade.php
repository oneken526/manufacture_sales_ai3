{{-- 伝票の金額のまとめ（税抜合計・税率ごとの内訳・消費税額・税込合計）。

     明細の枠の中、表のすぐ下に置き、区切り線を引いて右寄せで表示する（入力フォームの小計の行と同じ位置）。
     見積詳細・受注詳細・変換画面で共通。値は保存済みの金額をそのまま表示し、ここでは計算しない。
     金額は明細の金額の列と同じ整形（3桁区切り。.00 は省き、円未満があれば小数2桁まで出す）で、float を通さない
     （保存値と表示を一致させるため。2026-11-01 ユーザー判断）。
     税率ごとの内訳は、006の適格請求書で必要になる形をここで確立する（共通ルール S3）。

     subtotal / tax / total: 税抜合計・消費税額・税込合計（保存済みの値）
     breakdown:              税率ごとの内訳（tax_category・subtotal・discount・tax を持つ配列。DocumentDetailBuilder の集計結果）。
                             subtotal は按分した値引きを引いたあとの額。値引きを按分した税率には、その額を添えて
                             按分の結果が分かるようにする（2026-11-01 ユーザー判断。design.html S3）。
                             入力中の試算もこの部品をサーバーで描画して出すため、同じ表示になる
     note:                   金額の下に添える注記（無ければ出さない） --}}
@props(['subtotal', 'tax', 'total', 'breakdown', 'note' => null])

<div class="border-t border-[#c0c4cc] px-[26px] py-4">
    <div class="ml-auto max-w-[420px]">
        <div class="flex items-center justify-between border-b border-[#eef0f3] py-2">
            <span class="text-[13px] font-semibold text-[#565d6b]">税抜合計</span>
            <span class="text-sm">{{ \App\Support\Decimal::formatAmount((string) $subtotal) }} 円</span>
        </div>
        @foreach ($breakdown as $group)
            <div class="flex items-center justify-between gap-4 border-b border-[#eef0f3] py-2 pl-4">
                {{-- 値引きの注記は税区分名の下の2行目に出す（同じ行に並べると金額欄の幅に収まらず、右の金額まで折り返すため）。 --}}
                <span class="text-xs text-[#8a90a0]">
                    {{ $group['tax_category']->label() }} 対象
                    @if (bccomp($group['discount'] ?? '0', '0', 2) !== 0)
                        <span class="block">（値引き −{{ \App\Support\Decimal::formatAmount(ltrim($group['discount'], '-')) }} 円を含む）</span>
                    @endif
                </span>
                <span class="whitespace-nowrap text-xs text-[#8a90a0]">{{ \App\Support\Decimal::formatAmount((string) $group['subtotal']) }} 円 ／ 消費税 {{ \App\Support\Decimal::formatAmount((string) $group['tax']) }} 円</span>
            </div>
        @endforeach
        <div class="flex items-center justify-between border-b border-[#eef0f3] py-2">
            <span class="text-[13px] font-semibold text-[#565d6b]">消費税額</span>
            <span class="text-sm">{{ \App\Support\Decimal::formatAmount((string) $tax) }} 円</span>
        </div>
        <div class="flex items-center justify-between py-2">
            <span class="text-[13px] font-semibold text-[#565d6b]">税込合計</span>
            <span class="text-base font-bold">{{ \App\Support\Decimal::formatAmount((string) $total) }} 円</span>
        </div>
    </div>
    @if ($note)
        <p class="mt-2 text-right text-xs text-[#8a90a0]">{{ $note }}</p>
    @endif
</div>
