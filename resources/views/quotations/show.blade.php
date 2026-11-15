@php
    use App\Enums\PermissionCode;
    use App\Enums\QuotationStatus;
@endphp

<x-app-layout title="見積詳細">

    <a href="{{ route('quotations.index') }}" class="mb-3 inline-block text-sm text-[#565d6b] hover:underline">&larr; 見積一覧に戻る</a>

    <div class="mb-4 flex items-center justify-between">
        <div>
            <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">販売管理 ／ 見積</p>
            <h1 class="text-[22px] font-bold tracking-tight">見積詳細</h1>
        </div>
    </div>

    @if (session('status'))
        <x-alert>{{ session('status') }}</x-alert>
    @endif

    @if (session('error'))
        <x-alert tone="error">{{ session('error') }}</x-alert>
    @endif

    {{-- 失注の登録などで入力エラーになって戻ったとき、画面の上でも気づけるようにする（入力フォームと同じ扱い）。 --}}
    @if ($errors->any())
        <x-alert tone="error">入力内容を確認してください。</x-alert>
    @endif

    <div class="mb-4 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
        <p class="mb-4 text-[15px] font-bold">基本情報</p>

        <div class="mb-4 grid grid-cols-3 gap-4">
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">見積番号</p>
                {{-- ステータスは番号の横に出す（2026-10-15 ユーザー判断）。バッジは番号より背が高いため、上下に -4px の余白を付けて
                 行の高さを番号の文字に合わせ、同じ行のほかの項目と縦位置をそろえる。 --}}
                <div class="-my-1 flex items-center gap-2">
                    <p class="font-mono text-sm">{{ $quotation->quotation_no }}</p>
                    <x-quotation-status-badge :status="$quotation->status" />
                </div>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">見積日</p>
                <p class="text-sm">{{ $quotation->quotation_date?->format('Y/m/d') }}</p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">有効期限</p>
                <p class="text-sm {{ $quotation->isExpired() ? 'font-semibold text-[#b45309]' : '' }}">
                    {{ $quotation->valid_until?->format('Y/m/d') }}
                    @if ($quotation->isExpired())
                        （期限切れ）
                    @endif
                </p>
            </div>
        </div>

        <div class="grid grid-cols-3 gap-4">
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">得意先</p>
                <p class="text-sm">
                    @if ($quotation->customer === null)
                        —
                    @elseif (auth()->user()->can(PermissionCode::CustomerView->value))
                        <a href="{{ route('customers.show', $quotation->customer) }}" class="text-[#2563eb] hover:underline">{{ $quotation->customer->name }}</a>
                    @else
                        {{ $quotation->customer->name }}
                    @endif
                </p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">担当者</p>
                <p class="text-sm">{{ $quotation->staff?->name ?? '—' }}</p>
            </div>
        </div>

        {{-- 提示日・提示版数はステータスによらず常に表示する。提示してから作成中へ戻した見積でも、
             提示した事実を画面から消さないため（2026-10-25 ユーザー判断）。一度も提示していなければ「（未提示）」。
             ステータスを変える操作で自動記録される値で、直接編集する項目ではない（design_quotation.html「表示項目（ヘッダ）」）。 --}}
        <div class="mt-4 grid grid-cols-3 gap-4 border-t border-[#eef0f3] pt-4">
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">提示日</p>
                <p class="text-sm">{{ $quotation->presented_date?->format('Y/m/d') ?? '（未提示）' }}</p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">提示版数</p>
                <p class="text-sm">{{ $quotation->revision_no > 0 ? '第'.$quotation->revision_no.'版' : '（未提示）' }}</p>
            </div>
        </div>

        @if ($quotation->status === QuotationStatus::Lost)
            <div class="mt-4 grid grid-cols-3 gap-4 border-t border-[#eef0f3] pt-4">
                <div>
                    <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">失注理由</p>
                    <p class="text-sm">{{ $quotation->lost_reason?->label() ?? '—' }}</p>
                </div>
                @if (filled($quotation->lost_note))
                    <div class="col-span-2">
                        <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">失注理由の補足</p>
                        <p class="text-sm whitespace-pre-line">{{ $quotation->lost_note }}</p>
                    </div>
                @endif
            </div>
        @endif
    </div>

    <div class="mb-6 overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
        <div class="border-b border-[#c0c4cc] px-[26px] py-4">
            <p class="text-[15px] font-bold">明細</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-sm">
                <thead>
                    <tr class="border-b border-[#c0c4cc] text-left whitespace-nowrap text-[#565d6b]">
                        <th class="px-4 py-3 font-semibold">行</th>
                        <th class="px-4 py-3 font-semibold">区分</th>
                        <th class="px-4 py-3 font-semibold">商品コード</th>
                        <th class="px-4 py-3 font-semibold">品名</th>
                        <th class="px-4 py-3 text-right font-semibold">数量</th>
                        <th class="px-4 py-3 font-semibold">単位</th>
                        <th class="px-4 py-3 text-right font-semibold">単価</th>
                        <th class="px-4 py-3 text-right font-semibold">行値引き</th>
                        <th class="px-4 py-3 text-right font-semibold">金額</th>
                        <th class="px-4 py-3 font-semibold">税区分</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($quotation->details as $detail)
                        <tr class="border-b border-[#eef0f3] whitespace-nowrap last:border-0">
                            <td class="px-4 py-3">{{ $detail->line_no }}</td>
                            {{-- 区分は商品・値引き・備考とも同じ灰色の文字で出す。商品以外の行は区分名で見分けられる（共通ルール S3）。 --}}
                            <td class="px-4 py-3"><span class="text-[#8a90a0]">{{ $detail->detail_type->label() }}</span></td>
                            <td class="px-4 py-3 font-mono">{{ $detail->product?->code ?? '' }}</td>
                            {{-- 明細に保存された値（商品マスタの改称に影響されない）。 --}}
                            <td class="min-w-[160px] px-4 py-3 whitespace-normal">{{ $detail->product_name }}</td>
                            <td class="px-4 py-3 text-right">{{ $detail->detail_type === \App\Enums\DetailType::Note ? '' : \App\Support\Decimal::formatQuantity((string) $detail->quantity) }}</td>
                            <td class="px-4 py-3">{{ $detail->unit }}</td>
                            <td class="px-4 py-3 text-right">{{ $detail->detail_type === \App\Enums\DetailType::Note ? '' : \App\Support\Decimal::formatUnitPrice((string) $detail->unit_price) }}</td>
                            <td class="px-4 py-3 text-right">{{ bccomp((string) $detail->discount_amount, '0', 2) === 0 ? '' : \App\Support\Decimal::formatAmount((string) $detail->discount_amount) }}</td>
                            <td class="px-4 py-3 text-right">{{ $detail->detail_type === \App\Enums\DetailType::Note ? '' : \App\Support\Decimal::formatAmount((string) $detail->amount) }}</td>
                            <td class="px-4 py-3">{{ $detail->taxCategoryLabel() }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{-- 金額は明細の枠の右下にまとめる（入力フォームの小計と同じ位置。2026-10-13 ユーザー判断）。 --}}
        <x-document-totals :subtotal="$quotation->subtotal_amount" :tax="$quotation->tax_amount" :total="$quotation->total_amount"
            :breakdown="$breakdown" note="税抜合計・消費税額・税込合計は確定時に保存された値です（参照のたびに再計算しません）。" />
    </div>

    {{-- 関連伝票。この見積を変換元とする受注があればリンクする（1見積→1受注。D9）。 --}}
    @if ($convertedOrder !== null)
        <div class="mb-4 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-5">
            <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">この見積から作成された受注</p>
            <p class="text-sm">
                @can(PermissionCode::OrderView->value)
                    <a href="{{ route('orders.show', $convertedOrder) }}" class="font-mono text-[#2563eb] hover:underline">{{ $convertedOrder->order_no }}</a>
                @else
                    <span class="font-mono">{{ $convertedOrder->order_no }}</span>
                @endcan
            </p>
        </div>
    @endif

    @can(PermissionCode::QuotationUpdate->value)
        {{-- 失注理由・補足が入力エラーで戻ってきたときは、エラー文が見えるよう「失注の登録」の枠を開いて始める。 --}}
        <div x-data="{ lostOpen: @js($errors->hasAny(['lost_reason', 'lost_note'])) }" class="mb-4">
            <div class="flex flex-wrap items-center gap-2">
                @if ($quotation->status === QuotationStatus::Draft)
                    <button type="button" onclick="document.getElementById('quotation-present-form').requestSubmit()"
                        class="inline-flex h-9 items-center justify-center rounded-md bg-[#2563eb] px-4 text-sm font-semibold text-white">提示</button>
                @endif

                @if ($quotation->status === QuotationStatus::Presented)
                    <button type="button" onclick="document.getElementById('quotation-draft-form').requestSubmit()"
                        class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">作成中へ戻す</button>
                @endif

                {{-- 失注にできるかは遷移表で決める（提示済のときだけ。2026-10-25 ユーザー判断）。 --}}
                @if ($quotation->status->canTransitionTo(QuotationStatus::Lost))
                    <button type="button" x-on:click="lostOpen = ! lostOpen"
                        class="inline-flex h-9 items-center justify-center rounded-md bg-[#565d6b] px-4 text-sm font-semibold text-white">失注</button>
                @endif

                @if ($quotation->status === QuotationStatus::Lost)
                    <button type="button" onclick="document.getElementById('quotation-unlost-form').requestSubmit()"
                        class="inline-flex h-9 items-center justify-center rounded-md bg-[#565d6b] px-4 text-sm font-semibold text-white">失注を取り消す</button>
                @endif
            </div>

            {{-- 失注は理由の選択が必須のため、確認なしで送らずその場で入力させる（D6）。 --}}
            @if ($quotation->status->canTransitionTo(QuotationStatus::Lost))
                <form x-show="lostOpen" x-cloak method="POST" action="{{ route('quotations.status.update', $quotation) }}"
                    class="mt-3 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="status" value="{{ QuotationStatus::Lost->value }}">
                    <input type="hidden" name="version" value="{{ $quotation->version }}">

                    <p class="mb-4 text-[15px] font-bold">失注の登録</p>

                    <div x-data="{ reason: @js((string) old('lost_reason', '')) }" class="mb-4 grid grid-cols-2 gap-4">
                        <div>
                            <label for="lost-reason" class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">失注理由 <span class="text-[#b91c1c]">*</span></label>
                            <select id="lost-reason" name="lost_reason" x-model="reason" class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                                <option value="">選択してください</option>
                                @foreach (\App\Enums\LostReason::options() as $value => $label)
                                    <option value="{{ $value }}" @selected((string) old('lost_reason') === (string) $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('lost_reason')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            {{-- 「その他」を選んだ場合は補足が必須。必須マークも合わせて切り替える。 --}}
                            <label for="lost-note" class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">
                                失注理由の補足
                                <span class="text-[#b91c1c]" x-show="reason === '{{ \App\Enums\LostReason::Other->value }}'" x-cloak>*</span>
                            </label>
                            <input type="text" id="lost-note" name="lost_note" value="{{ old('lost_note') }}" maxlength="500"
                                class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                            @error('lost_note')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                        </div>
                    </div>

                    <div class="flex gap-2">
                        <button type="submit" class="inline-flex h-9 items-center justify-center rounded-md bg-[#b91c1c] px-4 text-sm font-semibold text-white">失注として登録</button>
                        <button type="button" x-on:click="lostOpen = false" class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">キャンセル</button>
                    </div>
                </form>
            @endif
        </div>
    @endcan

    <div class="flex items-center justify-between">
        <div class="flex flex-wrap gap-2">
            @can(PermissionCode::QuotationUpdate->value)
                @if ($quotation->isEditable())
                    <a href="{{ route('quotations.edit', $quotation) }}" class="inline-flex h-9 items-center justify-center rounded-md bg-[#16a34a] px-4 text-sm font-semibold text-white">編集</a>
                @endif
            @endcan
            @can(PermissionCode::QuotationCreate->value)
                <button type="button" onclick="document.getElementById('quotation-duplicate-form').requestSubmit()"
                    class="inline-flex h-9 items-center justify-center rounded-md bg-[#ea580c] px-4 text-sm font-semibold text-white">複製</button>
            @endcan
            {{-- 受注へ変換。提示済かつ有効期限が本日以降のときだけ出す。期限切れはボタンを出さず、
                 直接リクエストされた場合もサーバー側で拒否する（design_conversion.html）。 --}}
            @if ($quotation->isConvertible() && auth()->user()->can(PermissionCode::OrderCreate->value))
                <a href="{{ route('quotations.convert', $quotation) }}" class="inline-flex h-9 items-center justify-center rounded-md bg-[#2563eb] px-4 text-sm font-semibold text-white">受注へ変換</a>
            @endif
            <a href="{{ route('quotations.index') }}" class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">一覧に戻る</a>
        </div>
        @can(PermissionCode::QuotationDelete->value)
            @if ($quotation->isDeletable())
                <button type="button" onclick="document.getElementById('quotation-delete-form').requestSubmit()"
                    class="inline-flex h-9 items-center justify-center rounded-md bg-[#111111] px-4 text-sm font-semibold text-white">削除</button>
            @endif
        @endcan
    </div>

    {{-- ステータス変更はすべて同じ経路（PATCH .../status）へ送る。遷移先だけを変える。 --}}
    @can(PermissionCode::QuotationUpdate->value)
        @if ($quotation->status === QuotationStatus::Draft)
            <form id="quotation-present-form" method="POST" action="{{ route('quotations.status.update', $quotation) }}"
                onsubmit="return confirm('この見積を提示済にします。提示日と提示版数が記録されます。よろしいですか？');" class="hidden">
                @csrf
                @method('PATCH')
                <input type="hidden" name="status" value="{{ QuotationStatus::Presented->value }}">
                <input type="hidden" name="version" value="{{ $quotation->version }}">
            </form>
        @endif

        @if ($quotation->status === QuotationStatus::Presented)
            <form id="quotation-draft-form" method="POST" action="{{ route('quotations.status.update', $quotation) }}"
                onsubmit="return confirm('この見積を作成中へ戻します。提示日と提示版数はそのまま残ります。よろしいですか？');" class="hidden">
                @csrf
                @method('PATCH')
                <input type="hidden" name="status" value="{{ QuotationStatus::Draft->value }}">
                <input type="hidden" name="version" value="{{ $quotation->version }}">
            </form>
        @endif

        @if ($quotation->status === QuotationStatus::Lost)
            <form id="quotation-unlost-form" method="POST" action="{{ route('quotations.status.update', $quotation) }}"
                onsubmit="return confirm('失注を取り消して提示済へ戻します。失注理由と補足は消えます。よろしいですか？');" class="hidden">
                @csrf
                @method('PATCH')
                <input type="hidden" name="status" value="{{ QuotationStatus::Presented->value }}">
                <input type="hidden" name="version" value="{{ $quotation->version }}">
            </form>
        @endif
    @endcan

    @can(PermissionCode::QuotationCreate->value)
        <form id="quotation-duplicate-form" method="POST" action="{{ route('quotations.duplicate', $quotation) }}"
            onsubmit="return confirm('この見積の内容で新しい見積を作成します。元の見積は変更されません。よろしいですか？');" class="hidden">
            @csrf
        </form>
    @endcan

    @can(PermissionCode::QuotationDelete->value)
        @if ($quotation->isDeletable())
            <form id="quotation-delete-form" method="POST" action="{{ route('quotations.destroy', $quotation) }}"
                onsubmit="return confirm('この見積を削除します。よろしいですか？');" class="hidden">
                @csrf
                @method('DELETE')
            </form>
        @endif
    @endcan
</x-app-layout>
