<?php

namespace App\Http\Controllers;

use App\Enums\BatchExecutionStatus;
use App\Enums\BatchName;
use App\Enums\PermissionCode;
use App\Exceptions\FulfillmentException;
use App\Http\Requests\AllocationBatch\RunAllocationBatchRequest;
use App\Models\BatchExecutionLog;
use App\Models\Warehouse;
use App\Services\Fulfillment\AllocationBatchRunner;
use App\Support\ListPage;
use App\Support\OptionLabel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * 一括引当（実行・実行履歴・実行結果の詳細。004b design_allocation_batch.html）。
 *
 * 処理の本体は AllocationBatchRunner（005 でコマンドから呼ぶため）。ここは条件と実行者を渡して呼び、結果の画面を出すだけ。
 * 画面のボタンで同期に実行する（1回の HTTP リクエストの中。design.html S10）。
 */
class AllocationBatchController extends Controller
{
    public function __construct(private readonly AllocationBatchRunner $runner) {}

    public function index(Request $request): View|RedirectResponse
    {
        Gate::authorize(PermissionCode::AllocationBatch->value);

        $deliveryDateTo = $this->dateOrNull($request->query('delivery_date_to'));
        $warehouseId = $request->filled('warehouse_id') ? (int) $request->query('warehouse_id') : null;

        $logs = BatchExecutionLog::query()
            ->where('batch_name', BatchName::Allocation->value)
            ->with('executedBy')
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        if ($redirect = ListPage::redirectIfBeyondLast($logs, $request)) {
            return $redirect;
        }

        $warehouses = Warehouse::query()->shippable()->orderBy('code')->get();

        return view('allocation-batches.index', [
            'logs' => $logs,
            'counts' => $this->runner->countTargets($deliveryDateTo, $warehouseId),
            'running' => $this->runner->runningLog(),
            'warehouseOptions' => $warehouses->mapWithKeys(fn (Warehouse $warehouse) => [$warehouse->id => OptionLabel::of($warehouse)])->all(),
            'warehouseNames' => Warehouse::withTrashed()->pluck('name', 'id')->all(),
        ]);
    }

    public function store(RunAllocationBatchRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $warehouseId = isset($data['warehouse_id']) ? (int) $data['warehouse_id'] : null;

        try {
            $log = $this->runner->run($data['delivery_date_to'] ?? null, $warehouseId, Auth::user());
        } catch (FulfillmentException $exception) {
            return redirect()->route('allocation-batches.index', array_filter([
                'delivery_date_to' => $data['delivery_date_to'] ?? null,
                'warehouse_id' => $warehouseId,
            ]))->with('error', $exception->getMessage());
        }

        // 処理そのものが止まった（異常終了）なら赤で出す。それまでの受注の引当は受注ごとにコミット済みで残っている。
        if ($log->status === BatchExecutionStatus::Failed) {
            return redirect()->route('allocation-batches.show', $log)->with('error', sprintf(
                '一括引当が途中で止まりました（%s）。それまでに引き当てた受注はそのまま残っています。結果は実行履歴で確かめてください。',
                $log->error_message
            ));
        }

        $summary = $log->result_summary ?? [];
        $message = sprintf(
            '一括引当が終わりました：全部引当 %d 件・一部引当 %d 件・引き当てられなかった %d 件・エラー %d 件。',
            $summary['allocated'] ?? 0,
            $summary['partial'] ?? 0,
            $summary['none'] ?? 0,
            $log->error_count
        );

        return redirect()->route('allocation-batches.show', $log)->with('status', $message);
    }

    public function show(BatchExecutionLog $log): View
    {
        Gate::authorize(PermissionCode::AllocationBatch->value);

        abort_unless($log->batch_name === BatchName::Allocation, 404);

        $log->load('executedBy');

        return view('allocation-batches.show', [
            'log' => $log,
            'warehouseNames' => Warehouse::withTrashed()->pluck('name', 'id')->all(),
        ]);
    }

    private function dateOrNull(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? $value : null;
    }
}
