<?php

namespace App\Services\Fulfillment;

use App\Enums\OrderStatus;
use App\Exceptions\FulfillmentException;
use App\Models\InventoryAllocation;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\OrderDetailClosing;
use App\Support\Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * 打ち切り（受注残を行ごとに閉じる。004b design.html S8・D9、design_order.html「打ち切り」）。
 *
 * 出荷が始まった受注確定の受注で、受注残のある区分1の行の数を打ち切る（もう出荷しない）。打てるのは 受注残 − 出荷指示中の数 まで。
 * 打ち切ったあとの受注残を引当数が超える分は、指示していない引当からロットの期限の遠い順に外す（期限の近いロットを残す）。
 * 打ち切りの記録（order_detail_closings）を1行ずつ残し、受注の進み具合を決め直す（全行の受注残が0なら完了。2→5）。
 * 取り消しは作らない。受注の金額は変えない（003 D1）。
 *
 * 出荷済数が0のまま、区分1の全行の受注残を打ち切る（＝何も出さずに終わる）操作は拒否し、キャンセルへ案内する。
 */
class OrderCloser
{
    use LocksFulfillmentDocuments;

    public function __construct(
        private readonly OrderAllocator $allocator,
        private readonly OrderProgress $progress,
    ) {}

    /**
     * 打ち切りの画面を開けない理由（開ければ null）。受注確定・出荷が始まっている・受注残のある区分1の行がある（details を読み込んでおく）。
     */
    public function rejectReason(Order $order): ?string
    {
        return $order->closingRejectReason();
    }

    /**
     * 打ち切れる数 ＝ 受注残 − 出荷指示中の数（allocations を読み込んでおく）。
     */
    public static function closableQuantity(OrderDetail $detail): string
    {
        $closable = bcsub($detail->remainingQuantity(), $detail->instructedQuantity(), 2);

        return bccomp($closable, '0', 2) > 0 ? $closable : '0.00';
    }

    /**
     * 打ち切る（1つのトランザクション）。$lines は 受注明細のID => 打ち切る数（空・0は打ち切らない）。受注が完了になれば true。
     *
     * @param  array<int|string, mixed>  $lines
     */
    public function close(Order $order, array $lines, string $reason, int $expectedVersion, int $userId): bool
    {
        return DB::transaction(function () use ($order, $lines, $reason, $expectedVersion, $userId): bool {
            $locked = $this->lockOrder($order, $expectedVersion);
            $locked->load(['details.allocations.inventory.lot', 'details.product']);

            $rejected = $this->rejectReason($locked);

            if ($rejected !== null) {
                throw FulfillmentException::because($rejected);
            }

            $details = $locked->productDetails()->keyBy('id');
            $quantities = $this->normalized($lines, $details);

            if ($quantities === []) {
                throw FulfillmentException::because('打ち切る数を入れてください。');
            }

            $this->rejectClosingEverything($details, $quantities);

            $now = CarbonImmutable::now();
            // 引当の解除と同じ「出荷倉庫・商品・行番号」の順に処理する（在庫の行をロックする順をそろえる。S11）。
            $ordered = $details->only(array_keys($quantities))->sortBy(OrderAllocator::LOCK_ORDER);

            foreach ($ordered as $detail) {
                $quantity = $quantities[$detail->getKey()];
                $closable = self::closableQuantity($detail);

                if (bccomp($quantity, $closable, 2) > 0) {
                    throw FulfillmentException::because(sprintf('行 %d の打ち切る数が、打ち切れる数（%s）を超えています。', $detail->line_no, Decimal::formatQuantity($closable)));
                }

                if (! QuantityRules::isAllowed($detail->product, $quantity)) {
                    throw FulfillmentException::because(sprintf('行 %d の打ち切る数：%s', $detail->line_no, QuantityRules::message($detail->product)));
                }

                $detail->closed_quantity = bcadd((string) $detail->closed_quantity, $quantity, 2);

                $closing = new OrderDetailClosing;
                $closing->order_detail_id = $detail->getKey();
                $closing->quantity = $quantity;
                $closing->reason = $reason;
                $closing->closed_by = $userId;
                $closing->closed_at = $now;
                $closing->save();

                // 打ち切ったあとの受注残を引当数が超える分を、指示していない引当から外す（ロットの期限の遠い順）。
                $excess = bcsub((string) $detail->allocated_quantity, $detail->remainingQuantity(), 2);

                if (bccomp($excess, '0', 2) > 0) {
                    $this->allocator->releaseAmounts($locked, $detail, $this->releasePlan($detail->allocations, $excess), $now);
                } else {
                    $this->allocator->saveDetailQuantities($detail);
                }
            }

            return $this->progress->refresh($locked) === OrderStatus::Completed;
        });
    }

    /**
     * 外す引当の行と数：指示していない分を、ロットの期限の遠い順（引当の順番の逆。期限が空のロット → 期限の遠いロット）に取る。
     *
     * @param  Collection<int, InventoryAllocation>  $allocations
     * @return array<int, string>
     */
    private function releasePlan(Collection $allocations, string $excess): array
    {
        $ordered = $allocations->sort(function (InventoryAllocation $a, InventoryAllocation $b): int {
            $aExpiry = $a->inventory->lot?->expiry_date?->format('Y-m-d') ?? '9999-12-31';
            $bExpiry = $b->inventory->lot?->expiry_date?->format('Y-m-d') ?? '9999-12-31';

            return [$bExpiry, $b->inventory->lot?->first_received_date?->format('Y-m-d') ?? '', $b->inventory->lot_id ?? 0]
                <=> [$aExpiry, $a->inventory->lot?->first_received_date?->format('Y-m-d') ?? '', $a->inventory->lot_id ?? 0];
        });

        $plan = [];
        $rest = $excess;

        foreach ($ordered as $allocation) {
            if (bccomp($rest, '0', 2) <= 0) {
                break;
            }

            $take = bccomp($allocation->uninstructed_quantity, $rest, 2) < 0 ? $allocation->uninstructed_quantity : $rest;

            if (bccomp($take, '0', 2) > 0) {
                $plan[$allocation->getKey()] = $take;
                $rest = bcsub($rest, $take, 2);
            }
        }

        return $plan;
    }

    /**
     * 出荷済数が0のまま、区分1の全行の受注残を打ち切る形なら拒否する（キャンセルへ案内。S8）。
     *
     * @param  Collection<int, OrderDetail>  $details
     * @param  array<int, string>  $quantities
     */
    private function rejectClosingEverything(Collection $details, array $quantities): void
    {
        $shipped = $details->reduce(fn (string $sum, OrderDetail $detail) => bcadd($sum, (string) $detail->shipped_quantity, 2), '0.00');

        if (bccomp($shipped, '0', 2) !== 0) {
            return;
        }

        $closesEverything = $details->every(
            fn (OrderDetail $detail) => bccomp($quantities[$detail->getKey()] ?? '0', $detail->remainingQuantity(), 2) >= 0
        );

        if ($closesEverything) {
            throw FulfillmentException::because('まだ何も出荷していない受注は、打ち切りではなくキャンセルしてください。');
        }
    }

    /**
     * 送られた打ち切る数（受注明細のID => 数。この受注の区分1の行だけ）。空・0 の行は除く。
     *
     * @param  array<int|string, mixed>  $lines
     * @param  Collection<int, OrderDetail>  $details
     * @return array<int, string>
     */
    private function normalized(array $lines, Collection $details): array
    {
        $quantities = [];

        foreach ($lines as $detailId => $line) {
            if (! $details->has((int) $detailId)) {
                throw FulfillmentException::because('この受注の明細ではない行が送られました。画面を開き直してください。');
            }

            $value = is_array($line) ? ($line['quantity'] ?? null) : $line;

            if ($value === null || $value === '') {
                continue;
            }

            if (! QuantityRules::isWellFormed($value)) {
                throw FulfillmentException::because('打ち切る数は0より大きい数（小数2桁まで）で入力してください。');
            }

            $quantity = bcadd((string) $value, '0', 2);

            if (bccomp($quantity, '0', 2) > 0) {
                $quantities[(int) $detailId] = $quantity;
            }
        }

        return $quantities;
    }
}
