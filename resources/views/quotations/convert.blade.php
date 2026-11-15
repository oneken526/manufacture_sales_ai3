@php
    use App\Enums\DetailType;
@endphp

<x-app-layout title="見積から受注を作成">

    <a href="{{ route('quotations.show', $quotation) }}" class="mb-3 inline-block text-sm text-[#565d6b] hover:underline">&larr; 見積詳細に戻る</a>

    <div class="mb-4">
        <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">販売管理 ／ 見積 ／ 受注へ変換</p>
        <h1 class="text-[22px] font-bold tracking-tight">見積から受注を作成</h1>
    </div>

    @if (session('error'))
        <x-alert tone="error">{{ session('error') }}</x-alert>
    @endif

    @if ($errors->any())
        <x-alert tone="error">入力内容を確認してください。</x-alert>
    @endif

    {{-- 与信超過は止めずに警告する（D8）。変換の時点でも確認するのは、超過に気づかないまま
         受注を作ってしまうのを防ぐため（design_conversion.html）。 --}}
    @if ($creditWarning !== null)
        <x-alert tone="warning">{{ $creditWarning }}</x-alert>
    @endif

    <div class="mb-5 rounded-r-md border-l-2 border-[#b45309] bg-[#b45309]/10 px-3.5 py-2.5 text-[13px] text-[#565d6b]">
        受注には見積に無い項目（受注日・納期・納品先）があるため、ここで入力してから受注を作成します。
        <strong>得意先・担当者・明細はこの画面では変更できません。</strong>内容を変える必要がある場合は、いったん見積へ戻って編集し、あらためて変換してください。
        作成される受注は「作成中」です。確定するには受注詳細で「受注確定」を実行してください。
    </div>

    <div class="mb-4 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
        <p class="mb-4 text-[15px] font-bold">変換元の見積</p>

        <div class="grid grid-cols-3 gap-4">
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">見積番号</p>
                <p class="text-sm">
                    <a href="{{ route('quotations.show', $quotation) }}" class="font-mono text-[#2563eb] hover:underline">{{ $quotation->quotation_no }}</a>
                </p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">得意先</p>
                <p class="text-sm">{{ $quotation->customer?->name ?? '—' }}</p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">担当者</p>
                <p class="text-sm">{{ $quotation->staff?->name ?? '—' }}</p>
            </div>
        </div>
    </div>

    {{-- 与信の状況（共通ルール S7）。限度額が未設定（0）の得意先はチェック対象外。 --}}
    <div class="mb-4 rounded-[10px] border {{ $creditWarning !== null ? 'border-[#b45309] bg-[#b45309]/5' : 'border-[#c0c4cc] bg-white' }} px-[26px] py-5">
        <p class="mb-3 text-[15px] font-bold">与信の状況</p>
        @if ($credit['limit'] === null)
            <p class="text-sm text-[#8a90a0]">この得意先は与信限度額が未設定のため、与信チェックの対象外です。</p>
        @else
            <div class="flex flex-wrap items-center gap-8 text-sm">
                <div>
                    <p class="mb-1 text-[13px] font-semibold text-[#565d6b]">与信限度額</p>
                    <p>{{ \App\Support\Decimal::formatAmount($credit['limit']) }} 円</p>
                </div>
                <div>
                    <p class="mb-1 text-[13px] font-semibold text-[#565d6b]">現在の使用額</p>
                    <p>{{ \App\Support\Decimal::formatAmount($credit['used']) }} 円</p>
                </div>
                <div>
                    <p class="mb-1 text-[13px] font-semibold text-[#565d6b]">今回の受注額</p>
                    <p>{{ \App\Support\Decimal::formatAmount((string) $quotation->total_amount) }} 円</p>
                </div>
                <div>
                    <p class="mb-1 text-[13px] font-semibold text-[#565d6b]">超過額</p>
                    <p class="{{ $creditWarning !== null ? 'font-bold text-[#b45309]' : '' }}">
                        {{ $creditExceeded === null ? '—' : \App\Support\Decimal::formatAmount($creditExceeded).' 円' }}
                    </p>
                </div>
            </div>
        @endif
    </div>

    <div class="mb-4 overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
        <div class="border-b border-[#c0c4cc] px-[26px] py-4">
            <p class="text-[15px] font-bold">明細（変更できません）</p>
            <p class="mt-1 text-xs text-[#8a90a0]">単価も税率も取り直さず、見積の内容をそのまま受注へ引き継ぎます。</p>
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
                        @php $isNote = $detail->detail_type === DetailType::Note; @endphp
                        <tr class="border-b border-[#eef0f3] whitespace-nowrap last:border-0">
                            <td class="px-4 py-3">{{ $detail->line_no }}</td>
                            {{-- 区分は商品・値引き・備考とも同じ灰色の文字で出す。商品以外の行は区分名で見分けられる（共通ルール S3）。 --}}
                            <td class="px-4 py-3"><span class="text-[#8a90a0]">{{ $detail->detail_type->label() }}</span></td>
                            <td class="px-4 py-3 font-mono">{{ $detail->product?->code ?? '' }}</td>
                            <td class="min-w-[160px] px-4 py-3 whitespace-normal">{{ $detail->product_name }}</td>
                            <td class="px-4 py-3 text-right">{{ $isNote ? '' : \App\Support\Decimal::formatQuantity((string) $detail->quantity) }}</td>
                            <td class="px-4 py-3">{{ $detail->unit }}</td>
                            <td class="px-4 py-3 text-right">{{ $isNote ? '' : \App\Support\Decimal::formatUnitPrice((string) $detail->unit_price) }}</td>
                            <td class="px-4 py-3 text-right">{{ bccomp((string) $detail->discount_amount, '0', 2) === 0 ? '' : \App\Support\Decimal::formatAmount((string) $detail->discount_amount) }}</td>
                            <td class="px-4 py-3 text-right">{{ $isNote ? '' : \App\Support\Decimal::formatAmount((string) $detail->amount) }}</td>
                            <td class="px-4 py-3">{{ $detail->taxCategoryLabel() }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{-- 金額は明細の枠の右下にまとめる（見積詳細・受注詳細と同じ部品）。 --}}
        <x-document-totals :subtotal="$quotation->subtotal_amount" :tax="$quotation->tax_amount" :total="$quotation->total_amount"
            :breakdown="$breakdown" />
    </div>

    <form method="POST" action="{{ route('quotations.convert.store', $quotation) }}">
        @csrf
        {{-- 見積を開いた時点のバージョン。保存時に一致しなければ競合として扱い、何も作成しない（S6）。 --}}
        <input type="hidden" name="version" value="{{ $quotation->version }}">

        <div class="mb-4 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
            <p class="mb-4 text-[15px] font-bold">受注の情報（入力してください）</p>

            <div class="grid grid-cols-3 gap-4">
                <div>
                    <label for="order-date" class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">受注日 <span class="text-[#b91c1c]">*</span></label>
                    <input type="date" id="order-date" name="order_date" value="{{ old('order_date', $defaultOrderDate->format('Y-m-d')) }}"
                        class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                    @error('order_date')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="delivery-date" class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">納期 <span class="text-[#b91c1c]">*</span></label>
                    <input type="date" id="delivery-date" name="delivery_date" value="{{ old('delivery_date') }}"
                        class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                    @error('delivery_date')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="delivery-address-id" class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">納品先</label>
                    {{-- 見積の得意先に紐づく納品先のみ。既定納品先を先頭にし、初期値にする。 --}}
                    <select id="delivery-address-id" name="delivery_address_id" class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                        <option value="">（指定しない）</option>
                        @foreach ($deliveryAddressOptions as $address)
                            <option value="{{ $address->id }}"
                                @selected((string) old('delivery_address_id', $deliveryAddressOptions->firstWhere('is_default', true)?->id) === (string) $address->id)>
                                {{ $address->name }}@if ($address->is_default)（既定）@endif
                            </option>
                        @endforeach
                    </select>
                    @error('delivery_address_id')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
            </div>
        </div>

        <div class="flex gap-2">
            <button type="submit" class="inline-flex h-9 items-center justify-center rounded-md bg-[#b91c1c] px-4 text-sm font-semibold text-white"
                onclick="return confirm('この見積から受注を作成します。見積のステータスは受注確定になります。よろしいですか？');">受注を作成する</button>
            <a href="{{ route('quotations.show', $quotation) }}" class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">戻る</a>
        </div>
    </form>
</x-app-layout>
