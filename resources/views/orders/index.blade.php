<x-app-layout title="受注一覧">

    <div class="mb-6">
        <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">販売管理 ／ 受注</p>
        <h1 class="text-[22px] font-bold tracking-tight">受注一覧</h1>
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

    {{-- 検索条件はすべて任意入力。入力されたものだけを絞り込みに使う（共通ルール S8）。 --}}
    <x-search-panel :action="route('orders.index')" :cols="3">
        <x-search-text name="order_no" label="受注番号" placeholder="例：SO202609（前方一致）" />
        {{-- 得意先はコード・名称の一部で絞り込んで選ぶ。削除済み・無効化された得意先には印が付く。 --}}
        <x-search-combobox name="customer_id" label="得意先" :items="$customerOptions" />
        <x-search-select name="staff_id" label="担当者" :options="$staffOptions" />
        <x-search-date-range name="order_date" label="受注日" class="col-span-2" />
        <x-search-checkbox-group name="credit_exceeded" :options="['1' => '与信超過のみ']" label="抽出" />
        {{-- 納期で「今週納期の受注」を探す用途。 --}}
        <x-search-date-range name="delivery_date" label="納期" class="col-span-2" />
        {{-- 004b：出荷倉庫（その倉庫を出荷倉庫に持つ区分1の行がある受注）・引当状況・出荷状況。どれも未選択なら絞り込まない。 --}}
        <x-search-select name="warehouse_id" label="出荷倉庫" :options="$warehouseOptions" />
        <x-search-checkbox-group name="status[]" label="ステータス"
            :options="\App\Enums\OrderStatus::options()" :default="$defaultStatuses" class="col-span-3" />
        <x-search-checkbox-group name="allocation_status[]" label="引当状況"
            :options="\App\Enums\OrderAllocationStatus::options()" />
        <x-search-checkbox-group name="shipment_status[]" label="出荷状況"
            :options="\App\Enums\OrderShipmentStatus::options()" class="col-span-2" />
    </x-search-panel>

    <div class="overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#c0c4cc] px-5 py-3.5">
            @can(\App\Enums\PermissionCode::OrderCreate->value)
                <a href="{{ route('orders.create') }}" class="inline-flex h-9 items-center justify-center gap-1.5 rounded-md bg-[#ea580c] px-4 text-sm font-semibold text-white">＋ 新規作成</a>
            @else
                <span></span>
            @endcan
            <x-list-pager :paginator="$orders" />
        </div>
        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-sm">
                <thead>
                    <tr class="border-b border-[#c0c4cc] text-left text-[#565d6b]">
                        <th class="px-5 py-3 font-semibold">操作</th>
                        <th class="px-5 py-3 font-semibold">受注番号</th>
                        <th class="px-5 py-3 font-semibold">受注日</th>
                        <th class="px-5 py-3 font-semibold">納期</th>
                        <th class="px-5 py-3 font-semibold">得意先名</th>
                        <th class="px-5 py-3 text-right font-semibold">税込合計金額</th>
                        <th class="px-5 py-3 font-semibold">ステータス</th>
                        <th class="px-5 py-3 font-semibold">引当</th>
                        <th class="px-5 py-3 font-semibold">出荷</th>
                        <th class="px-5 py-3 font-semibold">担当者</th>
                        <th class="px-5 py-3 font-semibold">与信超過</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($orders as $order)
                        <tr class="border-b border-[#eef0f3] bg-white last:border-0">
                            <td class="px-5 py-3">
                                <a href="{{ route('orders.show', $order) }}" class="inline-flex h-9 items-center justify-center rounded-md bg-[#565d6b] px-3 text-[13px] font-semibold text-white">詳細</a>
                            </td>
                            <td class="px-5 py-3 font-mono">{{ $order->order_no }}</td>
                            <td class="px-5 py-3">{{ $order->order_date?->format('Y/m/d') }}</td>
                            <td class="px-5 py-3">{{ $order->delivery_date?->format('Y/m/d') }}</td>
                            <td class="px-5 py-3">{{ $order->customer?->name ?? '—' }}</td>
                            {{-- 保存された値をそのまま表示する（明細を集計し直さない）。 --}}
                            <td class="px-5 py-3 text-right">{{ number_format((float) $order->total_amount) }} 円</td>
                            <td class="px-5 py-3">
                                <x-order-status-badge :status="$order->status" />
                            </td>
                            {{-- 引当状況は受注確定のとき、出荷状況は受注確定・完了のときだけバッジ。それ以外は「—」（004b design_order.html）。 --}}
                            <td class="px-5 py-3"><x-order-progress-badge :order="$order" kind="allocation" /></td>
                            <td class="px-5 py-3"><x-order-progress-badge :order="$order" kind="shipment" /></td>
                            <td class="px-5 py-3">{{ $order->staff?->name ?? '—' }}</td>
                            {{-- 与信超過額が記録されている行に警告バッジを出す（D8）。 --}}
                            <td class="px-5 py-3">
                                @if ($order->hasCreditExceeded())
                                    <span class="inline-flex h-7 items-center rounded-full bg-[#b45309]/10 px-2.5 text-xs font-semibold text-[#b45309]">超過 {{ \App\Support\Decimal::formatAmount($order->credit_exceeded_amount) }} 円</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="11" class="px-5 py-6 text-center text-sm text-[#8a90a0]">該当する受注がありません。</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($orders->hasPages())
            <div class="border-t border-[#c0c4cc] px-5 py-3.5">
                <x-list-pager :paginator="$orders" />
            </div>
        @endif
    </div>
</x-app-layout>
