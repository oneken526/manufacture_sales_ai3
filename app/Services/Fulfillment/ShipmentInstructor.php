<?php

namespace App\Services\Fulfillment;

use App\Enums\DetailType;
use App\Enums\LotExpiryStatus;
use App\Enums\OrderStatus;
use App\Enums\ShipmentStatus;
use App\Exceptions\FulfillmentException;
use App\Exceptions\StockOperationException;
use App\Models\InventoryAllocation;
use App\Models\Order;
use App\Models\Shipment;
use App\Models\ShipmentDetail;
use App\Support\Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * 出荷指示の登録・修正・取り消し（004b design.html S5・S7・S8・S11、design_shipment.html「出荷指示の登録（受注から）・修正」
 * 「出荷指示の取り消し」）。一括作成（フェーズ5）も、1受注×1倉庫ごとに create() と同じ処理を使う。
 *
 * 出荷指示では在庫は動かず、引当の行の指示数（instructed_quantity）だけが動く（S5 の表）。
 * 指示できるのは引当の行の「指示していない分」まで。期限切れのロットの行に0より大きい数は指示できない（D8。今日で判定）。
 * 棚卸中の倉庫でも止めない（実物を動かさない。004a S8）。
 *
 * ロックの順番は 受注 → 出荷（S11）。新規登録は saveWithDocumentNumber() を一番外にし、受注のロックと引当の行の更新は
 * $afterSave の中で行う（004a S2・003 S2）。受注の数・状況が変わる操作のため、最後に受注の進み具合を決め直す（version を＋1）。
 */
class ShipmentInstructor
{
    use LocksFulfillmentDocuments;

    public const EXPIRED_MESSAGE = '%sのロット %s は期限切れのため出荷できません。出荷指示を取り消し、引当を解除して引き当て直してください。';

    public function __construct(private readonly OrderProgress $progress) {}

    /**
     * その受注・その倉庫の引当の行（ロットごと）。入力の表の行と、保存のときの確かめの両方に使う。
     * 並びは受注の行番号 → ロットの賞味期限（空は最後）→ 引当の行のID。
     *
     * @return Collection<int, InventoryAllocation>  orderDetail.product・inventory.lot.product を読み込み済み
     */
    public function allocationsOf(Order $order, int $warehouseId): Collection
    {
        return InventoryAllocation::query()
            ->whereHas('orderDetail', fn ($detail) => $detail->where('order_id', $order->getKey())->where('detail_type', DetailType::Product->value))
            ->whereHas('inventory', fn ($inventory) => $inventory->where('warehouse_id', $warehouseId))
            ->with(['orderDetail.product', 'inventory.lot.product'])
            ->get()
            ->sort(function (InventoryAllocation $a, InventoryAllocation $b): int {
                $byLine = $a->orderDetail->line_no <=> $b->orderDetail->line_no;

                if ($byLine !== 0) {
                    return $byLine;
                }

                $aExpiry = $a->inventory->lot?->expiry_date?->format('Y-m-d') ?? '9999-12-31';
                $bExpiry = $b->inventory->lot?->expiry_date?->format('Y-m-d') ?? '9999-12-31';

                return [$aExpiry, $a->getKey()] <=> [$bExpiry, $b->getKey()];
            })
            ->values();
    }

    /**
     * 入力の表の行：引当の行ごとに、指示できる数（登録：指示していない分。修正：指示していない分＋この出荷の指示数）と今の指示数。
     *
     * @return Collection<int, array{allocation: InventoryAllocation, instructable: string, current: string}>
     */
    public function formLines(Order $order, int $warehouseId, ?Shipment $shipment = null): Collection
    {
        $current = $shipment === null ? collect() : $this->currentInstructions($shipment);

        return $this->allocationsOf($order, $warehouseId)
            ->map(function (InventoryAllocation $allocation) use ($current) {
                $mine = $current->get($this->pairKey($allocation->order_detail_id, $allocation->inventory_id))?->instructed_quantity ?? '0';

                return [
                    'allocation' => $allocation,
                    'instructable' => bcadd($allocation->uninstructed_quantity, (string) $mine, 2),
                    'current' => bcadd((string) $mine, '0', 2),
                ];
            })
            // 登録では指示できる数が0の行（ほかの出荷で指示済み）を出さない。修正ではこの出荷の行を必ず出す。
            ->filter(fn (array $line) => bccomp($line['instructable'], '0', 2) > 0)
            ->values();
    }

    /**
     * 出荷指示を登録する（受注詳細の「＋ 出荷指示」）。
     *
     * $input：planned_shipment_date・delivery_address_id・note・lines（引当の行のID => 指示数）。
     *
     * @param  array<string, mixed>  $input
     */
    public function create(Order $order, int $warehouseId, array $input, ?int $orderVersion, int $userId): Shipment
    {
        $shipment = new Shipment;
        $shipment->company_id = $order->company_id;
        $shipment->order_id = $order->getKey();
        $shipment->warehouse_id = $warehouseId;
        $shipment->delivery_address_id = $input['delivery_address_id'] ?? null;
        $shipment->planned_shipment_date = $input['planned_shipment_date'];
        $shipment->shipment_date = null;
        $shipment->status = ShipmentStatus::Instructed;
        $shipment->note = $input['note'] ?? null;
        $shipment->created_by = $userId;
        $shipment->version = 1;

        $saved = $shipment->saveWithDocumentNumber(
            CarbonImmutable::parse($input['planned_shipment_date']),
            function (Shipment $saved) use ($order, $warehouseId, $input, $orderVersion): void {
                $locked = $this->lockOrder($order, $orderVersion);
                $this->assertInstructable($locked);
                $this->assertDeliveryAddress($locked, $saved->delivery_address_id);

                $allocations = $this->allocationsOf($locked, $warehouseId)->keyBy('id');
                $today = CarbonImmutable::today();
                // lines が null（一括作成）なら、ロック後の値で、指示していない引当をすべて指示数にする（期限切れのロットの行は入れない）。
                $quantities = ($input['lines'] ?? null) === null
                    ? $this->uninstructedQuantities($allocations, $today)
                    : $this->normalizedQuantities($input['lines'], $allocations);
                $lineNo = 0;

                foreach ($allocations as $allocation) {
                    $quantity = $quantities[$allocation->getKey()] ?? '0.00';

                    if (bccomp($quantity, '0', 2) === 0) {
                        continue;
                    }

                    $this->assertInstructableQuantity($allocation, $quantity, $allocation->uninstructed_quantity, $today);

                    $detail = new ShipmentDetail;
                    $detail->shipment_id = $saved->getKey();
                    $detail->line_no = ++$lineNo;
                    $detail->order_detail_id = $allocation->order_detail_id;
                    $detail->inventory_id = $allocation->inventory_id;
                    $detail->instructed_quantity = $quantity;
                    $detail->quantity = null;
                    $detail->save();

                    $allocation->instructed_quantity = bcadd((string) $allocation->instructed_quantity, $quantity, 2);
                    $allocation->save();
                }

                if ($lineNo === 0) {
                    throw FulfillmentException::because(($input['lines'] ?? null) === null
                        ? $this->nothingToInstructReason($allocations, $today)
                        : '指示数を1行以上入れてください。');
                }

                $this->progress->refresh($locked);
            }
        );

        if (! $saved) {
            throw FulfillmentException::because('出荷番号の採番が他の登録と重複しました。もう一度登録してください。');
        }

        return $shipment;
    }

    /**
     * 出荷指示の一括作成（004b design.html S10、design_shipment.html「出荷指示の一括作成」）。
     *
     * 選んだ受注ごとに（1受注＝1出荷＝1トランザクション。create() と同じ処理）、その倉庫の指示していない引当の行をすべて指示数にして
     * 出荷を作る（届け先は初期値・備考は空。期限切れのロットの行は入れない）。1件が失敗しても次の受注へ進む。
     * version は見ない（ロック後の状態と数で判断する。画面を開いたあとに別の人が指示を作った受注は、理由を残して飛ばす）。
     *
     * @param  array<int, int>  $orderIds
     * @return array{created: array<int, string>, failed: array<int, array{order_no: string, message: string}>}
     */
    public function bulkCreate(array $orderIds, int $warehouseId, string $plannedDate, int $userId): array
    {
        $created = [];
        $failed = [];
        $orders = Order::query()->whereIn('id', $orderIds)->with('customer.deliveryAddresses')->get()->keyBy('id');

        // 見つからない受注（削除された・他社の受注）は黙って捨てず、理由を付けて残す。
        foreach (array_diff($orderIds, $orders->keys()->all()) as $missingId) {
            $failed[] = ['order_no' => 'ID '.$missingId, 'message' => '受注が見つかりません（削除された可能性があります）。'];
        }

        foreach ($orders->sortBy(fn (Order $order) => array_search($order->id, $orderIds, true)) as $order) {
            try {
                $shipment = $this->create($order, $warehouseId, [
                    'planned_shipment_date' => $plannedDate,
                    'delivery_address_id' => $order->delivery_address_id ?? $order->customer?->deliveryAddresses->firstWhere('is_default', true)?->id,
                    'note' => null,
                    'lines' => null,
                ], null, $userId);
                $created[] = $shipment->shipment_no;
            } catch (FulfillmentException|StockOperationException $exception) {
                $failed[] = ['order_no' => $order->order_no, 'message' => $exception->getMessage()];
            } catch (Throwable $exception) {
                // 想定外のエラーは、その受注だけ巻き戻して次へ進む（DB の接続切れだけは止める。S10）。
                $failed[] = ['order_no' => $order->order_no, 'message' => BulkFailure::record($exception)];
            }
        }

        return ['created' => $created, 'failed' => $failed];
    }

    /**
     * 一括作成の画面の「指示する内容」：受注ごとの、その倉庫の「指示していない引当（期限切れのロットを除く）」の行数・合計と、
     * 除いた期限切れの行数。引当の行は対象の受注の分を1回で読む（受注ごとに問い合わせない）。
     *
     * @param  array<int, int>  $orderIds
     * @return array<int, array{lines: int, total: string, expired: int}>  受注ID => 内容
     */
    public function bulkSummaries(array $orderIds, int $warehouseId): array
    {
        $today = CarbonImmutable::today();
        $summaries = array_fill_keys($orderIds, ['lines' => 0, 'total' => '0.00', 'expired' => 0]);

        if ($orderIds === []) {
            return $summaries;
        }

        $allocations = InventoryAllocation::query()
            ->whereHas('orderDetail', fn ($detail) => $detail->whereIn('order_id', $orderIds)->where('detail_type', DetailType::Product->value))
            ->whereHas('inventory', fn ($inventory) => $inventory->where('warehouse_id', $warehouseId))
            ->whereColumn('instructed_quantity', '<', 'quantity')
            ->with(['orderDetail', 'inventory.lot.product'])
            ->get();

        foreach ($allocations as $allocation) {
            $orderId = $allocation->orderDetail->order_id;

            if ($this->isExpired($allocation, $today)) {
                $summaries[$orderId]['expired']++;

                continue;
            }

            $summaries[$orderId]['lines']++;
            $summaries[$orderId]['total'] = bcadd($summaries[$orderId]['total'], $allocation->uninstructed_quantity, 2);
        }

        return $summaries;
    }

    /**
     * 出荷指示を修正する（出荷指示済のとき）。指示数の差を引当の行の指示数に足し引きし、0にした行は出荷明細を消す。
     * この受注・この倉庫の引当の行の新しい行を足すこともできる。
     *
     * @param  array<string, mixed>  $input
     */
    public function update(Shipment $shipment, array $input, int $shipmentVersion): Shipment
    {
        return DB::transaction(function () use ($shipment, $input, $shipmentVersion): Shipment {
            $order = $this->lockOrder($shipment->order_id, null);
            $locked = $this->lockShipment($shipment, $shipmentVersion);
            $this->assertShipmentInstructed($locked);
            $this->assertInstructable($order);
            $this->assertDeliveryAddress($order, $input['delivery_address_id'] ?? null);

            $allocations = $this->allocationsOf($order, $locked->warehouse_id)->keyBy('id');
            $quantities = $this->normalizedQuantities($input['lines'] ?? [], $allocations);
            $current = $this->currentInstructions($locked);
            $today = CarbonImmutable::today();
            $kept = 0;

            foreach ($allocations as $allocation) {
                $detail = $current->get($this->pairKey($allocation->order_detail_id, $allocation->inventory_id));
                $mine = $detail === null ? '0.00' : bcadd((string) $detail->instructed_quantity, '0', 2);
                // 送られなかった行は今の指示数のまま（表に出ていない行を勝手に0にしない）。
                $quantity = $quantities[$allocation->getKey()] ?? $mine;

                if (bccomp($quantity, '0', 2) > 0) {
                    $this->assertInstructableQuantity($allocation, $quantity, bcadd($allocation->uninstructed_quantity, $mine, 2), $today);
                    $kept++;
                }

                $difference = bcsub($quantity, $mine, 2);

                if (bccomp($difference, '0', 2) !== 0) {
                    $allocation->instructed_quantity = bcadd((string) $allocation->instructed_quantity, $difference, 2);
                    $allocation->save();
                }

                if ($detail !== null && bccomp($quantity, '0', 2) === 0) {
                    $detail->delete();
                } elseif ($detail !== null) {
                    $detail->instructed_quantity = $quantity;
                    $detail->save();
                } elseif (bccomp($quantity, '0', 2) > 0) {
                    $new = new ShipmentDetail;
                    $new->shipment_id = $locked->getKey();
                    $new->order_detail_id = $allocation->order_detail_id;
                    $new->inventory_id = $allocation->inventory_id;
                    $new->instructed_quantity = $quantity;
                    $new->quantity = null;
                    $new->line_no = (int) $locked->details()->max('line_no') + 1;
                    $new->save();
                }
            }

            if ($kept === 0) {
                throw FulfillmentException::because('指示数を1行以上入れてください。');
            }

            $this->renumberDetails($locked, $allocations);

            if (! $locked->updateWithVersion([
                'planned_shipment_date' => $input['planned_shipment_date'],
                'delivery_address_id' => $input['delivery_address_id'] ?? null,
                'note' => $input['note'] ?? null,
            ], (int) $locked->version)) {
                throw FulfillmentException::conflict();
            }

            $this->progress->refresh($order);

            return $locked;
        });
    }

    /**
     * 出荷指示を取り消す（出荷指示済のとき）。引当の行の指示数を戻し（引当は受注に残る）、出荷に deleted_by を入れて論理削除する
     * （明細は残す）。在庫は動かない（S8）。
     */
    public function cancel(Shipment $shipment, int $shipmentVersion, int $userId): void
    {
        DB::transaction(function () use ($shipment, $shipmentVersion, $userId): void {
            $order = $this->lockOrder($shipment->order_id, null);
            $locked = $this->lockShipment($shipment, $shipmentVersion);
            $this->assertShipmentInstructed($locked);

            foreach ($locked->details as $detail) {
                $allocation = InventoryAllocation::findFor($detail->order_detail_id, $detail->inventory_id);

                if ($allocation === null) {
                    throw new RuntimeException(sprintf('出荷明細 %d の引当の行が見つかりません。', $detail->getKey()));
                }

                $instructed = bcsub((string) $allocation->instructed_quantity, (string) $detail->instructed_quantity, 2);

                if (bccomp($instructed, '0', 2) < 0) {
                    throw new RuntimeException(sprintf('出荷明細 %d の指示数が、引当の行の指示数と合っていません。', $detail->getKey()));
                }

                $allocation->instructed_quantity = $instructed;
                $allocation->save();
            }

            if (! $locked->updateWithVersion([
                'deleted_by' => $userId,
                'deleted_at' => CarbonImmutable::now(),
            ], (int) $locked->version)) {
                throw FulfillmentException::conflict();
            }

            $this->progress->refresh($order);
        });
    }

    /**
     * 出荷指示を出せる受注か（受注確定のときだけ。完了・作成中・キャンセルは不可。S7）。
     */
    private function assertInstructable(Order $order): void
    {
        if ($order->status !== OrderStatus::Confirmed) {
            throw FulfillmentException::because(sprintf('「%s」の受注には出荷指示を出せません。', $order->status->label()));
        }
    }

    private function assertShipmentInstructed(Shipment $shipment): void
    {
        if ($shipment->status !== ShipmentStatus::Instructed) {
            throw FulfillmentException::because('この出荷はすでに確定しています。');
        }
    }

    /**
     * 届け先は受注の得意先の納品先だけ（空＝得意先の住所）。customer_delivery_addresses は company_id を持たないため得意先を経由する。
     */
    private function assertDeliveryAddress(Order $order, mixed $deliveryAddressId): void
    {
        if ($deliveryAddressId === null || $deliveryAddressId === '') {
            return;
        }

        if (! $order->customer->deliveryAddresses()->whereKey((int) $deliveryAddressId)->exists()) {
            throw FulfillmentException::because('届け先は、この受注の得意先の納品先から選んでください。');
        }
    }

    /**
     * 1行の指示数の誤り（無ければ null）：指示できる数以下・小数の決まり・期限切れのロットでない（今日で判定。D8）。
     *
     * 画面の入力チェック（FormRequest。開いたときの値で、その行の赤い文字にする）と、ロック後の確かめ
     * （assertInstructableQuantity）が同じ判定を使う。0 の行は呼ばない（指示しない行）。
     */
    public function lineError(InventoryAllocation $allocation, string $quantity, string $instructable, CarbonImmutable $today): ?string
    {
        $product = $allocation->orderDetail->product;

        // 期限切れのロットは数にかかわらず指示できないため、先に見る。
        if ($this->isExpired($allocation, $today)) {
            return sprintf(self::EXPIRED_MESSAGE, $allocation->orderDetail->product_name, $allocation->inventory->lot->lot_no);
        }

        if (bccomp($quantity, $instructable, 2) > 0) {
            return sprintf('指示数が、指示できる数（%s）を超えています。', Decimal::formatQuantity($instructable));
        }

        if (! QuantityRules::isAllowed($product, $quantity)) {
            return QuantityRules::message($product);
        }

        return null;
    }

    /**
     * ロック後の値で1行の指示数を確かめる。ここで止まるのは、画面を開いたあとに引当・ロットの状態が変わったとき
     * （開いたときの値の誤りは FormRequest が行の赤い文字で返す）なので、行が分かる形で上部の帯に返す。
     * 期限切れの文は商品とロットを含むため、そのまま返す。
     */
    private function assertInstructableQuantity(InventoryAllocation $allocation, string $quantity, string $instructable, CarbonImmutable $today): void
    {
        $error = $this->lineError($allocation, $quantity, $instructable, $today);

        if ($error === null) {
            return;
        }

        throw FulfillmentException::because($this->isExpired($allocation, $today)
            ? $error
            : sprintf('行 %d（%s）：%s画面を開き直してください。', $allocation->orderDetail->line_no, $allocation->orderDetail->product_name, $error));
    }

    /**
     * 送られた指示数（引当の行のID => 数）を小数2桁の文字列にする。この受注・この倉庫の引当の行ではないIDがあれば拒否する。
     *
     * @param  array<int|string, mixed>  $lines
     * @param  Collection<int, InventoryAllocation>  $allocations
     * @return array<int, string>
     */
    private function normalizedQuantities(array $lines, Collection $allocations): array
    {
        $quantities = [];

        foreach ($lines as $allocationId => $line) {
            if (! $allocations->has((int) $allocationId)) {
                throw FulfillmentException::because('この受注・この倉庫の引当ではない行が送られました。画面を開き直してください。');
            }

            $value = is_array($line) ? ($line['quantity'] ?? null) : $line;
            $value = $value === null || $value === '' ? '0' : (string) $value;

            if (! QuantityRules::isWellFormed($value)) {
                throw FulfillmentException::because('指示数は0以上の数（小数2桁まで）で入力してください。');
            }

            $quantities[(int) $allocationId] = bcadd($value, '0', 2);
        }

        return $quantities;
    }

    /**
     * 一括作成の指示数：指示していない分が0より大きく、期限切れのロットでない引当の行の、指示していない分すべて。
     *
     * @param  Collection<int, InventoryAllocation>  $allocations
     * @return array<int, string>
     */
    private function uninstructedQuantities(Collection $allocations, CarbonImmutable $today): array
    {
        $quantities = [];

        foreach ($allocations as $allocation) {
            if (bccomp($allocation->uninstructed_quantity, '0', 2) > 0 && ! $this->isExpired($allocation, $today)) {
                $quantities[$allocation->getKey()] = $allocation->uninstructed_quantity;
            }
        }

        return $quantities;
    }

    /**
     * 一括作成で1行も指示できなかった理由。
     *
     * @param  Collection<int, InventoryAllocation>  $allocations
     */
    private function nothingToInstructReason(Collection $allocations, CarbonImmutable $today): string
    {
        $uninstructed = $allocations->filter(fn (InventoryAllocation $allocation) => bccomp($allocation->uninstructed_quantity, '0', 2) > 0);

        return $uninstructed->isNotEmpty() && $uninstructed->every(fn (InventoryAllocation $allocation) => $this->isExpired($allocation, $today))
            ? '指示していない引当がすべて期限切れのロットのため、出荷指示を作れません。'
            : 'この倉庫に指示していない引当がありません（ほかの人が指示を作った・引当を外した可能性があります）。';
    }

    private function isExpired(InventoryAllocation $allocation, CarbonImmutable $today): bool
    {
        return $allocation->inventory->lot?->expiryStatus($today) === LotExpiryStatus::Expired;
    }

    /**
     * この出荷の明細（「受注明細ID-在庫ID」 => 出荷明細）。
     *
     * @return Collection<string, ShipmentDetail>
     */
    private function currentInstructions(Shipment $shipment): Collection
    {
        return $shipment->details()->get()->keyBy(fn (ShipmentDetail $detail) => $this->pairKey($detail->order_detail_id, $detail->inventory_id));
    }

    private function pairKey(int $orderDetailId, int $inventoryId): string
    {
        return $orderDetailId.'-'.$inventoryId;
    }

    /**
     * 出荷明細の行番号を、引当の行の並び（受注の行番号 → ロット）に合わせて1から振り直す。
     * UNIQUE(shipment_id, line_no) とぶつからないよう、いったん使われない範囲へ退避してから確定値を書く（DocumentDetailSync と同じ考え方）。
     *
     * @param  Collection<int, InventoryAllocation>  $allocations
     */
    public function renumberDetails(Shipment $shipment, Collection $allocations): void
    {
        $offset = 1000000;
        ShipmentDetail::query()->where('shipment_id', $shipment->getKey())->update(['line_no' => DB::raw('line_no + '.$offset)]);

        $order = $allocations->values()->mapWithKeys(fn (InventoryAllocation $allocation, int $index) => [
            $this->pairKey($allocation->order_detail_id, $allocation->inventory_id) => $index,
        ]);

        $details = $shipment->details()->get()->sortBy(fn (ShipmentDetail $detail) => [
            $order->get($this->pairKey($detail->order_detail_id, $detail->inventory_id), PHP_INT_MAX),
            $detail->getKey(),
        ])->values();

        foreach ($details as $index => $detail) {
            $detail->line_no = $index + 1;
            $detail->save();
        }
    }
}
