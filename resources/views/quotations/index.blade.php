<x-app-layout title="見積一覧">

    <div class="mb-6">
        <p class="mb-1 font-mono text-[13px] tracking-wide text-[#8a90a0]">販売管理 ／ 見積</p>
        <h1 class="text-[22px] font-bold tracking-tight">見積一覧</h1>
    </div>

    @if (session('status'))
        <x-alert>{{ session('status') }}</x-alert>
    @endif

    @if (session('error'))
        <x-alert tone="error">{{ session('error') }}</x-alert>
    @endif

    {{-- 検索条件はすべて任意入力。入力されたものだけを絞り込みに使う（共通ルール S8）。 --}}
    <x-search-panel :action="route('quotations.index')" :cols="3">
        <x-search-text name="quotation_no" label="見積番号" placeholder="例：Q202609（前方一致）" />
        {{-- 得意先はコード・名称の一部で絞り込んで選ぶ。削除済み・無効化された得意先には印が付く。 --}}
        <x-search-combobox name="customer_id" label="得意先" :items="$customerOptions" />
        <x-search-select name="staff_id" label="担当者" :options="$staffOptions" />
        <x-search-date-range name="quotation_date" label="見積日" class="col-span-2" />
        <x-search-checkbox-group name="expired" :options="['1' => '有効期限切れのみ']" label="抽出" />
        <x-search-checkbox-group name="status[]" label="ステータス"
            :options="\App\Enums\QuotationStatus::options()" :default="$defaultStatuses" class="col-span-3" />
    </x-search-panel>

    <div class="overflow-hidden rounded-[10px] border border-[#c0c4cc] bg-white">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#c0c4cc] px-5 py-3.5">
            @can(\App\Enums\PermissionCode::QuotationCreate->value)
                <a href="{{ route('quotations.create') }}" class="inline-flex h-9 items-center justify-center gap-1.5 rounded-md bg-[#ea580c] px-4 text-sm font-semibold text-white">＋ 新規作成</a>
            @else
                <span></span>
            @endcan
            <x-list-pager :paginator="$quotations" />
        </div>
        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-sm">
                <thead>
                    <tr class="border-b border-[#c0c4cc] text-left text-[#565d6b]">
                        <th class="px-5 py-3 font-semibold">操作</th>
                        <th class="px-5 py-3 font-semibold">見積番号</th>
                        <th class="px-5 py-3 font-semibold">見積日</th>
                        <th class="px-5 py-3 font-semibold">得意先名</th>
                        <th class="px-5 py-3 text-right font-semibold">税込合計金額</th>
                        <th class="px-5 py-3 font-semibold">ステータス</th>
                        <th class="px-5 py-3 font-semibold">有効期限</th>
                        <th class="px-5 py-3 font-semibold">担当者</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($quotations as $quotation)
                        <tr class="border-b border-[#eef0f3] bg-white last:border-0">
                            <td class="px-5 py-3">
                                <a href="{{ route('quotations.show', $quotation) }}" class="inline-flex h-9 items-center justify-center rounded-md bg-[#565d6b] px-3 text-[13px] font-semibold text-white">詳細</a>
                            </td>
                            <td class="px-5 py-3 font-mono">{{ $quotation->quotation_no }}</td>
                            <td class="px-5 py-3">{{ $quotation->quotation_date?->format('Y/m/d') }}</td>
                            <td class="px-5 py-3">{{ $quotation->customer?->name ?? '—' }}</td>
                            {{-- 保存された値をそのまま表示する（明細を集計し直さない）。 --}}
                            <td class="px-5 py-3 text-right">{{ number_format((float) $quotation->total_amount) }} 円</td>
                            <td class="px-5 py-3">
                                <x-quotation-status-badge :status="$quotation->status" />
                            </td>
                            {{-- 本日より前の有効期限は警告色で示す。 --}}
                            <td class="px-5 py-3 {{ $quotation->isExpired() ? 'font-semibold text-[#b45309]' : '' }}">{{ $quotation->valid_until?->format('Y/m/d') }}</td>
                            <td class="px-5 py-3">{{ $quotation->staff?->name ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-5 py-6 text-center text-sm text-[#8a90a0]">該当する見積がありません。</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($quotations->hasPages())
            <div class="border-t border-[#c0c4cc] px-5 py-3.5">
                <x-list-pager :paginator="$quotations" />
            </div>
        @endif
    </div>
</x-app-layout>
