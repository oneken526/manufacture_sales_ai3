<?php

namespace App\Services\Fulfillment;

use App\Enums\InventoryReferenceType;
use App\Enums\LotExpiryStatus;
use App\Enums\OrderStatus;
use App\Enums\ShipmentStatus;
use App\Exceptions\FulfillmentException;
use App\Exceptions\StockOperationException;
use App\Models\InventoryAllocation;
use App\Models\OrderDetail;
use App\Models\Shipment;
use App\Models\ShipmentDetail;
use App\Services\Inventory\StockLine;
use App\Services\Inventory\StockMovementService;
use App\Services\Inventory\StocktakeCutoff;
use App\Support\Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * 出荷確定・確定の取り消し（004b design.html S5・S6・S7・S8・S11、design_shipment.html「出荷確定」「出荷確定の取り消し」）。
 *
 * 出荷確定は1つのトランザクションで、実在庫・引当残数（在庫を動かすサービスの ship）・受注明細の出荷済数と引当数・引当の行・
 * 出荷の状態・受注の進み具合を動かす。指示より少なく確定したら出荷は閉じ、出せなかった分は引当のまま受注に戻る（D6）。
 * まとめて確定（フェーズ5）は、確定数＝指示数・version を見ない形で同じ confirm() を呼ぶ。
 *
 * ロックの順番は 受注 → 出荷 → 在庫（S11）。
 */
class ShipmentConfirmer
{
    use LocksFulfillmentDocuments;

    public function __construct(
        private readonly StockMovementService $stock,
        private readonly OrderProgress $progress,
        private readonly OrderAllocator $allocator,
        private readonly ShipmentCancellationGuard $guard,
        private readonly ShipmentInstructor $instructor,
    ) {}

    /**
     * 出荷を確定する。$quantities（出荷明細のID => 確定数）が null なら、指示どおりの数で確定する（まとめて確定）。
     * $expectedVersion が null なら version を見ない（ロック後に状態が出荷指示済であることを確かめる）。
     *
     * 受注が完了になれば true を返す。
     *
     * @param  array<int|string, mixed>|null  $quantities
     */
    public function confirm(Shipment|int $shipment, ?array $quantities, string $shipmentDate, ?int $expectedVersion, int $userId): bool
    {
        return DB::transaction(function () use ($shipment, $quantities, $shipmentDate, $expectedVersion, $userId): bool {
            $orderId = $shipment instanceof Shipment ? $shipment->order_id : (int) Shipment::query()->whereKey($shipment)->value('order_id');
            $order = $this->lockOrder($orderId, null);
            $locked = $this->lockShipment($shipment, $expectedVersion);

            if ($locked->status !== ShipmentStatus::Instructed) {
                throw FulfillmentException::because('この出荷はすでに確定しています。');
            }

            $date = CarbonImmutable::parse($shipmentDate)->startOfDay();
            $this->assertShipmentDate($locked, $date);

            $locked->load(['details.orderDetail.product', 'details.inventory.lot.product']);
            $today = CarbonImmutable::today();
            $confirmed = [];

            foreach ($locked->details as $detail) {
                $quantity = $quantities === null
                    ? bcadd((string) $detail->instructed_quantity, '0', 2)
                    : $this->quantityFrom($quantities, $detail);

                if (bccomp($quantity, (string) $detail->instructed_quantity, 2) > 0) {
                    throw FulfillmentException::because(sprintf('行 %d の確定数が指示数（%s）を超えています。', $detail->line_no, Decimal::formatQuantity((string) $detail->instructed_quantity)));
                }

                if (! QuantityRules::isAllowed($detail->orderDetail->product, $quantity)) {
                    throw FulfillmentException::because(sprintf('行 %d の確定数：%s', $detail->line_no, QuantityRules::message($detail->orderDetail->product)));
                }

                $lot = $detail->inventory->lot;

                if (bccomp($quantity, '0', 2) > 0 && $lot !== null && $lot->expiryStatus($today) === LotExpiryStatus::Expired) {
                    throw FulfillmentException::because(sprintf(ShipmentInstructor::EXPIRED_MESSAGE, $detail->orderDetail->product_name, $lot->lot_no));
                }

                $confirmed[$detail->getKey()] = $quantity;
            }

            if (array_filter($confirmed, fn (string $quantity) => bccomp($quantity, '0', 2) > 0) === []) {
                throw FulfillmentException::because('確定数が全行0です。出せない場合は出荷指示を取り消してください。');
            }

            $occurredAt = CarbonImmutable::now();
            $lines = [];

            foreach ($locked->details as $detail) {
                $quantity = $confirmed[$detail->getKey()];
                $this->closeAllocation($detail, $quantity);

                $orderDetail = $detail->orderDetail;
                $orderDetail->allocated_quantity = bcsub((string) $orderDetail->allocated_quantity, $quantity, 2);
                $orderDetail->shipped_quantity = bcadd((string) $orderDetail->shipped_quantity, $quantity, 2);
                $this->assertShippedWithinOrdered($orderDetail);
                $this->allocator->saveDetailQuantities($orderDetail);

                $detail->quantity = $quantity;
                $detail->save();

                // 同じ在庫の行を指す出荷明細（同じ商品・同じ倉庫の受注明細が2行）は1行にまとめて渡す（ship は1つの在庫の行に1行）。
                if (bccomp($quantity, '0', 2) > 0) {
                    $inventory = $detail->inventory;
                    $key = $inventory->getKey();
                    $lines[$key] = [
                        $inventory,
                        bcadd($lines[$key][1] ?? '0', $quantity, 2),
                    ];
                }
            }

            // 実在庫と引当残数を減らす（区分2 出庫・区分4 引当解除の2行。関連元：出荷。棚卸中なら止まる。S6）。
            $this->stock->ship(
                array_values(array_map(
                    fn (array $line) => StockLine::decrease($line[0]->warehouse_id, $line[0]->product_id, $line[0]->lot_id, $line[1]),
                    $lines
                )),
                $locked->getKey(),
                $occurredAt
            );

            if (! $locked->updateWithVersion([
                'status' => ShipmentStatus::Shipped,
                'shipment_date' => $date->format('Y-m-d'),
                'confirmed_by' => $userId,
                'confirmed_at' => $occurredAt,
            ], (int) $locked->version)) {
                throw FulfillmentException::conflict();
            }

            return $this->progress->refresh($order) === OrderStatus::Completed;
        });
    }

    /**
     * まとめて確定（004b design.html S10、design_shipment.html「まとめて確定」）。選んだ出荷ごとに（1出荷＝1トランザクション）、
     * 確定数＝指示数・version を見ずに confirm() を呼ぶ。確定できない出荷（出荷指示済でない・期限切れのロット・棚卸中・実在庫が
     * 足りない・出荷日が棚卸の日より前）は理由を残して次へ進む。
     *
     * @param  array<int, int>  $shipmentIds
     * @return array{confirmed: array<int, string>, failed: array<int, array{shipment_no: string, message: string}>, completed: array<int, string>}
     */
    public function bulkConfirm(array $shipmentIds, string $shipmentDate, int $userId): array
    {
        $confirmed = [];
        $failed = [];
        $completed = [];

        $shipments = Shipment::withTrashed()->with('order')->whereIn('id', $shipmentIds)->orderBy('planned_shipment_date')->orderBy('shipment_no')->get();

        // 見つからない出荷（他社の出荷・存在しない ID）は黙って捨てず、理由を付けて残す。
        foreach (array_diff($shipmentIds, $shipments->pluck('id')->all()) as $missingId) {
            $failed[] = ['shipment_no' => 'ID '.$missingId, 'message' => '出荷が見つかりません。'];
        }

        foreach ($shipments as $shipment) {
            if ($shipment->trashed()) {
                $failed[] = ['shipment_no' => $shipment->shipment_no, 'message' => '出荷指示が取り消されています。'];

                continue;
            }

            try {
                if ($this->confirm($shipment->getKey(), null, $shipmentDate, null, $userId)) {
                    $completed[] = (string) $shipment->order?->order_no;
                }

                $confirmed[] = $shipment->shipment_no;
            } catch (FulfillmentException|StockOperationException $exception) {
                $failed[] = ['shipment_no' => $shipment->shipment_no, 'message' => $exception->getMessage()];
            } catch (Throwable $exception) {
                // 想定外のエラーは、その出荷だけ巻き戻して次へ進む（DB の接続切れだけは止める。S10）。
                $failed[] = ['shipment_no' => $shipment->shipment_no, 'message' => BulkFailure::record($exception)];
            }
        }

        return ['confirmed' => $confirmed, 'failed' => $failed, 'completed' => $completed];
    }

    /**
     * 出荷確定を取り消す。確定数を指示数とする出荷指示済に戻す（確定数・出荷日・確定者を空にする。確定数0の行は出荷明細を消す）。
     * 在庫の履歴に逆向きの行を追記して実在庫・引当残数を戻し、出荷済数を減らして引当数に戻す。受注が完了なら受注確定へ（5→2）。
     */
    public function cancelConfirmation(Shipment $shipment, int $expectedVersion): void
    {
        DB::transaction(function () use ($shipment, $expectedVersion): void {
            $order = $this->lockOrder($shipment->order_id, null);
            $locked = $this->lockShipment($shipment, $expectedVersion);

            if ($locked->status !== ShipmentStatus::Shipped) {
                throw FulfillmentException::because('この出荷はまだ確定していません。');
            }

            $reason = $this->guard->rejectReason($locked);

            if ($reason !== null) {
                throw FulfillmentException::because($reason);
            }

            $occurredAt = CarbonImmutable::now();

            // 実在庫・引当残数を戻す（出庫と引当解除の逆向きの行。棚卸中なら止まる。004a の reverse のまま）。
            $this->stock->reverse(InventoryReferenceType::Shipment, $locked->getKey(), $occurredAt);

            $locked->load(['details.orderDetail', 'details.inventory']);

            foreach ($locked->details as $detail) {
                $quantity = bcadd((string) $detail->quantity, '0', 2);

                if (bccomp($quantity, '0', 2) === 0) {
                    $detail->delete();

                    continue;
                }

                // 引当の行に確定数を戻し、指示数も確定数だけ足す（出荷は確定数を指示数とする出荷指示済に戻る。S5 の表）。
                $this->allocator->addToAllocationRow($detail->orderDetail, $detail->inventory, $quantity, $occurredAt, $quantity);

                $orderDetail = $detail->orderDetail;
                $orderDetail->shipped_quantity = bcsub((string) $orderDetail->shipped_quantity, $quantity, 2);
                $orderDetail->allocated_quantity = bcadd((string) $orderDetail->allocated_quantity, $quantity, 2);
                $this->allocator->saveDetailQuantities($orderDetail);

                $detail->instructed_quantity = $quantity;
                $detail->quantity = null;
                $detail->save();
            }

            $this->instructor->renumberDetails($locked, $this->instructor->allocationsOf($order, $locked->warehouse_id));

            if (! $locked->updateWithVersion([
                'status' => ShipmentStatus::Instructed,
                'shipment_date' => null,
                'confirmed_by' => null,
                'confirmed_at' => null,
            ], (int) $locked->version)) {
                throw FulfillmentException::conflict();
            }

            $this->progress->refresh($order);
        });
    }

    /**
     * 出荷日：今日以前・最後に確定した棚卸の日以降（004a StocktakeCutoff::dateError。まとめて確定でも確かめる）。
     */
    private function assertShipmentDate(Shipment $shipment, CarbonImmutable $date): void
    {
        if ($date->greaterThan(CarbonImmutable::today())) {
            throw FulfillmentException::because('出荷日は今日以前の日付にしてください。');
        }

        $error = StocktakeCutoff::dateError($shipment->warehouse, $date);

        if ($error !== null) {
            throw FulfillmentException::because($error);
        }
    }

    /**
     * 引当の行を閉じる：quantity を確定数だけ、instructed_quantity を指示数だけ減らす（指示 − 確定は指示していない引当に戻る）。
     * quantity が0になったら行を消す（S5）。
     */
    private function closeAllocation(ShipmentDetail $detail, string $quantity): void
    {
        $allocation = InventoryAllocation::findFor($detail->order_detail_id, $detail->inventory_id);

        if ($allocation === null) {
            throw new RuntimeException(sprintf('出荷明細 %d の引当の行が見つかりません。', $detail->getKey()));
        }

        $remaining = bcsub((string) $allocation->quantity, $quantity, 2);
        $instructed = bcsub((string) $allocation->instructed_quantity, (string) $detail->instructed_quantity, 2);

        if (bccomp($remaining, '0', 2) < 0 || bccomp($instructed, '0', 2) < 0 || bccomp($instructed, $remaining, 2) > 0) {
            throw new RuntimeException(sprintf('出荷明細 %d の数が、引当の行の数と合っていません。', $detail->getKey()));
        }

        if (bccomp($remaining, '0', 2) === 0) {
            $allocation->delete();

            return;
        }

        $allocation->quantity = $remaining;
        $allocation->instructed_quantity = $instructed;
        $allocation->save();
    }

    /**
     * 出荷済数＋打切数 ≦ 受注数（足したあとに確かめる。design_shipment.html「出荷確定」）。
     */
    private function assertShippedWithinOrdered(OrderDetail $orderDetail): void
    {
        $done = bcadd((string) $orderDetail->shipped_quantity, (string) $orderDetail->closed_quantity, 2);

        if (bccomp($done, (string) $orderDetail->quantity, 2) > 0) {
            throw new RuntimeException(sprintf('受注明細 %d の出荷済数と打切数の合計が受注数を超えます。', $orderDetail->getKey()));
        }
    }

    /**
     * 送られた確定数（lines[出荷明細ID][quantity]）。送られなかった行・空は拒否する（確定数は必須）。
     *
     * @param  array<int|string, mixed>  $quantities
     */
    private function quantityFrom(array $quantities, ShipmentDetail $detail): string
    {
        $line = $quantities[$detail->getKey()] ?? null;
        $value = is_array($line) ? ($line['quantity'] ?? null) : $line;

        if ($value === null || $value === '' || ! QuantityRules::isWellFormed($value)) {
            throw FulfillmentException::because(sprintf('行 %d の確定数は0以上の数（小数2桁まで）で入力してください。', $detail->line_no));
        }

        return bcadd((string) $value, '0', 2);
    }
}
