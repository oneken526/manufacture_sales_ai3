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

        {{-- 004b：既定の出荷倉庫と、引当状況・出荷状況（受注一覧と同じ出し方。design_order.html「受注詳細」）。 --}}
        <div class="mt-4 grid grid-cols-3 gap-4">
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">出荷倉庫（既定）</p>
                <p class="text-sm">{{ $order->warehouse?->name ?? '—' }}</p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">引当状況</p>
                <div class="-my-1 flex items-center text-sm"><x-order-progress-badge :order="$order" kind="allocation" /></div>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">出荷状況</p>
                <div class="-my-1 flex items-center text-sm"><x-order-progress-badge :order="$order" kind="shipment" /></div>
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
            {{-- 004b：未引当＝受注残（受注数 − 出荷済数 − 打切数）− 引当数。指示中は引当のうち出荷指示を出した数。
                 値引き行・備考行は引当・出荷の対象外のため、数の列を「—」で出す（003 D13）。 --}}
            <p class="mt-1 text-xs text-[#8a90a0]">未引当＝受注数 − 出荷済数 − 打切数 − 引当数。指示中は、引当のうち出荷指示を出した数です。</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-sm">
                <thead>
                    <tr class="border-b border-[#c0c4cc] text-left whitespace-nowrap text-[#565d6b]">
                        <th class="px-4 py-3 font-semibold">行</th>
                        <th class="px-4 py-3 font-semibold">区分</th>
                        <th class="px-4 py-3 font-semibold">商品コード</th>
                        <th class="px-4 py-3 font-semibold">品名</th>
                        <th class="px-4 py-3 font-semibold">出荷倉庫</th>
                        <th class="px-4 py-3 text-right font-semibold">受注数</th>
                        <th class="px-4 py-3 text-right font-semibold">引当数</th>
                        <th class="px-4 py-3 text-right font-semibold">指示中</th>
                        <th class="px-4 py-3 text-right font-semibold">出荷済数</th>
                        <th class="px-4 py-3 text-right font-semibold">打切数</th>
                        <th class="px-4 py-3 text-right font-semibold">未引当</th>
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
                        @php
                            $isNote = $detail->detail_type === DetailType::Note;
                            $isProduct = $detail->detail_type === DetailType::Product;
                            $unallocated = $isProduct ? $detail->unallocatedQuantity() : '0';
                        @endphp
                        <tr class="border-b border-[#eef0f3] whitespace-nowrap last:border-0">
                            <td class="px-4 py-3">{{ $detail->line_no }}</td>
                            {{-- 区分は商品・値引き・備考とも同じ灰色の文字で出す。商品以外の行は区分名で見分けられる（共通ルール S3）。 --}}
                            <td class="px-4 py-3"><span class="text-[#8a90a0]">{{ $detail->detail_type->label() }}</span></td>
                            <td class="px-4 py-3 font-mono">{{ $detail->product?->code ?? '' }}</td>
                            <td class="min-w-[160px] px-4 py-3 whitespace-normal">{{ $detail->product_name }}</td>
                            <td class="px-4 py-3">{{ $isProduct ? ($detail->warehouse?->name ?? '—') : '—' }}</td>
                            <td class="px-4 py-3 text-right">{{ $isNote ? '' : \App\Support\Decimal::formatQuantity((string) $detail->quantity) }}</td>
                            @if ($isProduct)
                                <td class="px-4 py-3 text-right">{{ \App\Support\Decimal::formatQuantity((string) $detail->allocated_quantity) }}</td>
                                <td class="px-4 py-3 text-right">{{ \App\Support\Decimal::formatQuantity($detail->instructedQuantity()) }}</td>
                                <td class="px-4 py-3 text-right">{{ \App\Support\Decimal::formatQuantity((string) $detail->shipped_quantity) }}</td>
                                <td class="px-4 py-3 text-right">{{ \App\Support\Decimal::formatQuantity((string) $detail->closed_quantity) }}</td>
                                {{-- 未引当が残る行は amber の文字（design_order.html「受注詳細」）。 --}}
                                <td @class(['px-4 py-3 text-right', 'font-semibold text-[#b45309]' => bccomp($unallocated, '0', 2) > 0])>{{ \App\Support\Decimal::formatQuantity($unallocated) }}</td>
                            @else
                                @for ($i = 0; $i < 5; $i++)
                                    <td class="px-4 py-3 text-right text-[#8a90a0]">—</td>
                                @endfor
                            @endif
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

    {{-- 004b：引当の内訳（区分1の行ごとの引当の行＝ロットごと。design_order.html「受注詳細」）。引当が無ければ出さない。 --}}
    @php
        $allocationRows = $order->productDetails()->flatMap(fn ($detail) => $detail->allocations->map(fn ($allocation) => [$detail, $allocation]));
        $canAllocate = auth()->user()->can(PermissionCode::AllocationExecute->value);
    @endphp
    @if ($allocationRows->isNotEmpty())
        <div class="mb-4 overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
            <div class="border-b border-[#c0c4cc] px-[26px] py-4">
                <p class="text-[15px] font-bold">引当の内訳</p>
                <p class="mt-1 text-xs text-[#8a90a0]">ロットは賞味期限の近い順に引き当てています。外せるのは出荷指示を出していない分だけです（指示中の分は、出荷指示を取り消してから外します）。</p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-sm">
                    <thead>
                        <tr class="border-b border-[#c0c4cc] text-left whitespace-nowrap text-[#565d6b]">
                            <th class="px-4 py-3 font-semibold">行</th>
                            <th class="px-4 py-3 font-semibold">商品</th>
                            <th class="px-4 py-3 font-semibold">倉庫</th>
                            <th class="px-4 py-3 font-semibold">ロット</th>
                            <th class="px-4 py-3 font-semibold">賞味期限</th>
                            <th class="px-4 py-3 text-right font-semibold">引当数</th>
                            <th class="px-4 py-3 text-right font-semibold">指示中</th>
                            <th class="px-4 py-3 font-semibold">在庫</th>
                            <th class="px-4 py-3 font-semibold">操作</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($allocationRows as [$detail, $allocation])
                            @php
                                $inventory = $allocation->inventory;
                                $lot = $inventory?->lot;
                                // 行の「解除」は、受注明細の最初の引当の行にだけ出す（その明細の指示していない引当をすべて外す）。
                                $firstOfDetail = $detail->allocations->first()?->is($allocation);
                            @endphp
                            <tr class="border-b border-[#eef0f3] whitespace-nowrap last:border-0">
                                <td class="px-4 py-3">{{ $detail->line_no }}</td>
                                <td class="px-4 py-3">{{ $detail->product_name }}</td>
                                <td class="px-4 py-3">{{ $inventory?->warehouse?->name }}</td>
                                <td class="px-4 py-3 font-mono">
                                    @if ($lot !== null)
                                        @can(PermissionCode::InventoryView->value)
                                            <a href="{{ route('lots.show', $lot) }}" class="text-[#2563eb] hover:underline">{{ $lot->lot_no }}</a>
                                        @else
                                            {{ $lot->lot_no }}
                                        @endcan
                                    @else
                                        <span class="text-[#8a90a0]">—</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex items-center gap-2">
                                        <span>{{ $lot?->expiry_date?->format('Y/m/d') ?? '—' }}</span>
                                        <x-lot-expiry-badge :lot="$lot" />
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-right">{{ \App\Support\Decimal::formatQuantity((string) $allocation->quantity) }}</td>
                                <td class="px-4 py-3 text-right">{{ \App\Support\Decimal::formatQuantity((string) $allocation->instructed_quantity) }}</td>
                                <td class="px-4 py-3">
                                    @can(PermissionCode::InventoryView->value)
                                        <a href="{{ route('inventories.show', $inventory) }}" class="text-[#2563eb] hover:underline">在庫詳細</a>
                                    @endcan
                                </td>
                                <td class="px-4 py-3">
                                    @if ($canAllocate && $order->status === OrderStatus::Confirmed && $firstOfDetail && bccomp($detail->releasableQuantity(), '0', 2) > 0)
                                        <button type="button"
                                            onclick="if (confirm(@js('行 '.$detail->line_no.'（'.$detail->product_name.'）の引当を外します。よろしいですか？'))) { const form = document.getElementById('order-allocation-release-form'); form.querySelector('[name=order_detail_id]').value = '{{ $detail->id }}'; form.submit(); }"
                                            class="inline-flex h-9 items-center justify-center rounded-md bg-[#565d6b] px-3 text-[13px] font-semibold text-white">解除</button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    {{-- 004b：この受注の出荷（新しい順。取り消した出荷指示は出さない）。無ければカードを出さない。 --}}
    @if ($order->shipments->isNotEmpty())
        <div class="mb-4 overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
            <div class="border-b border-[#c0c4cc] px-[26px] py-4">
                <p class="text-[15px] font-bold">出荷</p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-sm">
                    <thead>
                        <tr class="border-b border-[#c0c4cc] text-left whitespace-nowrap text-[#565d6b]">
                            <th class="px-4 py-3 font-semibold">出荷番号</th>
                            <th class="px-4 py-3 font-semibold">状態</th>
                            <th class="px-4 py-3 font-semibold">倉庫</th>
                            <th class="px-4 py-3 font-semibold">出荷予定日</th>
                            <th class="px-4 py-3 font-semibold">出荷日</th>
                            <th class="px-4 py-3 text-right font-semibold">明細</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($order->shipments as $shipment)
                            <tr class="border-b border-[#eef0f3] whitespace-nowrap last:border-0">
                                <td class="px-4 py-3 font-mono">
                                    @can(PermissionCode::ShipmentView->value)
                                        <a href="{{ route('shipments.show', $shipment) }}" class="text-[#2563eb] hover:underline">{{ $shipment->shipment_no }}</a>
                                    @else
                                        {{ $shipment->shipment_no }}
                                    @endcan
                                </td>
                                <td class="px-4 py-3"><x-shipment-status-badge :status="$shipment->status" /></td>
                                <td class="px-4 py-3">{{ $shipment->warehouse?->name }}</td>
                                <td class="px-4 py-3">{{ $shipment->planned_shipment_date?->format('Y/m/d') }}</td>
                                <td class="px-4 py-3">{{ $shipment->shipment_date?->format('Y/m/d') ?? '—' }}</td>
                                <td class="px-4 py-3 text-right">{{ $shipment->details->count() }} 行</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    {{-- 004b：この受注の出荷に対する返品（無ければ出さない）。 --}}
    @if ($order->returnSlips->isNotEmpty())
        <div class="mb-4 overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
            <div class="border-b border-[#c0c4cc] px-[26px] py-4">
                <p class="text-[15px] font-bold">返品</p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-sm">
                    <thead>
                        <tr class="border-b border-[#c0c4cc] text-left whitespace-nowrap text-[#565d6b]">
                            <th class="px-4 py-3 font-semibold">返品番号</th>
                            <th class="px-4 py-3 font-semibold">返品日</th>
                            <th class="px-4 py-3 font-semibold">元の出荷番号</th>
                            <th class="px-4 py-3 font-semibold">状態</th>
                            <th class="px-4 py-3 font-semibold">理由</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($order->returnSlips as $return)
                            <tr class="border-b border-[#eef0f3] whitespace-nowrap last:border-0">
                                <td class="px-4 py-3 font-mono">
                                    @can(PermissionCode::ReturnView->value)
                                        <a href="{{ route('returns.show', $return) }}" class="text-[#2563eb] hover:underline">{{ $return->return_no }}</a>
                                    @else
                                        {{ $return->return_no }}
                                    @endcan
                                </td>
                                <td class="px-4 py-3">{{ $return->return_date?->format('Y/m/d') }}</td>
                                <td class="px-4 py-3 font-mono">{{ $return->shipment?->shipment_no }}</td>
                                <td class="px-4 py-3"><x-inventory-document-status-badge :status="$return->status" /></td>
                                <td class="px-4 py-3">{{ $return->reason?->label() }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    {{-- 004b：打ち切りの履歴（無ければ出さない）。 --}}
    @if ($order->detailClosings->isNotEmpty())
        <div class="mb-4 overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
            <div class="border-b border-[#c0c4cc] px-[26px] py-4">
                <p class="text-[15px] font-bold">打ち切りの履歴</p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-sm">
                    <thead>
                        <tr class="border-b border-[#c0c4cc] text-left whitespace-nowrap text-[#565d6b]">
                            <th class="px-4 py-3 font-semibold">打ち切った日時</th>
                            <th class="px-4 py-3 font-semibold">行</th>
                            <th class="px-4 py-3 font-semibold">商品</th>
                            <th class="px-4 py-3 text-right font-semibold">数</th>
                            <th class="px-4 py-3 font-semibold">理由</th>
                            <th class="px-4 py-3 font-semibold">打ち切った人</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($order->detailClosings as $closing)
                            <tr class="border-b border-[#eef0f3] last:border-0">
                                <td class="whitespace-nowrap px-4 py-3">{{ $closing->closed_at?->format('Y/m/d H:i') }}</td>
                                <td class="px-4 py-3">{{ $closing->orderDetail?->line_no }}</td>
                                <td class="px-4 py-3">{{ $closing->orderDetail?->product_name }}</td>
                                <td class="px-4 py-3 text-right">{{ \App\Support\Decimal::formatQuantity((string) $closing->quantity) }}</td>
                                <td class="px-4 py-3">{{ $closing->reason }}</td>
                                <td class="whitespace-nowrap px-4 py-3">{{ $closing->closedBy?->name ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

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

                @if ($order->status === OrderStatus::Confirmed && ! $shipmentStarted)
                    <button type="button" onclick="document.getElementById('order-draft-form').requestSubmit()"
                        class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">作成中へ戻す</button>
                @endif

                @if ($order->isEditable())
                    <a href="{{ route('orders.edit', $order) }}" class="inline-flex h-9 items-center justify-center rounded-md bg-[#16a34a] px-4 text-sm font-semibold text-white">編集</a>
                @endif

                @if (in_array($order->status, [OrderStatus::Draft, OrderStatus::Confirmed], true) && ! $shipmentStarted)
                    <button type="button" onclick="document.getElementById('order-cancel-form').requestSubmit()"
                        class="inline-flex h-9 items-center justify-center rounded-md bg-[#565d6b] px-4 text-sm font-semibold text-white">キャンセル</button>
                @endif
            @endcan

            {{-- 004b：在庫引当（青）・引当解除（グレー塗り）。受注確定の受注だけ（完了・キャンセルは出さない。design_order.html）。 --}}
            @if ($canAllocate && $order->status === OrderStatus::Confirmed)
                @if ($order->hasUnallocatedLines())
                    <button type="button" onclick="document.getElementById('order-allocation-form').requestSubmit()"
                        class="inline-flex h-9 items-center justify-center rounded-md bg-[#2563eb] px-4 text-sm font-semibold text-white">在庫引当</button>
                @endif
                @if ($order->detailsWithReleasableAllocation()->isNotEmpty())
                    <button type="button" onclick="document.getElementById('order-allocation-release-all-form').requestSubmit()"
                        class="inline-flex h-9 items-center justify-center rounded-md bg-[#565d6b] px-4 text-sm font-semibold text-white">引当解除</button>
                @endif
            @endif

            {{-- 004b：＋ 出荷指示（オレンジ）。指示していない引当のある倉庫が2つ以上なら倉庫ごとにボタンを出す（1出荷＝1受注×1倉庫）。 --}}
            @if ($order->status === OrderStatus::Confirmed && auth()->user()->can(PermissionCode::ShipmentInstruct->value))
                @foreach ($instructableWarehouses as $warehouse)
                    <a href="{{ route('orders.shipments.create', [$order, 'warehouse_id' => $warehouse->id]) }}"
                        class="inline-flex h-9 items-center justify-center gap-1.5 rounded-md bg-[#ea580c] px-4 text-sm font-semibold text-white">＋ 出荷指示{{ $instructableWarehouses->count() > 1 ? '（'.$warehouse->name.'）' : '' }}</a>
                @endforeach
            @endif

            {{-- 004b：打ち切り（グレー塗り。画面遷移）。出荷が始まった受注確定の受注で、受注残のある行があるとき（始まる前はキャンセル）。 --}}
            @if ($closable && auth()->user()->can(PermissionCode::OrderUpdate->value))
                <a href="{{ route('orders.closing.create', $order) }}" class="inline-flex h-9 items-center justify-center rounded-md bg-[#565d6b] px-4 text-sm font-semibold text-white">打ち切り</a>
            @endif
            <a href="{{ route('orders.index') }}" class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">一覧に戻る</a>
        </div>
        @can(PermissionCode::OrderDelete->value)
            @if ($order->isDeletable())
                <button type="button" onclick="document.getElementById('order-delete-form').requestSubmit()"
                    class="inline-flex h-9 items-center justify-center rounded-md bg-[#111111] px-4 text-sm font-semibold text-white">削除</button>
            @endif
        @endcan
    </div>

    {{-- 案内する操作（作成中へ戻す・キャンセル・打ち切り）はどれも受注の更新の権限が要るため、その権限を持つ人にだけ出す
         （004b design_order.html「権限の無い操作は案内しない」）。 --}}
    @can(PermissionCode::OrderUpdate->value)
        @if ($order->status === OrderStatus::Confirmed && $shipmentStarted)
            {{-- 出荷が始まった受注は作成中へ戻す・キャンセルを出さず、打ち切りを案内する（004b design_order.html）。 --}}
            <p class="mt-3 text-xs text-[#8a90a0]">出荷が始まっているため、作成中へ戻す・キャンセルはできません。残りを出さない場合は打ち切りを使ってください。</p>
        @elseif ($order->status === OrderStatus::Confirmed)
            <p class="mt-3 text-xs text-[#8a90a0]">内容を変更するには「作成中へ戻す」を実行してください（確定のまま編集できる設計にしていません）。</p>
        @endif
    @endcan

    {{-- ステータス変更はすべて同じ経路（PATCH .../status）へ送る。遷移先だけを変える。
         引当があれば、作成中へ戻す・キャンセルの確認の文に外す引当を足す（004b design_order.html）。 --}}
    @php
        $releaseNote = $allocatedTotals['lines'] === 0 ? '' : '引当 '.$allocatedTotals['lines'].' 行（合計 '.\App\Support\Decimal::formatQuantity($allocatedTotals['total']).'）を外して在庫に戻します。';
    @endphp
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
                onsubmit="return confirm(@js('この受注を作成中へ戻します。'.$releaseNote.'よろしいですか？'));" class="hidden">
                @csrf
                @method('PATCH')
                <input type="hidden" name="status" value="{{ OrderStatus::Draft->value }}">
                <input type="hidden" name="version" value="{{ $order->version }}">
            </form>
        @endif

        @if (in_array($order->status, [OrderStatus::Draft, OrderStatus::Confirmed], true))
            <form id="order-cancel-form" method="POST" action="{{ route('orders.status.update', $order) }}"
                onsubmit="return confirm(@js('この受注をキャンセルします。'.$releaseNote.'キャンセルは元に戻せません。よろしいですか？'));" class="hidden">
                @csrf
                @method('PATCH')
                <input type="hidden" name="status" value="{{ OrderStatus::Cancelled->value }}">
                <input type="hidden" name="version" value="{{ $order->version }}">
            </form>
        @endif
    @endcan

    @if ($canAllocate && $order->status === OrderStatus::Confirmed)
        <form id="order-allocation-form" method="POST" action="{{ route('orders.allocation.store', $order) }}"
            onsubmit="return confirm('この受注の未引当の分を、出荷倉庫の在庫から引き当てます。よろしいですか？');" class="hidden">
            @csrf
            <input type="hidden" name="version" value="{{ $order->version }}">
        </form>
        <form id="order-allocation-release-all-form" method="POST" action="{{ route('orders.allocation.release', $order) }}"
            onsubmit="return confirm(@js('この受注の引当（出荷指示を出していない分 '.$releasableTotals['lines'].' 行・合計 '.\App\Support\Decimal::formatQuantity($releasableTotals['total']).'）を外して在庫に戻します。よろしいですか？'));" class="hidden">
            @csrf
            <input type="hidden" name="version" value="{{ $order->version }}">
        </form>
        {{-- 行ごとの「解除」。押した行の受注明細IDを入れて送る（確認はボタンの onclick で出す）。 --}}
        <form id="order-allocation-release-form" method="POST" action="{{ route('orders.allocation.release', $order) }}" class="hidden">
            @csrf
            <input type="hidden" name="version" value="{{ $order->version }}">
            <input type="hidden" name="order_detail_id" value="">
        </form>
    @endif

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
