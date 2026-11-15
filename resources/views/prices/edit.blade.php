{{-- 価格のまとめての編集（2026-11-07 ユーザー判断。002 design.html 価格マスタ）。

     同じ会社・得意先・商品の価格を表の行に並べ、単価・適用開始日をその場で直す。適用終了日は入力させず、
     1つ新しい行の開始日の前日を表示する（いちばん新しい行は無期限。保存の値はサーバーが同じ決まりで決める）。
     行の追加・削除は画面の中だけで行い、保存のときにまとめて反映する（PriceController::update）。
     すべての行を消して保存すると、確認のうえで、この得意先・商品の価格をすべて削除して一覧へ戻る。

     行の追加は price.create、行の削除は price.delete を持つ利用者だけにボタンを出す（サーバーでも確かめる）。
     数値・日付の欄はブラウザの入力チェック（吹き出し）で止めない。正しさは保存のときにサーバーが確かめ、
     行の下に赤い文字で出す。 --}}
@php
    $old = old('prices');

    // 入力エラーで戻ったときは送った値を、そうでなければ保存済みの価格を行にする。行の key は位置と同じ番号にする
    // （行ごとのエラーは送ったときの位置で返るため。resources/js/price-rows.js）。
    $sourceRows = is_array($old)
        ? array_values(array_filter($old, 'is_array'))
        : $samePrices->map(fn ($samePrice) => [
            'id' => $samePrice->getKey(),
            'unit_price' => \App\Support\Decimal::trimTrailingZeros((string) $samePrice->unit_price),
            'valid_from' => $samePrice->valid_from?->format('Y-m-d'),
        ])->all();

    $rows = [];

    foreach ($sourceRows as $index => $row) {
        $rows[] = [
            'key' => $index,
            'id' => ($row['id'] ?? '') === '' ? null : (int) $row['id'],
            'unit_price' => (string) ($row['unit_price'] ?? ''),
            'valid_from' => (string) ($row['valid_from'] ?? ''),
        ];
    }

    $alpineConfig = [
        'rows' => $rows,
        'rowErrors' => (object) \App\Support\RowErrors::byRow($errors->getBag('default'), 'prices'),
    ];
@endphp

<x-app-layout title="価格編集" :narrow="true">

    <a href="{{ route('prices.show', $price) }}" class="mb-3 inline-block text-sm text-[#565d6b] hover:underline">&larr; 価格詳細に戻る</a>

    <div class="mb-4 flex items-center justify-between">
        <div>
            <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">マスタ管理 ／ 価格マスタ</p>
            <h1 class="text-[22px] font-bold tracking-tight">価格編集</h1>
        </div>
        @if ($price->customer_id)
            <x-badge tone="accent">得意先別価格</x-badge>
        @else
            <x-badge tone="neutral">全得意先共通</x-badge>
        @endif
    </div>

    @if (session('error'))
        <x-alert tone="error">{{ session('error') }}</x-alert>
    @endif

    @if ($errors->any())
        <x-alert tone="error">入力内容を確認してください。</x-alert>
    @endif

    <form method="POST" action="{{ route('prices.update', $price) }}"
        x-data="priceRows(@js($alpineConfig))" x-on:submit="confirmSubmit($event)">
        @csrf
        @method('PUT')

        {{-- 得意先・商品はまとまりを決める値のため変えられない（変えるときは新しく登録する）。 --}}
        <div class="mb-4 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
            <p class="mb-4 text-[15px] font-bold">適用対象</p>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">得意先</p>
                    <p class="text-sm">{{ $price->customer ? $price->customer->code.'：'.$price->customer->name : '全得意先共通' }}</p>
                </div>
                <div>
                    <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">商品</p>
                    <p class="text-sm">{{ $price->product ? $price->product->code.'：'.$price->product->name : '—' }}</p>
                </div>
            </div>
        </div>

        <div class="mb-6 overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
            <div class="flex items-center justify-between border-b border-[#c0c4cc] px-[26px] py-4">
                <div>
                    <p class="text-[15px] font-bold">単価・適用期間</p>
                    <p class="mt-1 text-xs text-[#8a90a0]">適用終了日は自動で決まります（1つ新しい価格の開始日の前日。いちばん新しい価格は無期限）。期間限定の価格は、終わる日の翌日から始まる価格の行を足して表します。</p>
                </div>
                @can(\App\Enums\PermissionCode::PriceCreate->value)
                    <button type="button" x-on:click="addRow()" class="inline-flex h-9 shrink-0 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">行を追加</button>
                @endcan
            </div>

            @error('prices')<p class="px-[26px] pt-4 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror

            <table class="w-full border-collapse text-sm">
                <thead>
                    <tr class="border-b border-[#c0c4cc] text-left whitespace-nowrap text-[#565d6b]">
                        <th class="px-5 py-3 font-semibold">単価（円） <span class="text-[#b91c1c]">*</span></th>
                        <th class="px-5 py-3 font-semibold">適用開始日 <span class="text-[#b91c1c]">*</span></th>
                        <th class="px-5 py-3 font-semibold">適用終了日</th>
                        @can(\App\Enums\PermissionCode::PriceDelete->value)
                            <th class="px-5 py-3 font-semibold">操作</th>
                        @endcan
                    </tr>
                </thead>
                <tbody>
                    <template x-for="(row, index) in rows" x-bind:key="row.key">
                        <tr class="border-b border-[#eef0f3] align-top last:border-0">
                            <td class="px-5 py-3">
                                <input type="hidden" x-bind:name="`prices[${index}][id]`" x-bind:value="row.id ?? ''">
                                {{-- 矢印で1ずつ増減し、小数も手で入力できる。吹き出しで止めないため min は付けない。 --}}
                                <input type="number" step="any" x-bind:name="`prices[${index}][unit_price]`" x-model="row.unit_price"
                                    class="h-9 w-[140px] rounded-md border border-[#c0c4cc] bg-white px-2 text-right text-sm">
                                <template x-for="message in errorsFor(row)" x-bind:key="message">
                                    <p class="mt-1.5 text-xs text-[#b91c1c]" x-text="message"></p>
                                </template>
                            </td>
                            <td class="px-5 py-3">
                                {{-- 開始日を確定したら、開始日の新しい順の位置へ並べ直す。 --}}
                                <input type="date" x-bind:name="`prices[${index}][valid_from]`" x-model="row.valid_from" x-on:change="sortRows()"
                                    class="h-9 w-[160px] rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                            </td>
                            {{-- 適用終了日は表示だけ（送らない）。入力欄と同じ高さの枠の中で上下の真ん中に置き、ほかのセルの1行目とそろえる
                                 （行は上詰め。入力エラーで行が伸びてもそろうように。2026-11-07 ユーザー判断）。 --}}
                            <td class="px-5 py-3 whitespace-nowrap text-[#565d6b]"><div class="flex h-9 items-center" x-text="validToText(row)"></div></td>
                            @can(\App\Enums\PermissionCode::PriceDelete->value)
                                <td class="px-5 py-3">
                                    <button type="button" x-on:click="removeRow(index)"
                                        class="inline-flex h-9 items-center justify-center whitespace-nowrap rounded-md bg-[#111111] px-3 text-[13px] font-semibold text-white">削除</button>
                                </td>
                            @endcan
                        </tr>
                    </template>
                </tbody>
            </table>

            <p x-show="rows.length === 0" x-cloak class="px-[26px] py-6 text-sm text-[#b91c1c]">
                行がありません。このまま保存すると、この得意先・商品の価格がすべて削除されます。
            </p>

            {{-- 優先順位は画面から入力させず、得意先の指定有無から自動で決める（spec S5）。 --}}
            <p class="border-t border-[#eef0f3] px-[26px] py-3 text-xs text-[#8a90a0]">優先順位は自動で設定されます（得意先を指定した個別価格＝{{ \App\Models\Price::PRIORITY_CUSTOMER }}／全得意先共通＝{{ \App\Models\Price::PRIORITY_SHARED }}）。</p>
        </div>

        <div class="flex gap-2">
            <button type="submit" class="inline-flex h-9 items-center justify-center rounded-md bg-[#b91c1c] px-4 text-sm font-semibold text-white">保存する</button>
            <a href="{{ route('prices.show', $price) }}" class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">キャンセル</a>
        </div>
    </form>
</x-app-layout>
