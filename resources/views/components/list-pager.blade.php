{{-- 一覧の件数とページ送り（表の上と下で同じものを出す。2026-10-25 ユーザー依頼）。

     件数は「全◯件中 ◯〜◯件を表示」。ボタンは2ページ以上あるときだけ出す。
     上下で表示位置をそろえるため、件数とボタンをまとめて右に寄せる（2026-10-25 ユーザー依頼）。

     paginator: 一覧のページ分割の結果。
     unit: 件数の単位（価格の一覧は商品単位でページを分けるため「商品」）。
     suffix: 件数の後ろに足す補足（価格の一覧の「（価格◯件）」）。 --}}
@props(['paginator', 'unit' => '件', 'suffix' => null])

<div {{ $attributes->merge(['class' => 'flex flex-wrap items-center justify-end gap-4']) }}>
    <p class="m-0 text-sm text-[#8a90a0]">
        全{{ $paginator->total() }}{{ $unit }}中 {{ $paginator->firstItem() ?? 0 }}〜{{ $paginator->lastItem() ?? 0 }}{{ $unit }}を表示{{ $suffix }}
    </p>
    {{ $paginator->links('pagination.buttons') }}
</div>
