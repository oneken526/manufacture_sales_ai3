<?php

namespace App\Services\Fulfillment;

use App\Enums\DetailType;
use App\Enums\OrderStatus;
use App\Exceptions\FulfillmentException;
use App\Models\Inventory;
use App\Models\InventoryAllocation;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Services\Inventory\StockLine;
use App\Services\Inventory\StockMovementService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * 1受注の在庫引当・引当解除（004b design.html S4・S5・S11、design_order.html「受注詳細」）。
 *
 * 受注明細の引当数・引当の行（inventory_allocations.quantity）・在庫の行の引当残数の3つを、いつも同じトランザクションで
 * 合わせて更新する（S5。どれか1つだけを動かす経路を作らない）。在庫の行の数は在庫を動かすサービスだけが動かす。
 *
 * 受注詳細の「在庫引当」と一括引当（AllocationBatchRunner）が同じ allocate() を使う（倉庫の条件を引数で渡す。2つ目の引当の
 * 処理を書かない）。作成中へ戻す・キャンセル・打ち切りの引当の自動の解除も、ここの解除の処理を使う。
 *
 * 引当の手順（S4・S6）：
 *   1. 受注をロックして version・状態を確かめる（ロックの順番は 受注 → 在庫）
 *   2. 区分1の行で未引当数が0より大きい行を、行の出荷倉庫×商品ごとに、在庫の行をロックして読み（lockAllocatable）、
 *      ロットの期限の近い順に有効在庫から取る（期限切れ・不良品の倉庫は除く）。足りなければ足りる分だけ（D2）
 *   3. 受注明細の行ごとに在庫を動かすサービスの allocate を呼ぶ（1回の呼び出しの中で同じ在庫の行が重ならない）
 *   4. 引当の行を足し・作り、受注明細の引当数を足す → 受注の進み具合を決め直す（version を＋1）
 * 行の処理の順は「出荷倉庫・商品・行番号」の順。同じ商品・同じ倉庫の行は上の行から取り（S4 の line_no の順と同じ結果）、
 * 商品ごとに在庫をロックする順番が受注によらずそろうため、2つの受注が同時に引き当てても互いを待ち合わせにくい。
 */
class OrderAllocator
{
    use LocksFulfillmentDocuments;

    /**
     * 受注明細を処理する順（出荷倉庫・商品・行番号）。引当・引当解除・打ち切りの解除がこの順で在庫の行をロックする
     * （受注どうしで同じ順になるため、待ち合わせによるデッドロックを避ける。S11）。
     */
    public const LOCK_ORDER = [['warehouse_id', 'asc'], ['product_id', 'asc'], ['line_no', 'asc']];

    public function __construct(
        private readonly StockMovementService $stock,
        private readonly OrderProgress $progress,
    ) {}

    /**
     * 1受注を引き当てる（1つのトランザクション）。$warehouseId を渡したら、その倉庫を出荷倉庫に持つ行だけを引き当てる（一括引当）。
     *
     * 受注確定でない・未引当の行が無いときは何も更新せず「対象外」の結果を返す（例外にしない。一括引当は飛ばして数えない）。
     * 競合（version の不一致）は FulfillmentException、在庫を動かすサービスの業務エラーは StockOperationException で、どちらも巻き戻す。
     */
    public function allocate(Order|int $order, ?int $expectedVersion, ?int $warehouseId = null): AllocationResult
    {
        return DB::transaction(function () use ($order, $expectedVersion, $warehouseId): AllocationResult {
            $locked = $this->lockOrder($order, $expectedVersion);

            if ($locked->status !== OrderStatus::Confirmed) {
                return AllocationResult::notApplicable(sprintf('「%s」の受注は引き当てられません。', $locked->status->label()));
            }

            $targets = $this->allocatableDetails($locked, $warehouseId);

            if ($targets->isEmpty()) {
                return AllocationResult::notApplicable('引き当てる分がありません（未引当の行がありません）。');
            }

            $occurredAt = CarbonImmutable::now();
            $lines = [];

            foreach ($targets as $detail) {
                $requested = $detail->unallocatedQuantity();
                $allocated = $this->allocateDetail($locked, $detail, $requested, $occurredAt);

                $lines[] = [
                    'line_no' => (int) $detail->line_no,
                    'unit' => $detail->unit,
                    'requested' => $requested,
                    'allocated' => $allocated,
                ];
            }

            $result = AllocationResult::of($lines);

            // 1つも引き当てられなかった（数が変わらない）ときは決め直さず、version も進めない（ほかの人の画面を無駄に競合にしない）。
            if ($result->kind() !== AllocationResult::NONE) {
                $this->progress->refresh($locked);
            }

            return $result;
        });
    }

    /**
     * 引当解除（1つのトランザクション）。$orderDetailId を渡したらその受注明細だけ（行ごとの「解除」）、無ければ受注の全行。
     *
     * 外すのは指示していない分（quantity − instructed_quantity）だけ（S5）。外せる分が無ければ FulfillmentException。
     */
    public function release(Order|int $order, ?int $expectedVersion, ?int $orderDetailId = null): ReleaseResult
    {
        return DB::transaction(function () use ($order, $expectedVersion, $orderDetailId): ReleaseResult {
            $locked = $this->lockOrder($order, $expectedVersion);

            if ($locked->status !== OrderStatus::Confirmed) {
                throw FulfillmentException::because(sprintf('「%s」の受注の引当は外せません。', $locked->status->label()));
            }

            $result = $this->releaseLocked($locked, $orderDetailId);

            if ($result->lineCount === 0) {
                throw FulfillmentException::because(
                    $result->instructedRemaining === '0.00'
                        ? '外せる引当がありません。'
                        : '外せる引当がありません。出荷指示を出している分は、出荷指示を取り消してから外してください。'
                );
            }

            $this->progress->refresh($locked);

            return $result;
        });
    }

    /**
     * ロック済みの受注の、指示していない引当をすべて外す（受注の進み具合の決め直しは呼び出し側）。
     * 作成中へ戻す・キャンセル（OrderReverter）と、引当解除のボタンが使う。
     */
    public function releaseLocked(Order $locked, ?int $orderDetailId = null): ReleaseResult
    {
        $this->assertInTransaction();

        $details = $locked->details()
            ->where('detail_type', DetailType::Product->value)
            ->when($orderDetailId !== null, fn ($query) => $query->whereKey($orderDetailId))
            ->with(['allocations.inventory', 'product'])
            ->get()
            // 引当と同じ「出荷倉庫・商品・行番号」の順に外す（受注どうしで在庫の行をロックする順をそろえる。S11）。
            ->sortBy(self::LOCK_ORDER)
            ->values();

        if ($orderDetailId !== null && $details->isEmpty()) {
            throw FulfillmentException::because('指定した明細はこの受注のものではありません。');
        }

        $occurredAt = CarbonImmutable::now();
        $lineCount = 0;
        $total = '0.00';
        $instructedRemaining = '0.00';

        foreach ($details as $detail) {
            $amounts = [];

            foreach ($detail->allocations as $allocation) {
                $uninstructed = $allocation->uninstructed_quantity;
                $instructedRemaining = bcadd($instructedRemaining, (string) $allocation->instructed_quantity, 2);

                if (bccomp($uninstructed, '0', 2) > 0) {
                    $amounts[$allocation->getKey()] = $uninstructed;
                }
            }

            if ($amounts === []) {
                continue;
            }

            $total = bcadd($total, $this->releaseAmounts($locked, $detail, $amounts, $occurredAt), 2);
            $lineCount++;
        }

        return new ReleaseResult($lineCount, $total, $instructedRemaining);
    }

    /**
     * 受注明細の引当の行から、行ごとに決めた数を外す（引当の行の ID => 外す数）。在庫の行の引当残数・引当の行・受注明細の引当数の
     * 3つを合わせて減らす。外した数の合計を返す。打ち切り（OrderCloser）も、外す引当の行と数を決めてからこれを呼ぶ。
     *
     * 外す数は、その引当の行の指示していない分以下であること（呼び出し側が決める。超えたら不具合として止める）。
     *
     * @param  array<int, string>  $amounts
     */
    public function releaseAmounts(Order $locked, OrderDetail $detail, array $amounts, CarbonImmutable $occurredAt): string
    {
        $this->assertInTransaction();

        $allocations = $detail->allocations()->with('inventory')->whereIn('id', array_keys($amounts))->get()->keyBy('id');
        $lines = [];
        $total = '0.00';

        // 在庫の行の ID の昇順に並べる（サービスの中のロックの順番と同じ）。
        $ordered = $allocations->sortBy(fn (InventoryAllocation $allocation) => $allocation->inventory_id);

        foreach ($ordered as $allocation) {
            $amount = bcadd($amounts[$allocation->getKey()], '0', 2);

            if (bccomp($amount, '0', 2) <= 0) {
                continue;
            }

            if (bccomp($amount, $allocation->uninstructed_quantity, 2) > 0) {
                throw new RuntimeException(sprintf('引当の行 %d の指示していない分（%s）を超えて外そうとしました（%s）。', $allocation->getKey(), $allocation->uninstructed_quantity, $amount));
            }

            $inventory = $allocation->inventory
                ?? throw new RuntimeException(sprintf('引当の行 %d の在庫の行が見つかりません（在庫の行が削除された可能性があります）。', $allocation->getKey()));
            $lines[] = StockLine::decrease($inventory->warehouse_id, $inventory->product_id, $inventory->lot_id, $amount);
            $total = bcadd($total, $amount, 2);

            $remaining = bcsub((string) $allocation->quantity, $amount, 2);

            if (bccomp($remaining, '0', 2) === 0) {
                $allocation->delete();
            } else {
                $allocation->quantity = $remaining;
                $allocation->save();
            }
        }

        if ($lines === []) {
            return '0.00';
        }

        // 在庫の行の引当残数を減らす（区分4 引当解除・関連元：受注。棚卸中も止めない。S6）。
        $this->stock->release($lines, $locked->getKey(), $occurredAt);

        $detail->allocated_quantity = bcsub((string) $detail->allocated_quantity, $total, 2);
        $this->saveDetailQuantities($detail);

        return $total;
    }

    /**
     * 引き当てる対象の行：区分1で、出荷倉庫が入っていて、未引当数が0より大きい行（ステータスや引当状況ではなく、数で選ぶ。S4）。
     * 並びは「出荷倉庫・商品・行番号」（クラスの説明を参照）。
     *
     * @return Collection<int, OrderDetail>
     */
    private function allocatableDetails(Order $locked, ?int $warehouseId): Collection
    {
        return $locked->details()
            ->where('detail_type', DetailType::Product->value)
            ->whereNotNull('warehouse_id')
            ->when($warehouseId !== null, fn ($query) => $query->where('warehouse_id', $warehouseId))
            ->with('warehouse')
            ->get()
            ->filter(fn (OrderDetail $detail) => bccomp($detail->unallocatedQuantity(), '0', 2) > 0)
            ->sortBy(self::LOCK_ORDER)
            ->values();
    }

    /**
     * 1行を、行の出荷倉庫の在庫からロットの期限の近い順に引き当てる。引き当てた数を返す（足りなければ足りる分だけ）。
     */
    private function allocateDetail(Order $locked, OrderDetail $detail, string $requested, CarbonImmutable $occurredAt): string
    {
        // 不良品の倉庫は引当の対象外（出荷倉庫に選べないため通常は起きないが、引当の処理でも確かめる。S4）。
        // 無効にした倉庫からは引き当てる（受注確定のときに選んであった倉庫のため）。
        if ($detail->warehouse === null || $detail->warehouse->isDefective()) {
            return '0.00';
        }

        $rows = $this->stock->lockAllocatable($detail->warehouse_id, $detail->product_id, $occurredAt);
        $need = $requested;
        $takes = [];

        foreach ($rows as $inventory) {
            if (bccomp($need, '0', 2) <= 0) {
                break;
            }

            $take = bccomp($inventory->available_quantity, $need, 2) < 0 ? $inventory->available_quantity : $need;
            $takes[] = [$inventory, $take];
            $need = bcsub($need, $take, 2);
        }

        if ($takes === []) {
            return '0.00';
        }

        // 在庫の行の引当残数を足す（区分3 引当・関連元：受注。有効在庫がマイナスにならないことはサービスが確かめる）。
        $this->stock->allocate(
            array_map(fn (array $take) => StockLine::increase($take[0]->warehouse_id, $take[0]->product_id, $take[0]->lot_id, $take[1]), $takes),
            $locked->getKey(),
            $occurredAt
        );

        $total = '0.00';

        foreach ($takes as [$inventory, $take]) {
            $this->addToAllocationRow($detail, $inventory, $take, $occurredAt);
            $total = bcadd($total, $take, 2);
        }

        $detail->allocated_quantity = bcadd((string) $detail->allocated_quantity, $total, 2);
        $this->saveDetailQuantities($detail);

        return $total;
    }

    /**
     * 引当の行に数を足す。同じ「受注明細×在庫の行」の行があれば数を足し、無ければ作る（UNIQUE。S5）。
     * 出荷確定の取り消しで引当に戻すときも使う（指示数も一緒に足すときは $instructed を渡す）。
     */
    public function addToAllocationRow(OrderDetail $detail, Inventory $inventory, string $quantity, CarbonImmutable $occurredAt, string $instructed = '0'): InventoryAllocation
    {
        $allocation = InventoryAllocation::findFor($detail->getKey(), $inventory->getKey());

        if ($allocation === null) {
            $allocation = new InventoryAllocation;
            $allocation->order_detail_id = $detail->getKey();
            $allocation->inventory_id = $inventory->getKey();
            $allocation->quantity = '0';
            $allocation->instructed_quantity = '0';
            $allocation->allocated_at = $occurredAt;
        }

        $allocation->quantity = bcadd((string) $allocation->quantity, $quantity, 2);
        $allocation->instructed_quantity = bcadd((string) $allocation->instructed_quantity, $instructed, 2);
        $allocation->save();

        return $allocation;
    }

    /**
     * 受注明細の数を保存する。いつでも 0 ≦ 引当数 ≦ 受注残 を守る（外れたら不具合として全体を巻き戻す。S2）。
     */
    public function saveDetailQuantities(OrderDetail $detail): void
    {
        $allocated = (string) $detail->allocated_quantity;

        if (bccomp($allocated, '0', 2) < 0 || bccomp($allocated, $detail->remainingQuantity(), 2) > 0) {
            throw new RuntimeException(sprintf(
                '受注明細 %d の引当数（%s）が 0 以上・受注残（%s）以下になっていません。',
                $detail->getKey(),
                $allocated,
                $detail->remainingQuantity()
            ));
        }

        $detail->save();
    }
}
