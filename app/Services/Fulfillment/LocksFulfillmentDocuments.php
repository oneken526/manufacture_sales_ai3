<?php

namespace App\Services\Fulfillment;

use App\Exceptions\FulfillmentException;
use App\Models\Order;
use App\Models\Shipment;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * 004b の操作の最初の手順：受注・出荷の行を悲観ロックし、ロック後の version を確かめる（004b design.html S11）。
 *
 * ロックの順番は 受注 → 出荷 → 在庫（在庫は在庫を動かすサービスの中だけでロックする）。受注を動かす操作は最初に受注をロックする。
 * 返品は受注を動かさないため受注をロックせず、出荷をロックする。
 * 画面から開いて行う操作は、画面を開いたときの version を渡し、ロック後の version と違えば競合にする。
 * まとめて行う処理は version を渡さない（null。ロック後の状態と数で判断する）。
 */
trait LocksFulfillmentDocuments
{
    /**
     * ロックした受注（新しいインスタンス）を返す。会社の絞り込みが効くため、他社の受注は見つからない。
     */
    protected function lockOrder(Order|int $order, ?int $expectedVersion): Order
    {
        $id = $order instanceof Order ? $order->getKey() : $order;

        $locked = Order::query()->whereKey($id)->lockForUpdate()->first();

        if ($locked === null) {
            // 論理削除された受注（作成中で削除された）・他社の受注。
            throw FulfillmentException::because('この受注は見つかりません。削除された可能性があります。');
        }

        if ($expectedVersion !== null && (int) $locked->version !== $expectedVersion) {
            throw FulfillmentException::conflict();
        }

        return $locked;
    }

    /**
     * ロックした出荷（新しいインスタンス）を返す。取り消した出荷指示（論理削除）は見つからない。
     */
    protected function lockShipment(Shipment|int $shipment, ?int $expectedVersion): Shipment
    {
        $id = $shipment instanceof Shipment ? $shipment->getKey() : $shipment;

        $locked = Shipment::query()->whereKey($id)->lockForUpdate()->first();

        if ($locked === null) {
            throw FulfillmentException::because('この出荷は見つかりません。出荷指示が取り消された可能性があります。');
        }

        if ($expectedVersion !== null && (int) $locked->version !== $expectedVersion) {
            throw FulfillmentException::conflict();
        }

        return $locked;
    }

    protected function assertInTransaction(): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('受注・出荷をロックする操作は、トランザクションの中で呼んでください。');
        }
    }
}
