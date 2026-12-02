@php
    $summary = $log->result_summary ?? [];
    $resultLabels = ['allocated' => '全部引当', 'partial' => '一部引当', 'none' => '引き当てられなかった', 'error' => 'エラー'];
    $resultTones = ['allocated' => 'teal', 'partial' => 'warning', 'none' => 'muted', 'error' => 'danger'];
@endphp

<x-app-layout title="一括引当の実行結果">

    <a href="{{ route('allocation-batches.index') }}" class="mb-3 inline-block text-sm text-[#565d6b] hover:underline">&larr; 一括引当に戻る</a>

    <div class="mb-4 flex items-center justify-between">
        <div>
            <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">出荷 ／ 一括引当</p>
            <h1 class="text-[22px] font-bold tracking-tight">一括引当の実行結果</h1>
        </div>
        <x-batch-status-badge :status="$log->status" />
    </div>

    @if (session('status'))
        <x-alert>{{ session('status') }}</x-alert>
    @endif

    @if (session('error'))
        <x-alert tone="error">{{ session('error') }}</x-alert>
    @endif

    {{-- エラーの件数の帯は、実行の直後（store から戻り、完了の知らせ status があるとき）だけ出す（design_allocation_batch.html
         「操作と処理」の完了後の表示）。実行履歴の「詳細」から開いたときは出さない（エラーの受注は下の結果の表で分かる）。 --}}
    @if (session('status') && $log->error_count > 0)
        <x-alert tone="error">エラーになった受注が {{ $log->error_count }} 件あります。下の「受注ごとの結果」で理由を確かめてください（ほかの受注の引当は行われています）。</x-alert>
    @endif

    <div class="mb-4 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
        <p class="mb-4 text-[15px] font-bold">実行</p>
        <div class="mb-4 grid grid-cols-4 gap-4">
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">開始日時・終了日時</p>
                <p class="text-sm">{{ $log->started_at?->format('Y/m/d H:i') }} 〜 {{ $log->finished_at?->format('Y/m/d H:i') ?? '—' }}</p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">実行者</p>
                <p class="text-sm">{{ $log->executedBy?->name ?? '—' }}</p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">条件</p>
                <p class="text-sm">{{ $log->conditionsLabel($warehouseNames) }}</p>
            </div>
            <div>
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">対象・正常・エラー</p>
                <p class="text-sm">{{ $log->total_count }}・{{ $log->success_count }}・<span @class(['font-semibold text-[#b91c1c]' => $log->error_count > 0])>{{ $log->error_count }}</span></p>
            </div>
        </div>
        <div>
            <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">内訳</p>
            <p class="text-sm">全部引当 {{ $summary['allocated'] ?? 0 }}・一部引当 {{ $summary['partial'] ?? 0 }}・引き当てられなかった {{ $summary['none'] ?? 0 }}</p>
        </div>
        @if ($log->error_message)
            <div class="mt-4">
                <p class="mb-1.5 text-[13px] font-semibold text-[#565d6b]">エラーの内容</p>
                <p class="text-sm whitespace-pre-line text-[#b91c1c]">{{ $log->error_message }}</p>
            </div>
        @endif
    </div>

    <div class="overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
        <div class="border-b border-[#c0c4cc] px-[26px] py-4">
            <p class="text-[15px] font-bold">受注ごとの結果</p>
            <p class="mt-1 text-xs text-[#8a90a0]">処理した順（納期の早い順）です。途中で対象外になった受注（作成中へ戻された・引き当て済みになった）は出しません。</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-sm">
                <thead>
                    <tr class="border-b border-[#c0c4cc] text-left whitespace-nowrap text-[#565d6b]">
                        <th class="px-4 py-3 font-semibold">受注番号</th>
                        <th class="px-4 py-3 font-semibold">得意先</th>
                        <th class="px-4 py-3 font-semibold">納期</th>
                        <th class="px-4 py-3 font-semibold">結果</th>
                        <th class="px-4 py-3 text-right font-semibold">引き当てた行</th>
                        <th class="px-4 py-3 text-right font-semibold">引き当てた数</th>
                        <th class="px-4 py-3 font-semibold">メッセージ</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($summary['orders'] ?? [] as $entry)
                        <tr class="border-b border-[#eef0f3] last:border-0">
                            <td class="whitespace-nowrap px-4 py-3 font-mono">
                                @can(\App\Enums\PermissionCode::OrderView->value)
                                    <a href="{{ route('orders.show', $entry['order_id']) }}" class="text-[#2563eb] hover:underline">{{ $entry['order_no'] }}</a>
                                @else
                                    {{ $entry['order_no'] }}
                                @endcan
                            </td>
                            <td class="px-4 py-3">{{ $entry['customer_name'] ?? '—' }}</td>
                            <td class="whitespace-nowrap px-4 py-3">{{ $entry['delivery_date'] ?? '—' }}</td>
                            <td class="whitespace-nowrap px-4 py-3"><x-badge :tone="$resultTones[$entry['result']] ?? 'neutral'">{{ $resultLabels[$entry['result']] ?? $entry['result'] }}</x-badge></td>
                            <td class="px-4 py-3 text-right">{{ $entry['lines'] }}</td>
                            <td class="px-4 py-3 text-right">{{ \App\Support\Decimal::formatQuantity((string) $entry['quantity']) }}</td>
                            <td @class(['px-4 py-3', 'text-[#b91c1c]' => $entry['result'] === 'error'])>{{ $entry['message'] ?? '' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-6 text-center text-sm text-[#8a90a0]">結果はありません。</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-app-layout>
