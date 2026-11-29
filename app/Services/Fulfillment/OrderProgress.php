<?php

namespace App\Services\Fulfillment;

use App\Enums\DetailType;
use App\Enums\OrderAllocationStatus;
use App\Enums\OrderShipmentStatus;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Services\OrderStatusService;
use Illuminate\Support\Facades\DB;
use LogicException;
use RuntimeException;

/**
 * 受注の進み具合の決め直し（004b design.html S2・S11）。
 *
 * 区分1（商品）の行の数（受注数・引当数・出荷済数・打切数）から、受注の引当状況・出荷状況を決め直して保存し、
 * 受注確定の受注の受注残が0になったら完了（2→5）、完了の受注の受注残が0でなくなったら受注確定（5→2）へ動かす。
 *
 * 数が変わる操作（引当・引当解除・出荷指示・出荷確定・その取り消し・打ち切り・作成中へ戻す・キャンセル）と、
 * 作成中の受注の保存の最後に、同じトランザクションの中で呼ぶ。決め直しをここ1つにまとめ、呼び忘れで状況がずれないようにする。
 *
 * 呼び出し側は受注の行をロック（lockForUpdate）済み、または楽観ロックの更新で書き込んだ直後であること。
 * 保存はロックした受注の今の version での楽観ロックの更新（Order::updateWithVersion）で行い、version を＋1する
 * （受注の数・状況が変わる操作は version を＋1する。画面を開いたままの古い操作を競合で止めるため。S11）。
 * ステータスの自動の遷移は OrderStatusService を通す（ステータスの履歴が残る。changed_by は操作した人）。
 */
class OrderProgress
{
    public function __construct(private readonly OrderStatusService $statusService) {}

    /**
     * 決め直して保存する。完了・受注確定への自動の遷移があればその遷移先、無ければ null を返す。
     */
    public function refresh(Order $order): ?OrderStatus
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('受注の進み具合の決め直しは、受注を動かす操作のトランザクションの中で呼んでください。');
        }

        $totals = $this->totalsOf($order);

        // 作成中・キャンセルは 未引当／未出荷（作成中は引当を持てない。キャンセルは引当を外してから変える。S2）。
        $inProgress = in_array($order->status, [OrderStatus::Confirmed, OrderStatus::Completed], true);
        $allocationStatus = $inProgress
            ? OrderAllocationStatus::fromTotals($totals['allocated'], $totals['remaining'])
            : OrderAllocationStatus::Unallocated;
        $shipmentStatus = $inProgress
            ? OrderShipmentStatus::fromTotals($totals['shipped'], $totals['remaining'])
            : OrderShipmentStatus::Unshipped;

        $saved = $order->updateWithVersion([
            'allocation_status' => $allocationStatus,
            'shipment_status' => $shipmentStatus,
        ], (int) $order->version);

        if (! $saved) {
            // 受注はロック済みのため、ここで競合することは無い（呼び出し側の誤り）。
            throw new RuntimeException('受注の進み具合を保存できませんでした（受注がロックされていない可能性があります）。');
        }

        $to = $this->automaticTransition($order, $totals);

        if ($to === null) {
            return null;
        }

        $error = $this->statusService->change($order, $to, (int) $order->version);

        if ($error !== null) {
            throw new RuntimeException('受注のステータスを自動で変更できませんでした：'.$error);
        }

        return $to;
    }

    /**
     * 自動の遷移（S2 の遷移表）。区分1の行が1行も無い受注は、受注残が0でも完了にしない。
     *
     * @param  array{allocated: string, shipped: string, remaining: string, lines: int}  $totals
     */
    private function automaticTransition(Order $order, array $totals): ?OrderStatus
    {
        $remainingIsZero = bccomp($totals['remaining'], '0', 2) === 0;

        if ($order->status === OrderStatus::Confirmed && $totals['lines'] > 0 && $remainingIsZero) {
            return OrderStatus::Completed;
        }

        if ($order->status === OrderStatus::Completed && ! $remainingIsZero) {
            return OrderStatus::Confirmed;
        }

        return null;
    }

    /**
     * 区分1の全行の合計（DB の今の値。同じトランザクションで更新した数も見える）。
     *
     * @return array{allocated: string, shipped: string, remaining: string, lines: int}
     */
    private function totalsOf(Order $order): array
    {
        $details = $order->details()
            ->where('detail_type', DetailType::Product->value)
            ->get(['id', 'quantity', 'allocated_quantity', 'shipped_quantity', 'closed_quantity']);

        $allocated = '0.00';
        $shipped = '0.00';
        $remaining = '0.00';

        foreach ($details as $detail) {
            $allocated = bcadd($allocated, (string) $detail->allocated_quantity, 2);
            $shipped = bcadd($shipped, (string) $detail->shipped_quantity, 2);
            $remaining = bcadd($remaining, $detail->remainingQuantity(), 2);
        }

        return ['allocated' => $allocated, 'shipped' => $shipped, 'remaining' => $remaining, 'lines' => $details->count()];
    }
}
