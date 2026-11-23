<?php

namespace App\Services\Inventory;

use App\Enums\AdjustmentReason;
use App\Enums\InventoryDocumentStatus;
use App\Enums\InventoryReferenceType;
use App\Exceptions\StockOperationException;
use App\Models\InventoryAdjustment;
use App\Models\InventoryAdjustmentDetail;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * 在庫調整の伝票を作る処理と取り消し（004a design_adjustment.html・design_transfer.html「着荷確定」）。
 *
 * 「ヘッダ・明細を保存して StockMovementService::adjust() を呼ぶ」処理を1か所に置き、画面からの登録と
 * 移動の着荷確定（移動差異の在庫調整）の両方から使う。採番の呼び方だけが違う：
 *   - 画面から（register）：saveWithDocumentNumber() を一番外のトランザクションにし、重複は1回やり直す
 *   - 着荷確定から（registerWithinTransaction）：外側のトランザクションの内側で採番する。003 S2 のとおり
 *     やり直しは効かないため、重複したら業務エラーにして全体を巻き戻し、もう一度操作してもらう
 */
class AdjustmentRecorder
{
    public const DIRECTION_DECREASE = 'decrease';

    public const DIRECTION_INCREASE = 'increase';

    public function __construct(private readonly StockMovementService $stock) {}

    /**
     * 画面から在庫調整を登録する。業務エラー（棚卸中・在庫不足・採番の重複が続いた）は StockOperationException。
     *
     * @param  array<string, mixed>  $data  StoreInventoryAdjustmentRequest::validated()（明細は direction と絶対値の quantity）
     */
    public function register(array $data, int $companyId, int $userId): InventoryAdjustment
    {
        $adjustment = $this->newHeader(
            $companyId,
            CarbonImmutable::parse($data['adjustment_date']),
            (int) $data['warehouse_id'],
            AdjustmentReason::from((int) $data['reason']),
            $data['note'] ?? null,
            null,
            $userId,
        );

        // validated() は規則の項目の順に行を組み立てるため、送ったときの位置（キー）の順に並べ直す。
        $details = $data['details'];
        ksort($details);

        $rows = array_map(fn (array $row) => [
            'product_id' => (int) $row['product_id'],
            'lot_id' => isset($row['lot_id']) && $row['lot_id'] !== '' ? (int) $row['lot_id'] : null,
            'quantity' => ($row['direction'] ?? self::DIRECTION_DECREASE) === self::DIRECTION_INCREASE
                ? bcadd((string) $row['quantity'], '0', 2)
                : bcmul((string) $row['quantity'], '-1', 2),
        ], array_values($details));

        $saved = $adjustment->saveWithDocumentNumber(
            $adjustment->adjustment_date,
            fn (InventoryAdjustment $saved) => $this->saveDetailsAndAdjust($saved, $rows)
        );

        if (! $saved) {
            throw StockOperationException::registrationConflict('在庫調整番号の採番が他の登録と重複しました。もう一度登録してください。');
        }

        return $adjustment;
    }

    /**
     * 外側のトランザクションの内側で在庫調整を作る（移動の着荷確定の移動差異）。
     *
     * $rows は明細（product_id・lot_id・符号付きの quantity）。採番が重複したら StockOperationException
     * （registrationConflict）を投げ、呼び出し側のトランザクションごと巻き戻す。
     *
     * @param  array<int, array{product_id: int, lot_id: int|null, quantity: string}>  $rows
     */
    public function registerWithinTransaction(
        int $companyId,
        CarbonInterface $date,
        int $warehouseId,
        AdjustmentReason $reason,
        ?string $note,
        ?int $transferId,
        int $userId,
        array $rows,
        string $conflictMessage,
    ): InventoryAdjustment {
        $adjustment = $this->newHeader($companyId, $date, $warehouseId, $reason, $note, $transferId, $userId);
        $adjustment->adjustment_no = InventoryAdjustment::generateDocumentNumber($date);

        try {
            $adjustment->save();
        } catch (QueryException $exception) {
            if ((string) $exception->getCode() === '23000' && str_contains($exception->getMessage(), 'adjustment_no')) {
                throw StockOperationException::registrationConflict($conflictMessage);
            }

            throw $exception;
        }

        $this->saveDetailsAndAdjust($adjustment, $rows);

        return $adjustment;
    }

    /**
     * 在庫調整を取り消す。取り消せないときは理由の文を返し、何も更新しない。取り消せたら null。
     * 手順は入庫の取り消しと同じ（1つのトランザクションで、version を確かめて状態を取消済にする → 逆向きの履歴を追記する）。
     */
    public function cancel(InventoryAdjustment $adjustment, int $version, int $userId): ?string
    {
        if ($adjustment->isTransferShortage()) {
            return '移動差異の在庫調整は単独で取り消せません。差の数が誤っていたら、別の在庫調整（理由「数え直し」）で直してください。';
        }

        if (! $adjustment->isCancellable()) {
            return 'この在庫調整はすでに取り消されています。';
        }

        $cutoffError = StocktakeCutoff::cancelError($adjustment->warehouse, $adjustment->created_at);

        if ($cutoffError !== null) {
            return $cutoffError;
        }

        try {
            return DB::transaction(function () use ($adjustment, $version, $userId): ?string {
                $cancelledAt = CarbonImmutable::now();

                if (! $adjustment->updateWithVersion([
                    'status' => InventoryDocumentStatus::Cancelled,
                    'cancelled_by' => $userId,
                    'cancelled_at' => $cancelledAt,
                ], $version)) {
                    return InventoryAdjustment::CONFLICT_MESSAGE;
                }

                $this->stock->reverse(InventoryReferenceType::Adjustment, $adjustment->getKey(), $cancelledAt);

                return null;
            });
        } catch (StockOperationException $exception) {
            return $exception->getMessage();
        }
    }

    private function newHeader(
        int $companyId,
        CarbonInterface $date,
        int $warehouseId,
        AdjustmentReason $reason,
        ?string $note,
        ?int $transferId,
        int $userId,
    ): InventoryAdjustment {
        $adjustment = new InventoryAdjustment;
        $adjustment->company_id = $companyId;
        $adjustment->adjustment_date = $date->format('Y-m-d');
        $adjustment->warehouse_id = $warehouseId;
        $adjustment->reason = $reason;
        $adjustment->note = $note;
        $adjustment->inventory_transfer_id = $transferId;
        $adjustment->status = InventoryDocumentStatus::Registered;
        $adjustment->created_by = $userId;
        $adjustment->version = 1;

        return $adjustment;
    }

    /**
     * 明細を保存し、在庫を増減する（同じトランザクションの中）。
     *
     * @param  array<int, array{product_id: int, lot_id: int|null, quantity: string}>  $rows
     */
    private function saveDetailsAndAdjust(InventoryAdjustment $adjustment, array $rows): void
    {
        $lines = [];

        foreach (array_values($rows) as $index => $row) {
            $detail = new InventoryAdjustmentDetail;
            $detail->inventory_adjustment_id = $adjustment->getKey();
            $detail->line_no = $index + 1;
            $detail->product_id = $row['product_id'];
            $detail->lot_id = $row['lot_id'];
            $detail->quantity = $row['quantity'];
            $detail->save();

            $lines[] = new StockLine($adjustment->warehouse_id, $row['product_id'], $row['lot_id'], $row['quantity']);
        }

        $this->stock->adjust($lines, $adjustment->getKey(), StockMovementService::occurredAtOn($adjustment->adjustment_date));
    }
}
