<?php

namespace App\Services\Inventory;

use App\Enums\AdjustmentReason;
use App\Enums\InventoryReferenceType;
use App\Enums\InventoryTransferStatus;
use App\Exceptions\StockOperationException;
use App\Models\InventoryAdjustment;
use App\Models\InventoryTransfer;
use App\Models\InventoryTransferDetail;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * 倉庫間移動の出庫・着荷確定・取り消し（004a design_transfer.html「移動の流れ」・操作と処理）。
 *
 * - 出庫：saveWithDocumentNumber() を一番外にし、移動元を減らす（移動出庫）。移動先の在庫の行は数0で用意しておく
 *   （移動中の数を在庫一覧で出す行）。
 * - 着荷確定：移動先へ「出した数」を足し（移動入庫）、差（出した数 − 着いた数）があれば差の理由ごとに在庫調整
 *   （移動差異）を作って減らす。在庫調整の採番は外側のトランザクションの内側になるため、重複したら全体を巻き戻す。
 * - 取り消し：移動中のうちだけ。移動出庫の逆向きの行を追記して移動元へ戻す。移動先に作った在庫の行（数0）は残す。
 */
class InventoryTransferRecorder
{
    public function __construct(
        private readonly StockMovementService $stock,
        private readonly AdjustmentRecorder $adjustments,
    ) {}

    /**
     * 出庫（移動の登録）。業務エラー（移動元が棚卸中・在庫不足・採番の重複が続いた）は StockOperationException。
     *
     * @param  array<string, mixed>  $data  StoreInventoryTransferRequest::validated()
     */
    public function register(array $data, int $companyId, int $userId): InventoryTransfer
    {
        $transfer = new InventoryTransfer;
        $transfer->company_id = $companyId;
        $transfer->from_warehouse_id = (int) $data['from_warehouse_id'];
        $transfer->to_warehouse_id = (int) $data['to_warehouse_id'];
        $transfer->transfer_date = $data['transfer_date'];
        $transfer->arrival_date = null;
        $transfer->note = $data['note'] ?? null;
        $transfer->status = InventoryTransferStatus::InTransit;
        $transfer->created_by = $userId;
        $transfer->version = 1;

        // validated() は規則の項目の順に行を組み立てるため、送ったときの位置（キー）の順に並べ直す。
        $details = $data['details'];
        ksort($details);

        $saved = $transfer->saveWithDocumentNumber(
            CarbonImmutable::parse($data['transfer_date']),
            function (InventoryTransfer $saved) use ($details): void {
                $outLines = [];
                $destinationLines = [];

                foreach (array_values($details) as $index => $row) {
                    $lotId = isset($row['lot_id']) && $row['lot_id'] !== '' ? (int) $row['lot_id'] : null;
                    $quantity = bcadd((string) $row['quantity'], '0', 2);

                    $detail = new InventoryTransferDetail;
                    $detail->inventory_transfer_id = $saved->getKey();
                    $detail->line_no = $index + 1;
                    $detail->product_id = (int) $row['product_id'];
                    $detail->lot_id = $lotId;
                    $detail->quantity = $quantity;
                    $detail->save();

                    $outLines[] = StockLine::decrease($saved->from_warehouse_id, (int) $row['product_id'], $lotId, $quantity);
                    $destinationLines[] = StockLine::increase($saved->to_warehouse_id, (int) $row['product_id'], $lotId, $quantity);
                }

                $this->stock->transferOut($outLines, $saved->getKey(), StockMovementService::occurredAtOn($saved->transfer_date));
                // 移動先の在庫の行を数0で用意する（移動先が棚卸中でも出庫はできる）。
                $this->stock->prepareRows($destinationLines);
            }
        );

        if (! $saved) {
            throw StockOperationException::registrationConflict('移動番号の採番が他の登録と重複しました。もう一度登録してください。');
        }

        return $transfer;
    }

    /**
     * 着荷確定。成功したら作った移動差異の在庫調整（理由ごとに1枚）を返す。
     * 競合（version・状態）は null ではなく文字列のエラーで返したいため、結果を配列で返す：
     *   ['error' => 競合などの文 or null, 'adjustments' => InventoryAdjustment[]]
     * 業務エラー（移動先が棚卸中・採番の重複）は StockOperationException を投げ、全体を巻き戻す。
     *
     * @param  array<string, mixed>  $data  ArriveInventoryTransferRequest::validated()
     * @return array{error: string|null, adjustments: array<int, InventoryAdjustment>}
     */
    public function arrive(InventoryTransfer $transfer, array $data, int $userId): array
    {
        return DB::transaction(function () use ($transfer, $data, $userId): array {
            // version と状態を、ロックしたあとの値で確かめる（同時に着荷確定・取り消しが来ても1つだけ通す）。
            $locked = InventoryTransfer::query()->whereKey($transfer->getKey())->lockForUpdate()->first();

            if ($locked === null || $locked->version !== (int) $data['version'] || ! $locked->isInTransit()) {
                return ['error' => InventoryTransfer::CONFLICT_MESSAGE, 'adjustments' => []];
            }

            $arrivalDate = CarbonImmutable::parse($data['arrival_date']);
            $occurredAt = StockMovementService::occurredAtOn($arrivalDate);
            $inLines = [];
            $shortagesByReason = [];

            foreach ($locked->details as $detail) {
                $input = $data['details'][$detail->getKey()];
                $arrived = bcadd((string) $input['arrived_quantity'], '0', 2);
                $shortage = bcsub((string) $detail->quantity, $arrived, 2);
                $reason = bccomp($shortage, '0', 2) > 0 ? AdjustmentReason::from((int) $input['shortage_reason']) : null;

                $detail->arrived_quantity = $arrived;
                $detail->shortage_reason = $reason;
                $detail->save();

                // 移動先へは「出した数」を足す（移動入庫と移動出庫の数をそろえる。差は在庫調整で減らす）。
                $inLines[] = StockLine::increase($locked->to_warehouse_id, $detail->product_id, $detail->lot_id, (string) $detail->quantity);

                if ($reason !== null) {
                    $shortagesByReason[$reason->value][] = [
                        'product_id' => $detail->product_id,
                        'lot_id' => $detail->lot_id,
                        'quantity' => bcmul($shortage, '-1', 2),
                    ];
                }
            }

            $this->stock->transferIn($inLines, $locked->getKey(), $occurredAt);

            // 差の理由ごとに在庫調整（移動差異）を1枚ずつ作る（破損と紛失が混ざれば2枚）。
            $adjustments = [];

            foreach ($shortagesByReason as $reasonValue => $rows) {
                $adjustments[] = $this->adjustments->registerWithinTransaction(
                    $locked->company_id,
                    $arrivalDate,
                    $locked->to_warehouse_id,
                    AdjustmentReason::from($reasonValue),
                    sprintf('移動 %s の差異', $locked->transfer_no),
                    $locked->getKey(),
                    $userId,
                    $rows,
                    '在庫調整の番号の採番が他の登録と重複しました。もう一度着荷確定してください。',
                );
            }

            $locked->updateWithVersion([
                'status' => InventoryTransferStatus::Arrived,
                'arrival_date' => $arrivalDate->format('Y-m-d'),
                'arrived_by' => $userId,
            ], $locked->version);

            return ['error' => null, 'adjustments' => $adjustments];
        });
    }

    /**
     * 取り消し（移動中のうちだけ）。取り消せないときは理由の文を返し、何も更新しない。取り消せたら null。
     */
    public function cancel(InventoryTransfer $transfer, int $version, int $userId): ?string
    {
        if (! $transfer->isInTransit()) {
            return 'この移動は移動中ではないため取り消せません。';
        }

        $cutoffError = StocktakeCutoff::cancelError($transfer->fromWarehouse, $transfer->created_at);

        if ($cutoffError !== null) {
            return $cutoffError;
        }

        try {
            return DB::transaction(function () use ($transfer, $version, $userId): ?string {
                $cancelledAt = CarbonImmutable::now();

                if (! $transfer->updateWithVersion([
                    'status' => InventoryTransferStatus::Cancelled,
                    'cancelled_by' => $userId,
                    'cancelled_at' => $cancelledAt,
                ], $version)) {
                    return InventoryTransfer::CONFLICT_MESSAGE;
                }

                // 移動出庫の逆向きの行（移動元へ戻す）。移動元が棚卸中なら止まる。
                $this->stock->reverse(InventoryReferenceType::Transfer, $transfer->getKey(), $cancelledAt);

                return null;
            });
        } catch (StockOperationException $exception) {
            return $exception->getMessage();
        }
    }
}
