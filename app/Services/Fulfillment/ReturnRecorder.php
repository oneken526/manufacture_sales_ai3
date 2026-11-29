<?php

namespace App\Services\Fulfillment;

use App\Enums\InventoryDocumentStatus;
use App\Enums\InventoryReferenceType;
use App\Enums\ReturnCondition;
use App\Enums\ReturnReason;
use App\Enums\ShipmentStatus;
use App\Enums\WarehouseType;
use App\Exceptions\FulfillmentException;
use App\Exceptions\StockOperationException;
use App\Models\ReturnSlip;
use App\Models\ReturnSlipDetail;
use App\Models\Shipment;
use App\Models\ShipmentDetail;
use App\Models\Warehouse;
use App\Services\Inventory\StockLine;
use App\Services\Inventory\StockMovementService;
use App\Services\Inventory\StocktakeCutoff;
use App\Support\Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * 返品の登録・取り消し（004b design.html S9・S11 / D10、design_return.html）。
 *
 * 返品は登録した時点で在庫に入る1段階の伝票で、1つの出荷に対して登録する。明細ごとに良品（通常の倉庫）・不良品（不良品の倉庫）を
 * 選び、ロットは出荷明細の在庫の行から決まる（元のロットへ戻す）。元の受注は変えない（出荷済数を減らさない。受注は完了のまま）。
 *
 * 返品は受注をロックしない。出荷をロックし、ロック後の値で返品できる数（確定数 − 取り消していない返品の合計）を確かめる
 * （出荷確定の取り消しも出荷をロックして返品の有無を確かめるため、両者が出荷の行で順番に並ぶ。S11）。
 */
class ReturnRecorder
{
    use LocksFulfillmentDocuments;

    public function __construct(private readonly StockMovementService $stock) {}

    /**
     * 不良品のときの入れる倉庫の初期値：元の出荷倉庫と同じ拠点の、有効な不良品の倉庫のうちコードの若いもの（無ければ null）。
     */
    public static function defaultDefectiveWarehouseId(Warehouse $shipmentWarehouse): ?int
    {
        return Warehouse::query()
            ->where('warehouse_type', WarehouseType::Defective->value)
            ->where('is_active', true)
            ->where('office_id', $shipmentWarehouse->office_id)
            ->orderBy('code')
            ->value('id');
    }

    /**
     * 返品できる数 ＝ 確定数 − 取り消していない返品の合計（DB の今の値）。
     */
    public static function returnableQuantity(ShipmentDetail $detail): string
    {
        return $detail->returnableQuantity();
    }

    /**
     * 返品する数が空・0か（その行は返品しない）。0 と見なすのは正しい形の 0（「0」「0.00」など）だけで、
     * 「0.001」のような小数3桁は空として飛ばさず、lineError() の形のエラーにする。
     */
    public static function isBlankQuantity(mixed $quantity): bool
    {
        return $quantity === null || $quantity === ''
            || (QuantityRules::isWellFormed($quantity) && bccomp((string) $quantity, '0', 2) === 0);
    }

    /**
     * 返品の1行の確かめ（数を入れた行。design_return.html「入力項目（明細）」）。画面の入力チェック（StoreReturnRequest）と
     * 登録（出荷をロックしたあとの値で確かめ直す）が同じ判定・同じ文を使う。問題が無ければ null。
     *
     * @return array{field: string, message: string}|null  field は quantity・condition・warehouse_id のどれか
     */
    public static function lineError(ShipmentDetail $detail, string $quantity, ?ReturnCondition $condition, ?Warehouse $warehouse): ?array
    {
        // 0より大きい小数2桁までの数（マイナス・指数表記などは受け付けない）。
        if (! QuantityRules::isWellFormed($quantity) || bccomp($quantity, '0', 2) <= 0) {
            return ['field' => 'quantity', 'message' => '返品する数は0より大きい数（小数2桁まで）で入力してください。'];
        }

        $returnable = $detail->returnableQuantity();

        if (bccomp($quantity, $returnable, 2) > 0) {
            return ['field' => 'quantity', 'message' => sprintf('返品できる数（%s）より多くは返品できません。', Decimal::formatQuantity($returnable))];
        }

        if (! QuantityRules::isAllowed($detail->orderDetail?->product, $quantity)) {
            return ['field' => 'quantity', 'message' => QuantityRules::message($detail->orderDetail?->product)];
        }

        if ($condition === null) {
            return ['field' => 'condition', 'message' => '良品か不良品かを選んでください。'];
        }

        if ($warehouse === null) {
            return ['field' => 'warehouse_id', 'message' => '入れる倉庫を選んでください。'];
        }

        if ($warehouse->warehouse_type !== $condition->warehouseType()) {
            return ['field' => 'warehouse_id', 'message' => '良品は通常の倉庫、不良品は不良品の倉庫を選んでください。'];
        }

        return null;
    }

    /**
     * 返品を登録する。$data：return_date・reason・note・lines（出荷明細のID => [quantity, condition, warehouse_id]）。
     *
     * @param  array<string, mixed>  $data
     */
    public function register(Shipment $shipment, array $data, int $userId): ReturnSlip
    {
        $return = new ReturnSlip;
        $return->company_id = $shipment->company_id;
        $return->shipment_id = $shipment->getKey();
        $return->return_date = $data['return_date'];
        $return->reason = ReturnReason::from((int) $data['reason']);
        $return->note = $data['note'] ?? null;
        $return->status = InventoryDocumentStatus::Registered;
        $return->created_by = $userId;
        $return->version = 1;

        $saved = $return->saveWithDocumentNumber(
            CarbonImmutable::parse($data['return_date']),
            fn (ReturnSlip $saved) => $this->saveDetailsAndReceive($saved, $shipment, $data)
        );

        if (! $saved) {
            throw StockOperationException::registrationConflict('返品番号の採番が他の登録と重複しました。もう一度登録してください。');
        }

        return $return;
    }

    /**
     * 返品を取り消す（登録済のとき）。逆向きの返品入庫の行を追記して在庫を戻す（004a の reverse のまま。減らしたあとの有効在庫が
     * マイナスになる行があれば拒否・棚卸中の倉庫は止まる）。最後に確定した棚卸の開始より前に登録した返品は取り消せない。
     */
    public function cancel(ReturnSlip $return, int $expectedVersion, int $userId): void
    {
        DB::transaction(function () use ($return, $expectedVersion, $userId): void {
            $this->lockShipment(Shipment::withTrashed()->findOrFail($return->shipment_id)->getKey(), null);

            if (! $return->isCancellable()) {
                throw FulfillmentException::because('この返品はすでに取り消されています。');
            }

            foreach ($return->details()->with('warehouse')->get()->pluck('warehouse')->unique('id') as $warehouse) {
                $error = StocktakeCutoff::cancelError($warehouse, $return->created_at);

                if ($error !== null) {
                    throw FulfillmentException::because($error);
                }
            }

            $cancelledAt = CarbonImmutable::now();

            if (! $return->updateWithVersion([
                'status' => InventoryDocumentStatus::Cancelled,
                'cancelled_by' => $userId,
                'cancelled_at' => $cancelledAt,
            ], $expectedVersion)) {
                throw FulfillmentException::conflict();
            }

            $this->stock->reverse(InventoryReferenceType::SalesReturn, $return->getKey(), $cancelledAt);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function saveDetailsAndReceive(ReturnSlip $return, Shipment $shipment, array $data): void
    {
        $locked = $this->lockShipment($shipment, null);

        if ($locked->status !== ShipmentStatus::Shipped) {
            throw FulfillmentException::because('出荷済の出荷だけ返品できます。');
        }

        $returnDate = CarbonImmutable::parse($data['return_date'])->startOfDay();

        if ($returnDate->greaterThan(CarbonImmutable::today())) {
            throw FulfillmentException::because('返品日は今日以前の日付にしてください。');
        }

        if ($locked->shipment_date !== null && $returnDate->lt($locked->shipment_date)) {
            throw FulfillmentException::because('返品日は元の出荷日以降の日付にしてください。');
        }

        $details = $locked->details()->with(['orderDetail.product', 'inventory', 'returnDetails.returnSlip'])->get()->keyBy('id');
        $lineNo = 0;
        $stockLines = [];

        foreach ($data['lines'] ?? [] as $detailId => $line) {
            $quantity = is_array($line) ? ($line['quantity'] ?? null) : null;

            if (self::isBlankQuantity($quantity)) {
                continue;
            }

            $detail = $details->get((int) $detailId);

            if ($detail === null) {
                throw FulfillmentException::because('この出荷の明細ではない行が送られました。画面を開き直してください。');
            }

            $condition = ReturnCondition::tryFrom((int) ($line['condition'] ?? 0));
            $warehouse = Warehouse::query()->whereKey((int) ($line['warehouse_id'] ?? 0))->where('is_active', true)->first();
            $error = self::lineError($detail, (string) $quantity, $condition, $warehouse);

            if ($error !== null) {
                throw FulfillmentException::because(sprintf('行 %d（%s）：%s', $detail->line_no, $detail->orderDetail->product_name, $error['message']));
            }

            $quantity = bcadd((string) $quantity, '0', 2);

            $cutoff = StocktakeCutoff::dateError($warehouse, $returnDate);

            if ($cutoff !== null) {
                throw FulfillmentException::because($cutoff);
            }

            $returnDetail = new ReturnSlipDetail;
            $returnDetail->return_id = $return->getKey();
            $returnDetail->line_no = ++$lineNo;
            $returnDetail->shipment_detail_id = $detail->getKey();
            $returnDetail->condition = $condition;
            $returnDetail->warehouse_id = $warehouse->getKey();
            $returnDetail->quantity = $quantity;
            $returnDetail->save();

            // 入れ先は「入れる倉庫×商品×元のロット」。同じ組み合わせの行が2つになるときは1行にまとめて渡す（004a の重複の確認に合わせる）。
            $inventory = $detail->inventory;
            $key = StockLine::keyOf($warehouse->getKey(), $inventory->product_id, $inventory->lot_id);
            $stockLines[$key] = [$warehouse->getKey(), $inventory->product_id, $inventory->lot_id, bcadd($stockLines[$key][3] ?? '0', $quantity, 2)];
        }

        if ($lineNo === 0) {
            throw FulfillmentException::because('返品する数を入れてください。');
        }

        // 在庫に入れる（区分9 返品入庫・関連元7 返品。在庫の行が無ければ作る。棚卸中の倉庫なら止まる）。
        $this->stock->returnReceive(
            array_values(array_map(fn (array $line) => StockLine::increase(...$line), $stockLines)),
            $return->getKey(),
            StockMovementService::occurredAtOn($returnDate)
        );
    }
}
