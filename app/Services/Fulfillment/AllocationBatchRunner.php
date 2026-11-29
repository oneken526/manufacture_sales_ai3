<?php

namespace App\Services\Fulfillment;

use App\Enums\BatchExecutionStatus;
use App\Enums\BatchName;
use App\Enums\DetailType;
use App\Enums\OrderStatus;
use App\Exceptions\FulfillmentException;
use App\Models\BatchExecutionLog;
use App\Models\Company;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\User;
use Carbon\CarbonImmutable;
use App\Exceptions\StockOperationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * 一括引当（004b design.html S10・D1、design_allocation_batch.html「処理の流れ」）。
 *
 * 学習資料（バッチ処理）の形「対象を抜き出す → 1件ずつ処理 → 結果を記録」：
 *   1. 始める：短いトランザクションで会社の行を悲観ロックし、同じ会社・バッチ名「在庫引当」で実行中の記録があれば止める
 *      （実行中のまま60分を過ぎた記録は異常終了にしてから始める）。無ければ実行中の記録を1行作ってコミットする
 *   2. 対象を抜き出す：受注確定で、区分1の行に未引当数がある受注（倉庫・納期の条件）。納期の昇順（空は最後）→ 受注日 → 受注番号
 *   3. 1受注ずつ処理する（受注ごとに1つのトランザクション。受注詳細の在庫引当と同じ OrderAllocator::allocate()）。
 *      ロック後に対象外になった受注は飛ばして数えない。例外が起きた受注はその受注だけ巻き戻し、「エラー」として次へ進む
 *   4. 終える：件数・受注ごとの結果を記録し、正常終了にする（エラーの受注があっても最後まで行えば正常終了）
 * 処理そのものが止まる例外（DB の接続切れなど）は記録を異常終了にする（そこまでの受注の引当は受注ごとにコミット済みで残る）。
 *
 * 処理の本体はここ1つに置き、コントローラーは条件と実行者を渡して呼ぶだけ（005 でコマンド・スケジューラから同じものを呼べるように）。
 * 棚卸中の倉庫でも止めない（S4）。
 */
class AllocationBatchRunner
{
    public function __construct(private readonly OrderAllocator $allocator) {}

    /**
     * 対象の受注（会社の絞り込みは BelongsToCompany）。並びは S4 の受注の順番。
     */
    public function targetQuery(?string $deliveryDateTo, ?int $warehouseId): Builder
    {
        return Order::query()
            ->where('status', OrderStatus::Confirmed->value)
            ->whereHas('details', fn (Builder $detail) => $this->unallocatedLines($detail, $warehouseId))
            // 納期を指定したら、納期 ≦ 指定日（納期が空の受注は対象外）。空なら納期で絞らない。
            ->when($deliveryDateTo !== null, fn (Builder $query) => $query->whereNotNull('delivery_date')->whereDate('delivery_date', '<=', $deliveryDateTo))
            ->orderByRaw('delivery_date IS NULL')
            ->orderBy('delivery_date')
            ->orderBy('order_date')
            ->orderBy('order_no');
    }

    /**
     * 今の条件での対象の件数（受注 n 件・行 m 行）。画面の「件数を見る」と実行の前の確かめに使う。
     *
     * @return array{orders: int, lines: int}
     */
    public function countTargets(?string $deliveryDateTo, ?int $warehouseId): array
    {
        $orderIds = $this->targetQuery($deliveryDateTo, $warehouseId)->pluck('id');

        $lines = OrderDetail::query()
            ->whereIn('order_id', $orderIds)
            ->where(fn (Builder $detail) => $this->unallocatedLines($detail, $warehouseId))
            ->count();

        return ['orders' => $orderIds->count(), 'lines' => $lines];
    }

    /**
     * 実行中の記録（無ければ null）。画面の「実行中です」の帯と、実行のボタンを隠す判定に使う。
     * 開始から60分を過ぎた記録は止まったものとみなして返さない（押せば start() が異常終了にしてから始める）。
     */
    public function runningLog(): ?BatchExecutionLog
    {
        return BatchExecutionLog::query()
            ->where('batch_name', BatchName::Allocation->value)
            ->where('status', BatchExecutionStatus::Running->value)
            ->where('started_at', '>=', CarbonImmutable::now()->subMinutes(BatchExecutionLog::STALE_MINUTES))
            ->with('executedBy')
            ->latest('started_at')
            ->first();
    }

    /**
     * 一括引当を実行し、実行の記録を返す。対象が0件なら FulfillmentException（何も記録しない）。
     * 実行中の記録があれば FulfillmentException（多重起動の防止）。
     */
    public function run(?string $deliveryDateTo, ?int $warehouseId, User $executor): BatchExecutionLog
    {
        if ($this->countTargets($deliveryDateTo, $warehouseId)['orders'] === 0) {
            throw FulfillmentException::because('対象の受注がありません。');
        }

        $log = $this->start($deliveryDateTo, $warehouseId, $executor);
        $summary = ['allocated' => 0, 'partial' => 0, 'none' => 0, 'orders' => []];
        $errors = 0;

        try {
            $orders = $this->targetQuery($deliveryDateTo, $warehouseId)->with('customer')->get(['id', 'order_no', 'customer_id', 'delivery_date']);
            $log->total_count = $orders->count();
            $log->save();

            foreach ($orders as $order) {
                $entry = [
                    'order_id' => $order->id,
                    'order_no' => $order->order_no,
                    'customer_name' => $order->customer?->name,
                    'delivery_date' => $order->delivery_date?->format('Y-m-d'),
                ];

                try {
                    $result = $this->allocator->allocate($order->id, null, $warehouseId);
                } catch (FulfillmentException|StockOperationException $exception) {
                    $errors++;
                    $summary['orders'][] = $entry + ['result' => 'error', 'lines' => 0, 'quantity' => '0.00', 'message' => $exception->getMessage()];

                    continue;
                } catch (Throwable $exception) {
                    // 想定外のエラーは、その受注だけ巻き戻してログに残し、次の受注へ進む（DB の接続切れだけは止める）。
                    $message = BulkFailure::record($exception);
                    $errors++;
                    $summary['orders'][] = $entry + ['result' => 'error', 'lines' => 0, 'quantity' => '0.00', 'message' => $message];

                    continue;
                }

                // 途中で別の人が作成中へ戻した・引き当てた受注は、結果「対象外になった」として数えない。
                if (! $result->applicable) {
                    continue;
                }

                $kind = $result->kind();
                $summary[$kind]++;
                $summary['orders'][] = $entry + [
                    'result' => $kind,
                    'lines' => $result->allocatedLineCount(),
                    'quantity' => $result->allocatedTotal(),
                    'message' => $kind === AllocationResult::ALL ? null : $result->message(),
                ];
            }

            $log->finished_at = CarbonImmutable::now();
            $log->success_count = $summary['allocated'] + $summary['partial'] + $summary['none'];
            $log->error_count = $errors;
            $log->result_summary = $summary;
            $log->status = BatchExecutionStatus::Succeeded;
            $log->save();
        } catch (Throwable $exception) {
            report($exception);

            $log->finished_at = CarbonImmutable::now();
            $log->success_count = $summary['allocated'] + $summary['partial'] + $summary['none'];
            $log->error_count = $errors;
            $log->result_summary = $summary;
            $log->status = BatchExecutionStatus::Failed;
            $log->error_message = $exception->getMessage();
            $log->save();
        }

        return $log;
    }

    /**
     * 始める（多重起動の防止）。会社の行の悲観ロックの中で、同じ会社・同じバッチ名で実行中の記録が無いことを確かめてから記録を作る。
     */
    private function start(?string $deliveryDateTo, ?int $warehouseId, User $executor): BatchExecutionLog
    {
        return DB::transaction(function () use ($deliveryDateTo, $warehouseId, $executor): BatchExecutionLog {
            Company::query()->whereKey($executor->company_id)->lockForUpdate()->first();

            $now = CarbonImmutable::now();
            $running = BatchExecutionLog::query()
                ->where('batch_name', BatchName::Allocation->value)
                ->where('status', BatchExecutionStatus::Running->value)
                ->with('executedBy')
                ->get();

            foreach ($running as $log) {
                // 実行中のまま60分を過ぎた記録は止まったものとみなし、異常終了にしてから始める。
                if ($log->started_at->lt($now->subMinutes(BatchExecutionLog::STALE_MINUTES))) {
                    $log->status = BatchExecutionStatus::Failed;
                    $log->finished_at = $now;
                    $log->error_message = sprintf('終わらないまま%d分を過ぎたため、異常終了にしました', BatchExecutionLog::STALE_MINUTES);
                    $log->save();

                    continue;
                }

                throw FulfillmentException::because(sprintf(
                    '%s が %s から実行中です。終わってから実行してください。',
                    $log->executedBy?->name ?? '別の利用者',
                    $log->started_at->format('Y/m/d H:i')
                ));
            }

            $log = new BatchExecutionLog;
            $log->company_id = $executor->company_id;
            $log->batch_name = BatchName::Allocation;
            $log->executed_by = $executor->getKey();
            $log->conditions = ['delivery_date_to' => $deliveryDateTo, 'warehouse_id' => $warehouseId];
            $log->started_at = $now;
            $log->status = BatchExecutionStatus::Running;
            $log->save();

            return $log;
        });
    }

    /**
     * 未引当数がある区分1の行（受注数 − 出荷済数 − 打切数 − 引当数 ＞ 0。出荷倉庫が入っている行。倉庫の条件があればその倉庫の行）。
     */
    private function unallocatedLines(Builder $detail, ?int $warehouseId): Builder
    {
        return $detail
            ->where('detail_type', DetailType::Product->value)
            ->whereNotNull('warehouse_id')
            ->when($warehouseId !== null, fn (Builder $query) => $query->where('warehouse_id', $warehouseId))
            ->whereRaw('quantity - shipped_quantity - closed_quantity - allocated_quantity > 0');
    }
}
