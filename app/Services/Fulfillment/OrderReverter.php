<?php

namespace App\Services\Fulfillment;

use App\Enums\OrderStatus;
use App\Exceptions\FulfillmentException;
use App\Models\Order;
use App\Services\OrderStatusService;
use Illuminate\Support\Facades\DB;

/**
 * 作成中へ戻す・キャンセルと、引当の自動の解除（004b design.html S2・S8、design_order.html「作成中へ戻す・キャンセル」）。
 *
 * 003 の受注詳細の操作（2→1・1→6・2→6）を、状態の変更と引当の解除をまとめた1つのトランザクションにする。
 * できるのは出荷が始まる前だけ（Order::hasShipmentStarted()）。受注をロックしてから、ロック後の値で確かめる
 * （画面を開いたあとに出荷指示が作られる場合があるため）。引当があれば OrderAllocator の解除で在庫に戻してから状態を変える。
 * 状態の変更は 003 の OrderStatusService を通す（ステータスの履歴が残る）。
 */
class OrderReverter
{
    use LocksFulfillmentDocuments;

    public const SHIPMENT_STARTED_MESSAGE = '出荷が始まっているため、作成中へ戻す・キャンセルはできません。残りを出さない場合は打ち切りを使ってください。';

    public function __construct(
        private readonly OrderAllocator $allocator,
        private readonly OrderProgress $progress,
        private readonly OrderStatusService $statusService,
    ) {}

    /**
     * 作成中へ戻す（2→1）・キャンセル（1→6・2→6）。外した引当の結果を返す。
     */
    public function revert(Order $order, OrderStatus $to, int $expectedVersion): ReleaseResult
    {
        return DB::transaction(function () use ($order, $to, $expectedVersion): ReleaseResult {
            $locked = $this->lockOrder($order, $expectedVersion);

            if (! $locked->status->allowsManualTransitionTo($to)) {
                throw FulfillmentException::because(sprintf(
                    'この受注は「%s」から「%s」へ変更できません。画面を開き直して最新の状態を確認してください。',
                    $locked->status->label(),
                    $to->label()
                ));
            }

            if ($locked->hasShipmentStarted()) {
                throw FulfillmentException::because(self::SHIPMENT_STARTED_MESSAGE);
            }

            $released = $this->allocator->releaseLocked($locked);

            $error = $this->statusService->change($locked, $to, (int) $locked->version);

            if ($error !== null) {
                throw FulfillmentException::because($error);
            }

            // 作成中・キャンセルは 未引当／未出荷（S2）。version も＋1する。
            $this->progress->refresh($locked);

            return $released;
        });
    }
}
