<x-app-layout title="一括引当">

    <div class="mb-6">
        <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">出荷 ／ 一括引当</p>
        <h1 class="text-[22px] font-bold tracking-tight">一括引当</h1>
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

    {{-- 実行の条件（004b design_allocation_batch.html）。「件数を見る」は同じ画面を条件付きで開き直す（データは変えない）。 --}}
    <div class="mb-6 rounded-[10px] border border-[#c0c4cc] bg-white px-[26px] py-6">
        <p class="mb-1 text-[15px] font-bold">実行の条件</p>
        <p class="mb-4 text-xs text-[#8a90a0]">受注確定で未引当の分が残っている受注を、納期の早い順（同じ納期は受注日・受注番号の順）に、行の出荷倉庫の在庫から引き当てます。足りない分は未引当のまま残ります。</p>

        <p class="mb-4 text-sm">今の条件の対象：受注 <span class="font-semibold">{{ $counts['orders'] }}</span> 件・行 <span class="font-semibold">{{ $counts['lines'] }}</span> 行</p>

        @if ($running !== null)
            <x-alert tone="warning">{{ $running->executedBy?->name ?? '別の利用者' }} が {{ $running->started_at->format('Y/m/d H:i') }} から実行中です。</x-alert>
        @endif

        <form id="allocation-batch-form" method="POST" action="{{ route('allocation-batches.store') }}"
            onsubmit="return confirm(@js('条件に合う受注を、納期の早い順に引き当てます（受注 '.$counts['orders'].' 件）。よろしいですか？'));">
            @csrf
            <div class="mb-4 grid grid-cols-3 gap-4">
                <div>
                    <label for="delivery-date-to" class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">納期（この日まで）</label>
                    <input type="date" id="delivery-date-to" name="delivery_date_to" value="{{ old('delivery_date_to', request('delivery_date_to')) }}"
                        class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                    <p class="mt-1.5 text-xs text-[#8a90a0]">入れると、納期がその日までの受注だけを引き当てます。</p>
                    @error('delivery_date_to')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="warehouse-id" class="mb-1.5 block text-[13px] font-semibold text-[#565d6b]">倉庫</label>
                    <select id="warehouse-id" name="warehouse_id" class="h-9 w-full rounded-md border border-[#c0c4cc] bg-white px-2.5 text-sm">
                        <option value="">すべて</option>
                        @foreach ($warehouseOptions as $id => $label)
                            <option value="{{ $id }}" @selected((string) old('warehouse_id', request('warehouse_id')) === (string) $id)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <p class="mt-1.5 text-xs text-[#8a90a0]">選ぶと、その倉庫を出荷倉庫に持つ行だけを引き当てます。</p>
                    @error('warehouse_id')<p class="mt-1.5 text-xs text-[#b91c1c]">{{ $message }}</p>@enderror
                </div>
            </div>
            <div class="flex gap-2">
                @if ($running === null)
                    <button type="submit" class="inline-flex h-9 items-center justify-center rounded-md bg-[#2563eb] px-4 text-sm font-semibold text-white">一括引当を実行</button>
                @endif
                {{-- 件数を見る：同じ入力を GET で送り、対象の件数を出し直す（データは変えない）。 --}}
                <button type="submit" formaction="{{ route('allocation-batches.index') }}" formmethod="GET" onclick="this.form.onsubmit = null"
                    class="inline-flex h-9 items-center justify-center rounded-md border border-[#c0c4cc] bg-white px-4 text-sm font-semibold text-[#565d6b]">件数を見る</button>
            </div>
        </form>
    </div>

    <div class="overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#c0c4cc] px-5 py-3.5">
            <p class="text-[15px] font-bold">実行履歴</p>
            <x-list-pager :paginator="$logs" />
        </div>
        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-sm">
                <thead>
                    <tr class="border-b border-[#c0c4cc] text-left whitespace-nowrap text-[#565d6b]">
                        <th class="px-5 py-3 font-semibold">操作</th>
                        <th class="px-5 py-3 font-semibold">開始日時</th>
                        <th class="px-5 py-3 font-semibold">終了日時</th>
                        <th class="px-5 py-3 font-semibold">実行者</th>
                        <th class="px-5 py-3 font-semibold">条件</th>
                        <th class="px-5 py-3 text-right font-semibold">対象</th>
                        <th class="px-5 py-3 text-right font-semibold">正常</th>
                        <th class="px-5 py-3 text-right font-semibold">エラー</th>
                        <th class="px-5 py-3 font-semibold">内訳</th>
                        <th class="px-5 py-3 font-semibold">状態</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($logs as $log)
                        @php $summary = $log->result_summary ?? []; @endphp
                        <tr class="border-b border-[#eef0f3] bg-white whitespace-nowrap last:border-0">
                            <td class="px-5 py-3">
                                <a href="{{ route('allocation-batches.show', $log) }}" class="inline-flex h-9 items-center justify-center rounded-md bg-[#565d6b] px-3 text-[13px] font-semibold text-white">詳細</a>
                            </td>
                            <td class="px-5 py-3">{{ $log->started_at?->format('Y/m/d H:i') }}</td>
                            <td class="px-5 py-3">{{ $log->finished_at?->format('Y/m/d H:i') ?? '—' }}</td>
                            <td class="px-5 py-3">{{ $log->executedBy?->name ?? '—' }}</td>
                            <td class="px-5 py-3">{{ $log->conditionsLabel($warehouseNames) }}</td>
                            <td class="px-5 py-3 text-right">{{ $log->total_count }}</td>
                            <td class="px-5 py-3 text-right">{{ $log->success_count }}</td>
                            <td @class(['px-5 py-3 text-right', 'font-semibold text-[#b91c1c]' => $log->error_count > 0])>{{ $log->error_count }}</td>
                            <td class="px-5 py-3">全部引当 {{ $summary['allocated'] ?? 0 }}・一部引当 {{ $summary['partial'] ?? 0 }}・引き当てられなかった {{ $summary['none'] ?? 0 }}</td>
                            <td class="px-5 py-3"><x-batch-status-badge :status="$log->status" /></td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="px-5 py-6 text-center text-sm text-[#8a90a0]">まだ実行していません。</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($logs->hasPages())
            <div class="border-t border-[#c0c4cc] px-5 py-3.5">
                <x-list-pager :paginator="$logs" />
            </div>
        @endif
    </div>
</x-app-layout>
