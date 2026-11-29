@php
    use App\Enums\DetailType;
    use App\Support\DocumentForm;

    $alpineConfig = [
        'rows' => DocumentForm::rows($order->exists ? $order->details : [], old('details')),
        'rowErrors' => DocumentForm::rowErrors($errors->getBag('default')),
        // 得意先・商品はコンボボックスで選ぶ。選択肢の形は見積・受注で同じため DocumentForm で組み立てる。
        'customers' => DocumentForm::customerOptions($customerOptions),
        'products' => DocumentForm::productOptions($productOptions),
        'unitPriceUrl' => route('unit-price'),
        // 入力中の金額の試算（保存と同じ計算。受注は与信の残り／超過も返す）。
        'totalsUrl' => route('document-totals'),
        'context' => 'order',
        'typeProduct' => DetailType::Product->value,
        'typeDiscount' => DetailType::Discount->value,
        'typeNote' => DetailType::Note->value,
        'customerId' => (string) old('customer_id', $order->customer_id),
        // 単価の適用日は受注日。
        'documentDate' => (string) old('order_date', $order->order_date?->format('Y-m-d')),
        // 納期は見積の有効期限と違い自動計算しない（validUntilDaysを渡さない）。
        // 納品先は得意先ごとに持つ。得意先を変えたら選択肢を入れ替えるため全得意先分を渡す。
        'deliveryAddresses' => $deliveryAddressOptions,
        'deliveryAddressId' => (string) old('delivery_address_id', $order->delivery_address_id),
        // 得意先を選んだ時点に与信限度額と現在の使用額を表示する（共通ルール S7）。
        'credits' => $creditStatuses,
        // 004b：出荷倉庫。得意先を選ぶとヘッダに既定の出荷倉庫が入り、ヘッダを変えると出荷倉庫が空の区分1の行に入る（S3）。
        'withWarehouse' => true,
        'warehouses' => $warehouseOptions->map(fn ($warehouse) => ['value' => $warehouse->id, 'label' => \App\Support\OptionLabel::of($warehouse)])->values()->all(),
        'customerWarehouses' => $customerWarehouses,
        'warehouseId' => (string) old('warehouse_id', $order->warehouse_id),
    ];
@endphp

<x-app-layout :title="$order->exists ? '受注編集' : '受注新規作成'">

    <a href="{{ $order->exists ? route('orders.show', $order) : route('orders.index') }}" class="mb-3 inline-block text-sm text-[#565d6b] hover:underline">&larr; {{ $order->exists ? '受注詳細に戻る' : '受注一覧に戻る' }}</a>

    <div class="mb-4 flex items-center justify-between">
        <div>
            <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">販売管理 ／ 受注</p>
            <h1 class="text-[22px] font-bold tracking-tight">{{ $order->exists ? '受注編集' : '受注新規作成' }}</h1>
        </div>
    </div>

    @if (session('status'))
        <x-alert>{{ session('status') }}</x-alert>
    @endif

    @if (session('error'))
        <x-alert tone="error">{{ session('error') }}</x-alert>
    @endif

    @if ($errors->any())
        <x-alert tone="error">入力内容を確認してください。</x-alert>
    @endif

    <form method="POST" action="{{ $order->exists ? route('orders.update', $order) : route('orders.store') }}"
        x-data="documentForm(@js($alpineConfig))">
        @csrf
        @if ($order->exists)
            @method('PUT')
            {{-- 画面を開いた時点のバージョン。保存時に一致しなければ競合として扱う（共通ルール S6）。 --}}
            <input type="hidden" name="version" value="{{ old('version', $order->version) }}">
        @endif

        <div class="mb-4 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
            <p class="mb-4 text-[15px] font-bold">基本情報</p>

            <div class="mb-4 grid grid-cols-3 gap-4">
                <div>
                    <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">受注番号</p>
                    @if ($order->exists)
                        {{-- ステータスは番号の横に出す（2026-10-15 ユーザー判断）。バッジは番号より背が高いため、上下に -4px の余白を付けて
                     行の高さを番号の文字に合わせ、同じ行のほかの項目と縦位置をそろえる。 --}}
                        <div class="-my-1 flex items-center gap-2">
                            <p class="font-mono text-sm">{{ $order->order_no }}</p>
                            <x-order-status-badge :status="$order->status" />
                        </div>
                    @else
                        <p class="font-mono text-sm text-[#8a90a0]">（保存時に採番されます）</p>
                    @endif
                </div>
                <div>
                    <label for="order-date" class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">受注日 <span class="text-[#b91c1c]">*</span></label>
                    <input type="date" id="order-date" name="order_date" x-model="documentDate" x-on:change="onDocumentDateChange()"
                        class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                    @error('order_date')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="delivery-date" class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">納期 <span class="text-[#b91c1c]">*</span></label>
                    <input type="date" id="delivery-date" name="delivery_date" value="{{ old('delivery_date', $order->delivery_date?->format('Y-m-d')) }}"
                        class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                    @error('delivery_date')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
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
                    <label for="delivery-address-id" class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">納品先</label>
                    {{-- 得意先に紐づく納品先だけを出す。得意先を変えると選択肢を入れ替える
                         （customer_delivery_addressesはcompany_idを持たないため必ず得意先を経由する）。 --}}
                    <select id="delivery-address-id" name="delivery_address_id" x-model="deliveryAddressId"
                        class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                        <option value="">（指定しない）</option>
                        <template x-for="address in availableDeliveryAddresses()" x-bind:key="address.id">
                            <option x-bind:value="address.id" x-text="address.name + (address.is_default ? '（既定）' : '')"></option>
                        </template>
                    </select>
                    @error('delivery_address_id')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="staff-id" class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">担当者 <span class="text-[#b91c1c]">*</span></label>
                    <select id="staff-id" name="staff_id" class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                        <option value="">選択してください</option>
                        @foreach ($staffOptions as $staff)
                            <option value="{{ $staff->id }}" @selected((string) old('staff_id', $order->staff_id) === (string) $staff->id)>
                                {{ $staff->name }}@unless ($staff->is_active)（無効）@endunless
                            </option>
                        @endforeach
                    </select>
                    @error('staff_id')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
            </div>

            {{-- 004b：既定の出荷倉庫（design_order.html「受注の入力」）。作成中は空でも保存でき、受注確定で区分1の全行に必須。 --}}
            <div class="mt-4 grid grid-cols-3 gap-4">
                <div>
                    <label for="warehouse-id" class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">出荷倉庫（既定）</label>
                    <select id="warehouse-id" name="warehouse_id" x-model="warehouseId" x-on:change="onWarehouseChange()"
                        class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                        <option value="">（指定しない）</option>
                        <template x-for="warehouse in warehouses" x-bind:key="warehouse.value">
                            <option x-bind:value="String(warehouse.value)" x-text="warehouse.label" x-bind:selected="String(warehouse.value) === String(warehouseId)"></option>
                        </template>
                    </select>
                    <p class="mt-1.5 text-xs text-[#8a90a0]">得意先を選ぶと得意先の既定の出荷倉庫が入ります。変えると、出荷倉庫が空の商品の行に入ります。</p>
                    @error('warehouse_id')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
            </div>
        </div>

        {{-- 与信の状況。確定操作まで気づけない状態にしないため、得意先を選んだ時点に出す（S7）。
             ここに出すのは入力中の目安で、記録される超過額は確定時にサーバーが計算した値（D8）。 --}}
        <div x-show="hasCreditLimit()" x-cloak class="mb-4 rounded-[10px] border px-[26px] py-4"
            x-bind:class="creditIsExceeded() ? 'border-[#b45309] bg-[#b45309]/5' : 'border-[#c0c4cc] bg-white'">
            <div class="flex flex-wrap items-center gap-6 text-sm">
                <span class="text-[13px] font-semibold text-[#565d6b]">与信</span>
                <span>限度額 <span x-text="creditLimitText()"></span></span>
                <span>現在の使用額 <span x-text="creditUsedText()"></span></span>
                <span x-bind:class="creditIsExceeded() ? 'font-bold text-[#b45309]' : 'font-semibold'" x-text="creditRemainingText()"></span>
            </div>
            <p x-show="creditIsExceeded()" class="mt-2 text-xs text-[#b45309]">与信限度額を超えています。受注確定時に警告が表示され、超過額が記録されます（登録は可能です）。</p>
        </div>

        <div class="mb-4 overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
            <div class="flex items-center justify-between border-b border-[#c0c4cc] px-[26px] py-4">
                <div>
                    <p class="text-[15px] font-bold">明細</p>
                    <p class="mt-1 text-xs text-[#8a90a0]">区分を「値引き」にすると伝票全体の値引きを1行で表せます。「備考」は金額を持たない説明行です。出荷倉庫は商品の行だけが持ち、受注確定までにすべての商品の行に必要です。</p>
                </div>
                <button type="button" x-on:click="addRow()" class="inline-flex h-9 shrink-0 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">行を追加</button>
            </div>

            @error('details')<p class="px-[26px] pt-4 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror

            <x-document-detail-rows quantity-label="受注数" :with-warehouse="true" />

            {{-- 金額。得意先を選ぶと、入力中の明細を保存と同じ計算で試算して表示する。 --}}
            <x-document-form-totals />
        </div>

        {{-- 削除は受注詳細画面に集約している。 --}}
        <div class="flex gap-2">
            <button type="submit" class="inline-flex h-9 items-center justify-center rounded-md bg-[#b91c1c] px-4 text-sm font-semibold text-white">保存する</button>
            <a href="{{ $order->exists ? route('orders.show', $order) : route('orders.index') }}" class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">キャンセル</a>
        </div>
    </form>

    @include('partials.document-form-script')
</x-app-layout>
