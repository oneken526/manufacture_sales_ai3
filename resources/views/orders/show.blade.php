@php
    use App\Enums\DetailType;
    use App\Enums\OrderStatus;
    use App\Enums\PermissionCode;
@endphp

<x-app-layout title="受注詳細">

    <a href="{{ route('orders.index') }}" class="mb-3 inline-block text-sm text-[#565d6b] hover:underline">&larr; 受注一覧に戻る</a>

    <div class="mb-4 flex items-center justify-between">
        <div>
            <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">販売管理 ／ 受注</p>
            <h1 class="text-[22px] font-bold tracking-tight">受注詳細</h1>
        </div>
    </div>

    @if (session('status'))
        <x-alert>{{ session('status') }}</x-alert>
    @endif

    @if (session('error'))
        <x-alert tone="error">{{ session('error') }}</x-alert>
    @endif

    {{-- 与信超過は処理を止めずに警告する（D8）。確定・変換が成功したうえで出るメッセージ。 --}}
    @if (session('warning'))
        <x-alert tone="warning">{{ session('warning') }}</x-alert>
    @endif

    {{-- 与信超過して確定した事実は詳細でも示す（警告が読まれないままにならないように。D8）。 --}}
    @if ($order->hasCreditExceeded())
        <x-alert tone="warning">この受注は与信限度額を {{ \App\Support\Decimal::formatAmount($order->credit_exceeded_amount) }} 円 超過した状態で確定されています。</x-alert>
    @endif

    <div class="mb-4 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
        <p class="mb-4 text-[15px] font-bold">基本情報</p>

        <div class="mb-4 grid grid-cols-3 gap-4">
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">受注番号</p>
                {{-- ステータスは番号の横に出す（2026-10-15 ユーザー判断）。バッジは番号より背が高いため、上下に -4px の余白を付けて
                 行の高さを番号の文字に合わせ、同じ行のほかの項目と縦位置をそろえる。 --}}
                <div class="-my-1 flex items-center gap-2">
                    <p class="font-mono text-sm">{{ $order->order_no }}</p>
                    <x-order-status-badge :status="$order->status" />
                </div>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">受注日</p>
                <p class="text-sm">{{ $order->order_date?->format('Y/m/d') }}</p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">納期</p>
                <p class="text-sm">{{ $order->delivery_date?->format('Y/m/d') }}</p>
            </div>
        </div>

        <div class="grid grid-cols-3 gap-4">
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">得意先</p>
                <p class="text-sm">
                    @if ($order->customer === null)
                        —
                    @elseif (auth()->user()->can(PermissionCode::CustomerView->value))
                        <a href="{{ route('customers.show', $order->customer) }}" class="text-[#2563eb] hover:underline">{{ $order->customer->name }}</a>
                    @else
                        {{ $order->customer->name }}
                    @endif
                </p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">納品先</p>
                {{-- 名称だけでは届け先を確認できないため住所も出す。未指定は出荷登録で決める（003 review RQ-6）。 --}}
                @if ($order->deliveryAddress !== null)
                    <p class="text-sm">{{ $order->deliveryAddress->name }}</p>
                    <p class="mt-0.5 text-xs text-[#565d6b]">{{ $order->deliveryAddress->address }}</p>
                @else
                    <p class="text-sm">未指定</p>
                    <p class="mt-0.5 text-xs text-[#8a90a0]">出荷登録時に指定できます。</p>
                @endif
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">担当者</p>
                <p class="text-sm">{{ $order->staff?->name ?? '—' }}</p>
            </div>
        </div>
    </div>

    {{-- 関連伝票。変換元の見積があればリンクする（直接受注はNULL）。 --}}
    @if ($order->quotation !== null)
        <div class="mb-4 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-5">
            <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">変換元の見積</p>
            <p class="text-sm">
                @can(PermissionCode::QuotationView->value)
                    <a href="{{ route('quotations.show', $order->quotation) }}" class="font-mono text-[#2563eb] hover:underline">{{ $order->quotation->quotation_no }}</a>
                @else
                    <span class="font-mono">{{ $order->quotation->quotation_no }}</span>
                @endcan
            </p>
        </div>
    @endif

    <div class="mb-4 overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
        <div class="border-b border-[#c0c4cc] px-[26px] py-4">
            <p class="text-[15px] font-bold">明細</p>
            <p class="mt-1 text-xs text-[#8a90a0]">出荷済数は004の出荷、請求済数は005の請求で値が入ります（値引き行・備考行は出荷の対象外のため常に0です）。</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-sm">
                <thead>
                    <tr class="border-b border-[#c0c4cc] text-left whitespace-nowrap text-[#565d6b]">
                        <th class="px-4 py-3 font-semibold">行</th>
                        <th class="px-4 py-3 font-semibold">区分</th>
                        <th class="px-4 py-3 font-semibold">商品コード</th>
                        <th class="px-4 py-3 font-semibold">品名</th>
                        <th class="px-4 py-3 text-right font-semibold">受注数</th>
                        <th class="px-4 py-3 text-right font-semibold">出荷済数</th>
                        <th class="px-4 py-3 text-right font-semibold">請求済数</th>
                        <th class="px-4 py-3 font-semibold">単位</th>
                        <th class="px-4 py-3 text-right font-semibold">単価</th>
                        <th class="px-4 py-3 text-right font-semibold">行値引き</th>
                        <th class="px-4 py-3 text-right font-semibold">金額</th>
                        <th class="px-4 py-3 font-semibold">税区分</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($order->details as $detail)
                        @php $isNote = $detail->detail_type === DetailType::Note; @endphp
                        <tr class="border-b border-[#eef0f3] whitespace-nowrap last:border-0">
                            <td class="px-4 py-3">{{ $detail->line_no }}</td>
                            {{-- 区分は商品・値引き・備考とも同じ灰色の文字で出す。商品以外の行は区分名で見分けられる（共通ルール S3）。 --}}
                            <td class="px-4 py-3"><span class="text-[#8a90a0]">{{ $detail->detail_type->label() }}</span></td>
                            <td class="px-4 py-3 font-mono">{{ $detail->product?->code ?? '' }}</td>
                            <td class="min-w-[160px] px-4 py-3 whitespace-normal">{{ $detail->product_name }}</td>
                            <td class="px-4 py-3 text-right">{{ $isNote ? '' : \App\Support\Decimal::formatQuantity((string) $detail->quantity) }}</td>
                            <td class="px-4 py-3 text-right">{{ $isNote ? '' : \App\Support\Decimal::formatQuantity((string) $detail->shipped_quantity) }}</td>
                            <td class="px-4 py-3 text-right">{{ $isNote ? '' : \App\Support\Decimal::formatQuantity((string) $detail->invoiced_quantity) }}</td>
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
        {{-- 金額は明細の枠の右下にまとめる（入力フォームの小計と同じ位置。2026-10-13 ユーザー判断）。 --}}
        <x-document-totals :subtotal="$order->subtotal_amount" :tax="$order->tax_amount" :total="$order->total_amount"
            :breakdown="$breakdown" note="税抜合計・消費税額・税込合計は確定時に保存された値です（参照のたびに再計算しません）。" />
    </div>

    {{-- ステータス履歴。追記のみで更新しない監査証跡（共通ルール S4）。 --}}
    <div class="mb-6 overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
        <div class="border-b border-[#c0c4cc] px-[26px] py-4">
            <p class="text-[15px] font-bold">ステータス履歴</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-sm">
                <thead>
                    <tr class="border-b border-[#c0c4cc] text-left text-[#565d6b]">
                        <th class="px-4 py-3 font-semibold">変更日時</th>
                        <th class="px-4 py-3 font-semibold">変更前</th>
                        <th class="px-4 py-3 font-semibold">変更後</th>
                        <th class="px-4 py-3 font-semibold">変更者</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($order->statusHistories as $history)
                        <tr class="border-b border-[#eef0f3] last:border-0">
                            <td class="px-4 py-3">{{ $history->changed_at?->format('Y/m/d H:i') }}</td>
                            <td class="px-4 py-3">
                                @if ($history->from_status === null)
                                    <span class="text-[#8a90a0]">（新規作成）</span>
                                @else
                                    <x-order-status-badge :status="$history->from_status" />
                                @endif
                            </td>
                            <td class="px-4 py-3"><x-order-status-badge :status="$history->to_status" /></td>
                            <td class="px-4 py-3">{{ $history->changedBy?->name ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="flex items-center justify-between">
        <div class="flex flex-wrap gap-2">
            @can(PermissionCode::OrderUpdate->value)
                @if ($order->status === OrderStatus::Draft)
                    <button type="button" onclick="document.getElementById('order-confirm-form').requestSubmit()"
                        class="inline-flex h-9 items-center justify-center rounded-md bg-[#2563eb] px-4 text-sm font-semibold text-white">受注確定</button>
                @endif

                @if ($order->status === OrderStatus::Confirmed)
                    <button type="button" onclick="document.getElementById('order-draft-form').requestSubmit()"
                        class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">作成中へ戻す</button>
                @endif

                @if ($order->isEditable())
                    <a href="{{ route('orders.edit', $order) }}" class="inline-flex h-9 items-center justify-center rounded-md bg-[#16a34a] px-4 text-sm font-semibold text-white">編集</a>
                @endif

                @if (in_array($order->status, [OrderStatus::Draft, OrderStatus::Confirmed], true))
                    <button type="button" onclick="document.getElementById('order-cancel-form').requestSubmit()"
                        class="inline-flex h-9 items-center justify-center rounded-md bg-[#565d6b] px-4 text-sm font-semibold text-white">キャンセル</button>
                @endif
            @endcan
            <a href="{{ route('orders.index') }}" class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">一覧に戻る</a>
        </div>
        @can(PermissionCode::OrderDelete->value)
            @if ($order->isDeletable())
                <button type="button" onclick="document.getElementById('order-delete-form').requestSubmit()"
                    class="inline-flex h-9 items-center justify-center rounded-md bg-[#111111] px-4 text-sm font-semibold text-white">削除</button>
            @endif
        @endcan
    </div>

    @if ($order->status === OrderStatus::Confirmed)
        <p class="mt-3 text-xs text-[#8a90a0]">内容を変更するには「作成中へ戻す」を実行してください（確定のまま編集できる設計にしていません）。</p>
    @endif

    {{-- ステータス変更はすべて同じ経路（PATCH .../status）へ送る。遷移先だけを変える。 --}}
    @can(PermissionCode::OrderUpdate->value)
        @if ($order->status === OrderStatus::Draft)
            <form id="order-confirm-form" method="POST" action="{{ route('orders.status.update', $order) }}"
                onsubmit="return confirm('この受注を確定します。確定後に内容を変更するには作成中へ戻す必要があります。よろしいですか？');" class="hidden">
                @csrf
                @method('PATCH')
                <input type="hidden" name="status" value="{{ OrderStatus::Confirmed->value }}">
                <input type="hidden" name="version" value="{{ $order->version }}">
            </form>
        @endif

        @if ($order->status === OrderStatus::Confirmed)
            <form id="order-draft-form" method="POST" action="{{ route('orders.status.update', $order) }}"
                onsubmit="return confirm('この受注を作成中へ戻します。よろしいですか？');" class="hidden">
                @csrf
                @method('PATCH')
                <input type="hidden" name="status" value="{{ OrderStatus::Draft->value }}">
                <input type="hidden" name="version" value="{{ $order->version }}">
            </form>
        @endif

        @if (in_array($order->status, [OrderStatus::Draft, OrderStatus::Confirmed], true))
            <form id="order-cancel-form" method="POST" action="{{ route('orders.status.update', $order) }}"
                onsubmit="return confirm('この受注をキャンセルします。キャンセルは元に戻せません。よろしいですか？');" class="hidden">
                @csrf
                @method('PATCH')
                <input type="hidden" name="status" value="{{ OrderStatus::Cancelled->value }}">
                <input type="hidden" name="version" value="{{ $order->version }}">
            </form>
        @endif
    @endcan

    @can(PermissionCode::OrderDelete->value)
        @if ($order->isDeletable())
            <form id="order-delete-form" method="POST" action="{{ route('orders.destroy', $order) }}"
                onsubmit="return confirm('この受注を削除します。よろしいですか？');" class="hidden">
                @csrf
                @method('DELETE')
            </form>
        @endif
    @endcan
</x-app-layout>
