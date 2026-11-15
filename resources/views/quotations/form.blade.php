@php
    use App\Enums\DetailType;
    use App\Support\DocumentForm;

    // 明細行の初期状態と行ごとのエラーは見積・受注で同じ組み立てになるため共通化している。
    $alpineConfig = [
        'rows' => DocumentForm::rows($quotation->exists ? $quotation->details : [], old('details')),
        'rowErrors' => DocumentForm::rowErrors($errors->getBag('default')),
        // 得意先・商品はコンボボックスで選ぶ。選択肢の形は見積・受注で同じため DocumentForm で組み立てる。
        'customers' => DocumentForm::customerOptions($customerOptions),
        'products' => DocumentForm::productOptions($productOptions),
        'unitPriceUrl' => route('unit-price'),
        // 入力中の金額の試算（保存と同じ計算。受注は与信の残り／超過も返す）。
        'totalsUrl' => route('document-totals'),
        'context' => 'quotation',
        'typeProduct' => DetailType::Product->value,
        'typeDiscount' => DetailType::Discount->value,
        'typeNote' => DetailType::Note->value,
        'customerId' => (string) old('customer_id', $quotation->customer_id),
        // 単価の適用日は見積日。
        'documentDate' => (string) old('quotation_date', $quotation->quotation_date?->format('Y-m-d')),
        // 有効期限の初期値は見積日＋30日。手で変えていない場合だけ再計算する。
        'validUntilDays' => 30,
        'validUntil' => (string) old('valid_until', $quotation->valid_until?->format('Y-m-d')),
    ];
@endphp

<x-app-layout :title="$quotation->exists ? '見積編集' : '見積新規作成'">

    <a href="{{ $quotation->exists ? route('quotations.show', $quotation) : route('quotations.index') }}" class="mb-3 inline-block text-sm text-[#565d6b] hover:underline">&larr; {{ $quotation->exists ? '見積詳細に戻る' : '見積一覧に戻る' }}</a>

    <div class="mb-4 flex items-center justify-between">
        <div>
            <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">販売管理 ／ 見積</p>
            <h1 class="text-[22px] font-bold tracking-tight">{{ $quotation->exists ? '見積編集' : '見積新規作成' }}</h1>
        </div>
    </div>

    {{-- 複製は編集画面へ遷移してメッセージを出すため、このフォームでも成功系の通知を表示する。 --}}
    @if (session('status'))
        <x-alert>{{ session('status') }}</x-alert>
    @endif

    @if (session('error'))
        <x-alert tone="error">{{ session('error') }}</x-alert>
    @endif

    @if ($errors->any())
        <x-alert tone="error">入力内容を確認してください。</x-alert>
    @endif

    <form method="POST" action="{{ $quotation->exists ? route('quotations.update', $quotation) : route('quotations.store') }}"
        x-data="documentForm(@js($alpineConfig))">
        @csrf
        @if ($quotation->exists)
            @method('PUT')
            {{-- 画面を開いた時点のバージョン。保存時に一致しなければ競合として扱う（共通ルール S6）。 --}}
            <input type="hidden" name="version" value="{{ old('version', $quotation->version) }}">
        @endif

        <div class="mb-4 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
            <p class="mb-4 text-[15px] font-bold">基本情報</p>

            <div class="mb-4 grid grid-cols-3 gap-4">
                <div>
                    <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">見積番号</p>
                    @if ($quotation->exists)
                        {{-- ステータスは番号の横に出す（2026-10-15 ユーザー判断）。バッジは番号より背が高いため、上下に -4px の余白を付けて
                     行の高さを番号の文字に合わせ、同じ行のほかの項目と縦位置をそろえる。 --}}
                        <div class="-my-1 flex items-center gap-2">
                            <p class="font-mono text-sm">{{ $quotation->quotation_no }}</p>
                            <x-quotation-status-badge :status="$quotation->status" />
                        </div>
                    @else
                        <p class="font-mono text-sm text-[#8a90a0]">（保存時に採番されます）</p>
                    @endif
                </div>
                <div>
                    <label for="quotation-date" class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">見積日 <span class="text-[#b91c1c]">*</span></label>
                    <input type="date" id="quotation-date" name="quotation_date" x-model="documentDate" x-on:change="onDocumentDateChange()"
                        class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                    @error('quotation_date')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="valid-until" class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">有効期限 <span class="text-[#b91c1c]">*</span></label>
                    <input type="date" id="valid-until" name="valid_until" x-model="validUntil" x-on:input="validUntilTouched = true"
                        class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                    @error('valid_until')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
            </div>

            <div class="grid grid-cols-3 gap-4">
                <div>
                    <label for="customer-id" class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">得意先 <span class="text-[#b91c1c]">*</span></label>
                    {{-- コード・名称の一部で絞り込んで選ぶ。初期値（old値・保存済みの値）は customerId から入る。 --}}
                    <x-combobox input-id="customer-id" options="customers" name="'customer_id'"
                        x-model="customerId" x-on:combobox-change="customerId = $event.detail.value; onCustomerChange()" />
                    @error('customer_id')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="staff-id" class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">担当者 <span class="text-[#b91c1c]">*</span></label>
                    <select id="staff-id" name="staff_id" class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                        <option value="">選択してください</option>
                        {{-- ユーザーにコード列が無いため氏名順（他マスタはコード順）。 --}}
                        @foreach ($staffOptions as $staff)
                            <option value="{{ $staff->id }}" @selected((string) old('staff_id', $quotation->staff_id) === (string) $staff->id)>
                                {{ $staff->name }}@unless ($staff->is_active)（無効）@endunless
                            </option>
                        @endforeach
                    </select>
                    @error('staff_id')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
            </div>
        </div>

        <div class="mb-4 overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
            <div class="flex items-center justify-between border-b border-[#c0c4cc] px-[26px] py-4">
                <div>
                    <p class="text-[15px] font-bold">明細</p>
                    <p class="mt-1 text-xs text-[#8a90a0]">区分を「値引き」にすると伝票全体の値引きを1行で表せます。「備考」は金額を持たない説明行です。</p>
                </div>
                <button type="button" x-on:click="addRow()" class="inline-flex h-9 shrink-0 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">行を追加</button>
            </div>

            @error('details')<p class="px-[26px] pt-4 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror

            <x-document-detail-rows quantity-label="数量" />

            {{-- 金額。得意先を選ぶと、入力中の明細を保存と同じ計算で試算して表示する。 --}}
            <x-document-form-totals />
        </div>

        {{-- 削除は見積詳細画面に集約している（操作の入口を1箇所にするため）。 --}}
        <div class="flex gap-2">
            <button type="submit" class="inline-flex h-9 items-center justify-center rounded-md bg-[#b91c1c] px-4 text-sm font-semibold text-white">保存する</button>
            <a href="{{ $quotation->exists ? route('quotations.show', $quotation) : route('quotations.index') }}" class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">キャンセル</a>
        </div>
    </form>

    @include('partials.document-form-script')
</x-app-layout>
