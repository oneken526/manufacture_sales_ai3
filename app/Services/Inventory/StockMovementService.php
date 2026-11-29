<?php

namespace App\Services\Inventory;

use App\Enums\InventoryReferenceType;
use App\Enums\InventoryTransactionType;
use App\Enums\LotExpiryStatus;
use App\Exceptions\StockOperationException;
use App\Models\Inventory;
use App\Models\InventoryTransaction;
use App\Models\Lot;
use App\Models\Product;
use App\Models\Stocktake;
use App\Models\Warehouse;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use LogicException;
use RuntimeException;

/**
 * 在庫を動かす共通のサービス（004a design.html S2・S3・S4・S8）。
 *
 * 在庫の数（inventories.actual_quantity / allocated_quantity）を変えてよいのはこのサービスだけ。
 * 004a の4つの伝票（入庫・在庫調整・移動・棚卸）も、004b の引当・出荷・返品も、ここを通す。
 *
 * 1回の呼び出しで次の6段を行う（S2「サービスが1回の呼び出しで行うこと」）。
 *   1. 動かす倉庫の行を共有ロックで読み、実施中の棚卸が無いことを確かめる（S8）
 *   2. 「商品×倉庫×ロット」の在庫の行を用意する（無ければ作り、削除済みなら生き返らせる。S4）
 *   3. 在庫の行をIDの昇順に lockForUpdate() で読み直す（逆の順で取り合うとデッドロックになるため）
 *   4. ロックしたあとの値で、減らしたあとの有効在庫が0以上かを確かめる
 *   5. 数を更新する
 *   6. 在庫の履歴に符号付きで1行ずつ追記する（S3）
 *
 * トランザクションは呼び出す側（伝票の保存）が開く。このサービスは自分でトランザクションを開かず、
 * コミットもしない。伝票の保存と在庫の更新が、すべて成功するか、すべて元に戻るかのどちらかになる。
 * 業務エラー（在庫不足・棚卸中）は StockOperationException で返し、呼び出し側のトランザクションを巻き戻す。
 *
 * 入口は「何のために動かすか」ごとに分け、区分・関連元などの決まりは StockMovementKind の表に置く。
 *
 * 004b で引当（allocate）・引当解除（release）・出荷確定（ship）・返品入庫（returnReceive）と、引当の前に在庫の行を
 * ロックして読む lockAllocatable() を足した（004b design.html S6）。有効在庫を確かめる入口（棚卸の確定以外）は、
 * 更新したあとの実在庫・引当残数がマイナスにならないことも確かめる（004a の入口では有効在庫の確認が先に働くため、結果は変わらない）。
 * 1回の呼び出しで1つの在庫の行に区分の違う2行を書けるのは、出荷確定とその取り消しだけ（数の確認と更新は在庫の行ごとに
 * 2行を合わせた結果で1回行う）。履歴の created_by にはログイン中の人を入れる（004b design.html S6）。
 */
class StockMovementService
{
    /**
     * 入庫（区分1・関連元4）。行はすべて増やす向き。
     *
     * @param  array<int, StockLine>  $lines
     * @return Collection<int, InventoryTransaction>  渡した行と同じ順の、追記した履歴
     */
    public function receive(array $lines, int $receiptId, CarbonInterface $occurredAt): Collection
    {
        return $this->moveBy(StockMovementKind::Receipt, $lines, $receiptId, $occurredAt);
    }

    /**
     * 在庫調整（区分5・関連元3）。行ごとに増・減のどちらも渡せる。移動差異の調整もここを通す。
     *
     * @param  array<int, StockLine>  $lines
     * @return Collection<int, InventoryTransaction>
     */
    public function adjust(array $lines, int $adjustmentId, CarbonInterface $occurredAt): Collection
    {
        return $this->moveBy(StockMovementKind::Adjustment, $lines, $adjustmentId, $occurredAt);
    }

    /**
     * 移動の出庫（区分6・関連元5）。移動元の行を減らす向きで渡す。
     *
     * @param  array<int, StockLine>  $lines
     * @return Collection<int, InventoryTransaction>
     */
    public function transferOut(array $lines, int $transferId, CarbonInterface $occurredAt): Collection
    {
        return $this->moveBy(StockMovementKind::TransferOut, $lines, $transferId, $occurredAt);
    }

    /**
     * 移動の着荷（区分7・関連元5）。移動先の行へ「出した数」を増やす向きで渡す（差は在庫調整で減らす）。
     *
     * @param  array<int, StockLine>  $lines
     * @return Collection<int, InventoryTransaction>
     */
    public function transferIn(array $lines, int $transferId, CarbonInterface $occurredAt): Collection
    {
        return $this->moveBy(StockMovementKind::TransferIn, $lines, $transferId, $occurredAt);
    }

    /**
     * 棚卸の確定（区分8・関連元6）。差（数えた数 − 帳簿の数）を符号付きで、帳簿の数を expectedActual に入れて渡す。
     *
     * 有効在庫の確認と棚卸中の確認はしない（数えた数を正とする。棚卸中の停止はこの棚卸自身に効かせない。S8）。
     * ロックしたあとの実在庫が帳簿の数と一致しなければ、不具合として RuntimeException で巻き戻す。
     *
     * @param  array<int, StockLine>  $lines
     * @return Collection<int, InventoryTransaction>
     */
    public function applyStocktake(array $lines, int $stocktakeId, CarbonInterface $occurredAt): Collection
    {
        return $this->moveBy(StockMovementKind::Stocktake, $lines, $stocktakeId, $occurredAt);
    }

    /**
     * 引当（区分3・関連元1 受注。004b design.html S6）。行はすべて増やす向き（引当残数を増やす）。
     * 棚卸中でも止めない。減らしたあとの有効在庫がマイナスになれば StockOperationException（insufficientStock）。
     *
     * 同じ受注に同じ商品・同じ倉庫の行が2つあるときは、受注明細の行ごとに呼ぶ（1回の呼び出しの中で同じ在庫の行が重ならない）。
     *
     * @param  array<int, StockLine>  $lines
     * @return Collection<int, InventoryTransaction>
     */
    public function allocate(array $lines, int $orderId, CarbonInterface $occurredAt): Collection
    {
        return $this->moveBy(StockMovementKind::Allocate, $lines, $orderId, $occurredAt);
    }

    /**
     * 引当解除（区分4・関連元1 受注。004b design.html S6）。行はすべて減らす向き（引当残数を減らす）。
     * 棚卸中でも止めない。引当残数がマイナスになれば StockOperationException（allocatedWouldGoNegative）。
     * reverse() は使わない（関連元の行をすべて戻し、棚卸中に止まるため。行ごと・一部の解除に合わない）。
     *
     * @param  array<int, StockLine>  $lines
     * @return Collection<int, InventoryTransaction>
     */
    public function release(array $lines, int $orderId, CarbonInterface $occurredAt): Collection
    {
        return $this->moveBy(StockMovementKind::Release, $lines, $orderId, $occurredAt);
    }

    /**
     * 出荷確定（関連元2 出荷。004b design.html S6 / D12）。行は減らす向き（確定数）で、1つの在庫の行に1行。
     *
     * 1つの在庫の行に「区分2 出庫（実在庫 −）」と「区分4 引当解除（引当残数 −）」の2行の履歴を書く（004a D13
     * 「実在庫は区分1・2・5〜9、引当残数は区分3・4 の合計で再現できる」を崩さないため）。数の確認と更新は2行を合わせた結果で
     * 1回行う（有効在庫は変わらない）。棚卸中の倉庫では止まる。実在庫・引当残数がマイナスになれば StockOperationException。
     * 同じ在庫の行を指す出荷明細が2行あるときは、呼び出し側が1行にまとめて渡す。
     *
     * @param  array<int, StockLine>  $lines
     * @return Collection<int, InventoryTransaction>  渡した行ごとに [出庫, 引当解除] の順の、追記した履歴
     */
    public function ship(array $lines, int $shipmentId, CarbonInterface $occurredAt): Collection
    {
        $this->assertInTransaction();

        $movements = [];

        foreach (array_values($lines) as $line) {
            $this->assertEntryLine(StockMovementKind::Ship, $line);

            $movements[] = ['line' => $line, 'type' => InventoryTransactionType::Issue, 'reversal_of_id' => null];
            $movements[] = ['line' => $line, 'type' => InventoryTransactionType::Release, 'reversal_of_id' => null];
        }

        // 「1つの在庫の行に1つの出荷の行」（2行に広げる前に確かめる）。
        $this->assertNoDuplicateLines(array_values($lines));

        return $this->move(
            $movements,
            StockMovementKind::Ship->referenceType(),
            $shipmentId,
            $occurredAt,
            stopsDuringStocktake: StockMovementKind::Ship->stopsDuringStocktake(),
            availabilityError: fn (Inventory $inventory, string $available, string $required) => StockOperationException::insufficientStock($inventory, $available, $required),
            checksNegative: StockMovementKind::Ship->checksNegative(),
        );
    }

    /**
     * 返品入庫（区分9・関連元7 返品。004b design.html S6・S9）。行はすべて増やす向き（実在庫を増やす）。
     * 在庫の行が無ければ作る（004a S4）。棚卸中の倉庫では止まる。
     *
     * @param  array<int, StockLine>  $lines
     * @return Collection<int, InventoryTransaction>
     */
    public function returnReceive(array $lines, int $returnId, CarbonInterface $occurredAt): Collection
    {
        return $this->moveBy(StockMovementKind::ReturnReceipt, $lines, $returnId, $occurredAt);
    }

    /**
     * 引当の前に、その倉庫×商品の引き当てられる在庫をロックして読む（004b design.html S4・S6）。
     *
     * 004a と同じ順（倉庫の共有ロック → 在庫の行の悲観ロックをIDの昇順）でその倉庫×商品の行をすべてロックし、
     * 引き当てられる行だけを引当の順番（S4・D5）に並べて返す：
     *   - 不良品の倉庫は対象外（空を返す）。無効にした倉庫は対象（受注確定のときに選んであった倉庫のため）
     *   - 期限切れのロットを除く（Lot::expiryStatus()。$today で判定。期限間近は対象）
     *   - 有効在庫（実在庫 − 引当残数）が0以下の行を除く
     *   - 並び：賞味期限の昇順 → 賞味期限が空のロットは最初の入庫日の古い順 → ロットIDの昇順（期限のあるロットが先）
     * 引当のサービスはロック後の値（available_quantity）で取る数を決めてから allocate() を呼ぶ（同じトランザクションの
     * 中なので、allocate() の2回目のロックはそのまま通る）。在庫の行は作らない（無ければ引き当てる在庫が無い）。
     *
     * @return Collection<int, Inventory>  lot（と lot.product）を読み込み済み
     */
    public function lockAllocatable(int $warehouseId, int $productId, ?CarbonInterface $today = null): Collection
    {
        $this->assertInTransaction();

        $warehouse = Warehouse::query()->whereKey($warehouseId)->sharedLock()->first();

        if ($warehouse === null) {
            throw new LogicException('自社の倉庫ではないIDが渡されました: '.$warehouseId);
        }

        if ($warehouse->isDefective()) {
            return new Collection;
        }

        $ids = Inventory::query()
            ->where('warehouse_id', $warehouseId)
            ->where('product_id', $productId)
            ->orderBy('id')
            ->pluck('id')
            ->all();

        if ($ids === []) {
            return new Collection;
        }

        $locked = new EloquentCollection(array_values($this->lockInventories($ids)));
        $locked->load('lot.product');

        return $locked
            ->filter(fn (Inventory $inventory) => bccomp($inventory->available_quantity, '0', 2) > 0)
            ->filter(fn (Inventory $inventory) => $inventory->lot === null || $inventory->lot->expiryStatus($today) !== LotExpiryStatus::Expired)
            ->sort(function (Inventory $a, Inventory $b): int {
                // ロット無し（ロット管理しない商品）は行が1つのため、順番は無い。
                $aExpiry = $a->lot?->expiry_date?->format('Y-m-d');
                $bExpiry = $b->lot?->expiry_date?->format('Y-m-d');

                if ($aExpiry !== null && $bExpiry !== null && $aExpiry !== $bExpiry) {
                    return strcmp($aExpiry, $bExpiry);
                }

                if (($aExpiry === null) !== ($bExpiry === null)) {
                    return $aExpiry === null ? 1 : -1;
                }

                if ($aExpiry === null) {
                    $aReceived = $a->lot?->first_received_date?->format('Y-m-d') ?? '';
                    $bReceived = $b->lot?->first_received_date?->format('Y-m-d') ?? '';

                    if ($aReceived !== $bReceived) {
                        return strcmp($aReceived, $bReceived);
                    }
                }

                return ($a->lot_id ?? 0) <=> ($b->lot_id ?? 0);
            })
            ->values();
    }

    /**
     * 取り消し（S3・S7）。渡した関連元の履歴の行ごとに、同じ区分・同じ関連元で数量の符号を逆にした行を
     * 追記し、reversal_of_id に元の行のIDを入れる。元の行は書き換えない。
     *
     * 対象は「取り消しの行ではなく、まだ取り消されていない行」。棚卸中の倉庫では止まり、取り消すと
     * 有効在庫がマイナスになる行があれば StockOperationException（cancelWouldGoNegative）で巻き戻す。
     * 呼び出し側は、伝票の version を確かめて状態を取消済にする更新と同じトランザクションで呼ぶ。
     *
     * 004b の出荷確定の取り消しもこれを使う。出荷は1つの在庫の行に区分の違う2行（出庫・引当解除）があるため、
     * 数の確認と更新は在庫の行ごとに2行を合わせた結果で1回行い、履歴は元の行ごとに逆向きの行を書く（004b design.html S6）。
     * 受注（引当・引当解除）は取り消さない（引当解除は release()、引当は allocate() で行う）。
     *
     * @return Collection<int, InventoryTransaction>  追記した取り消しの行
     */
    public function reverse(InventoryReferenceType $referenceType, int $referenceId, CarbonInterface $occurredAt): Collection
    {
        $this->assertInTransaction();

        if ($referenceType === InventoryReferenceType::Stocktake) {
            throw new LogicException('棚卸の確定は取り消せません（間違えた数は在庫調整で直す）。');
        }

        if ($referenceType === InventoryReferenceType::Order) {
            throw new LogicException('受注の引当は取り消しで戻しません（引当解除は release() を使う）。');
        }

        $originals = InventoryTransaction::query()
            ->with('inventory')
            ->where('reference_type', $referenceType->value)
            ->where('reference_id', $referenceId)
            ->whereNull('reversal_of_id')
            ->whereDoesntHave('reversedBy')
            ->orderBy('id')
            ->get();

        $movements = $originals->map(fn (InventoryTransaction $original) => [
            'line' => new StockLine(
                $original->inventory->warehouse_id,
                $original->inventory->product_id,
                $original->inventory->lot_id,
                bcmul((string) $original->quantity, '-1', 2),
            ),
            'type' => $original->transaction_type,
            'reversal_of_id' => $original->getKey(),
        ])->all();

        return $this->move(
            $movements,
            $referenceType,
            $referenceId,
            $occurredAt,
            stopsDuringStocktake: true,
            availabilityError: fn (Inventory $inventory) => StockOperationException::cancelWouldGoNegative($referenceType, $inventory),
            checksNegative: true,
        );
    }

    /**
     * 在庫の行だけを用意する（数は動かさず、履歴も書かない。S4）。行が無ければ作り、削除済みなら生き返らせる。
     *
     * 移動の出庫で、移動先の在庫の行を数0で用意するために使う（移動中の数を在庫一覧で出す行。design_transfer.html）。
     * 移動先が棚卸中でも出庫はできるため、棚卸中の確認はしない。StockLine の数は使わない。
     *
     * @param  array<int, StockLine>  $lines
     * @return array<string, int> 行のキー（StockLine::key()）=> 在庫ID
     */
    public function prepareRows(array $lines): array
    {
        $this->assertInTransaction();

        if ($lines === []) {
            return [];
        }

        $this->assertNoDuplicateLines($lines);
        $warehouses = $this->lockWarehouses($lines);
        $this->assertLotRules($lines);

        return $this->prepareInventories($lines, $warehouses);
    }

    /**
     * 履歴の発生日時：伝票の日付 ＋ 今の時刻（S3）。着荷確定は入力した着荷日を渡す。取り消し・棚卸の確定は、その操作の日時を渡す。
     */
    public static function occurredAtOn(CarbonInterface $date): CarbonImmutable
    {
        $now = CarbonImmutable::now();

        return CarbonImmutable::instance($date)->setTime($now->hour, $now->minute, $now->second);
    }

    /**
     * 入口ごとの決まり（StockMovementKind）で行を検査してから、共通の処理へ渡す。
     *
     * @param  array<int, StockLine>  $lines
     * @return Collection<int, InventoryTransaction>
     */
    private function moveBy(StockMovementKind $kind, array $lines, int $referenceId, CarbonInterface $occurredAt): Collection
    {
        $this->assertInTransaction();

        $movements = [];

        foreach (array_values($lines) as $line) {
            $this->assertEntryLine($kind, $line);

            $movements[] = ['line' => $line, 'type' => $kind->transactionType(), 'reversal_of_id' => null];
        }

        return $this->move(
            $movements,
            $kind->referenceType(),
            $referenceId,
            $occurredAt,
            stopsDuringStocktake: $kind->stopsDuringStocktake(),
            availabilityError: $kind->checksAvailability()
                ? fn (Inventory $inventory, string $available, string $required) => StockOperationException::insufficientStock($inventory, $available, $required)
                : null,
            checksNegative: $kind->checksNegative(),
        );
    }

    /**
     * 6段の共通の処理（クラスの説明を参照）。
     *
     * $availabilityError は、減らしたあとの有効在庫がマイナスのときに投げる例外を作る。null なら確かめない。
     * $checksNegative は、更新したあとの実在庫・引当残数がマイナスにならないことを確かめるか（棚卸の確定だけ false）。
     *
     * @param  array<int, array{line: StockLine, type: InventoryTransactionType, reversal_of_id: int|null}>  $movements
     * @param  (callable(Inventory, string, string): StockOperationException)|null  $availabilityError
     * @return Collection<int, InventoryTransaction>
     */
    private function move(
        array $movements,
        InventoryReferenceType $referenceType,
        int $referenceId,
        CarbonInterface $occurredAt,
        bool $stopsDuringStocktake,
        ?callable $availabilityError,
        bool $checksNegative,
    ): Collection {
        if ($movements === []) {
            return new Collection;
        }

        $lines = array_map(fn (array $movement) => $movement['line'], $movements);
        // 同じ在庫の行・同じ区分の行は1回の呼び出しに1つ（区分の違う2行を持てるのは出荷確定とその取り消し）。
        $this->assertNoDuplicateMovements($movements);

        // 1. 倉庫の確認（共有ロック）と棚卸中の確認。
        $warehouses = $this->lockWarehouses($lines);

        if ($stopsDuringStocktake) {
            $this->assertNoStocktakeInProgress(array_keys($warehouses));
        }

        $this->assertLotRules($lines);

        // 2. 在庫の行の用意（無ければ作る・削除済みなら生き返らせる）。同じ在庫の行の2行は1つにまとめて用意する。
        $inventoryIds = $this->prepareInventories($this->uniqueLines($lines), $warehouses);

        // 3. 悲観ロック（在庫の行のIDの昇順）。
        $locked = $this->lockInventories(array_values($inventoryIds));

        // 処理の順もIDの昇順にそろえる（数の更新・履歴の追記の順がロックの順と同じになる）。
        $order = array_keys($movements);
        usort($order, fn (int $a, int $b) => $inventoryIds[$movements[$a]['line']->key()] <=> $inventoryIds[$movements[$b]['line']->key()]);

        // 4. 数の確認（ロックしたあとの値で）。在庫の行ごとに、その行の動き（出荷確定は2行）を合わせた結果で確かめる。
        //    すべての行を確かめてから更新する。
        $deltas = [];

        foreach ($order as $index) {
            $movement = $movements[$index];
            $line = $movement['line'];
            $inventoryId = $inventoryIds[$line->key()];
            $inventory = $locked[$inventoryId];

            if ($line->expectedActual !== null && bccomp((string) $inventory->actual_quantity, $line->expectedActual, 2) !== 0) {
                throw new RuntimeException(sprintf(
                    '棚卸の帳簿の数と今の実在庫が一致しません（在庫ID %d：帳簿 %s、実在庫 %s）。棚卸中に在庫が動いた不具合の可能性があります。',
                    $inventory->getKey(),
                    $line->expectedActual,
                    $inventory->actual_quantity
                ));
            }

            $deltas[$inventoryId] ??= ['actual' => '0.00', 'allocated' => '0.00'];
            $column = $movement['type']->affectsAllocated() ? 'allocated' : 'actual';
            $deltas[$inventoryId][$column] = bcadd($deltas[$inventoryId][$column], $line->quantity, 2);
        }

        $updates = [];

        foreach ($deltas as $inventoryId => $delta) {
            $inventory = $locked[$inventoryId];
            $actual = (string) $inventory->actual_quantity;
            $allocated = (string) $inventory->allocated_quantity;
            $newActual = bcadd($actual, $delta['actual'], 2);
            $newAllocated = bcadd($allocated, $delta['allocated'], 2);

            $availableBefore = bcsub($actual, $allocated, 2);
            $availableAfter = bcsub($newActual, $newAllocated, 2);
            $reducesAvailable = bccomp($availableAfter, $availableBefore, 2) < 0;

            if ($availabilityError !== null && $reducesAvailable && bccomp($availableAfter, '0', 2) < 0) {
                $inventory->loadMissing(['product', 'lot']);

                throw $availabilityError($inventory, $availableBefore, bcsub($availableBefore, $availableAfter, 2));
            }

            // 実在庫・引当残数そのものもマイナスにしない（004b の引当解除・出荷確定。004a の入口は上の確認が先に働く）。
            // 棚卸の確定は数えた数をそのまま正とするため、この確認もしない（004a S8。StockMovementKind::checksNegative()）。
            if (! $checksNegative) {
                $updates[$inventoryId] = [$newActual, $newAllocated];

                continue;
            }

            if (bccomp($newAllocated, '0', 2) < 0) {
                $inventory->loadMissing(['product', 'lot']);

                throw StockOperationException::allocatedWouldGoNegative($inventory, $allocated, bcmul($delta['allocated'], '-1', 2));
            }

            if (bccomp($newActual, '0', 2) < 0) {
                $inventory->loadMissing(['product', 'lot']);

                throw StockOperationException::actualWouldGoNegative($inventory, $actual, bcmul($delta['actual'], '-1', 2));
            }

            $updates[$inventoryId] = [$newActual, $newAllocated];
        }

        // 5. 数の更新（在庫の行ごとに1回。IDの昇順）。
        ksort($updates);

        foreach ($updates as $inventoryId => [$newActual, $newAllocated]) {
            $inventory = $locked[$inventoryId];
            $inventory->actual_quantity = $newActual;
            $inventory->allocated_quantity = $newAllocated;
            $inventory->save();
        }

        // 6. 履歴の追記（元の行の順・在庫の行のIDの昇順）。誰の操作かはログイン中の人（004b design.html S6）。
        $transactions = [];
        $createdBy = Auth::id();

        foreach ($order as $index) {
            $transaction = new InventoryTransaction;
            $transaction->forceFill([
                'inventory_id' => $inventoryIds[$movements[$index]['line']->key()],
                'transaction_type' => $movements[$index]['type'],
                'quantity' => $movements[$index]['line']->quantity,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'reversal_of_id' => $movements[$index]['reversal_of_id'],
                'occurred_at' => $occurredAt,
                'created_by' => $createdBy,
            ]);
            $transaction->save();

            $transactions[$index] = $transaction;
        }

        ksort($transactions);

        return new Collection(array_values($transactions));
    }

    private function assertInTransaction(): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('在庫を動かすサービスは、呼び出し側のトランザクションの中で呼んでください（サービスはトランザクションを開きません）。');
        }
    }

    /**
     * 入口に渡された1行の形を確かめる（StockLine であること・入口の向き・帳簿の数は棚卸の確定だけ）。
     */
    private function assertEntryLine(StockMovementKind $kind, mixed $line): void
    {
        if (! $line instanceof StockLine) {
            throw new LogicException('在庫を動かすサービスには StockLine の配列を渡してください。');
        }

        if ($kind->allowedSign() !== 0 && $line->sign() !== $kind->allowedSign()) {
            throw new LogicException(sprintf('%s の入口に逆向きの数が渡されました: %s', $kind->name, $line->quantity));
        }

        if ($kind !== StockMovementKind::Stocktake && $line->expectedActual !== null) {
            throw new LogicException('帳簿の数（expectedActual）を渡せるのは棚卸の確定だけです。');
        }
    }

    /**
     * 同じ在庫の行・同じ区分の動きを1回の呼び出しに2つ入れない。004a の入口は区分が1つのため、「同じ在庫の行を2行入れない」
     * （assertNoDuplicateLines）と同じになる。出荷確定とその取り消しだけが、1つの在庫の行に区分の違う2行を持つ（004b design.html S6）。
     *
     * @param  array<int, array{line: StockLine, type: InventoryTransactionType, reversal_of_id: int|null}>  $movements
     */
    private function assertNoDuplicateMovements(array $movements): void
    {
        $keys = array_map(fn (array $movement) => $movement['line']->key().'#'.$movement['type']->value, $movements);

        if (count($keys) !== count(array_unique($keys))) {
            throw new LogicException('同じ倉庫・商品・ロットの行が1回の呼び出しに2行以上あります。');
        }
    }

    /**
     * 在庫の行（キー）ごとに1つにした行（行の用意・倉庫のロックに使う。数は使わない）。
     *
     * @param  array<int, StockLine>  $lines
     * @return array<int, StockLine>
     */
    private function uniqueLines(array $lines): array
    {
        $unique = [];

        foreach ($lines as $line) {
            $unique[$line->key()] ??= $line;
        }

        return array_values($unique);
    }

    /**
     * 同じ在庫の行（倉庫×商品×ロット）を1回の呼び出しに2行以上入れない（S7。ロックと履歴を1行にまとめるため）。
     *
     * @param  array<int, StockLine>  $lines
     */
    private function assertNoDuplicateLines(array $lines): void
    {
        $keys = array_map(fn (StockLine $line) => $line->key(), $lines);

        if (count($keys) !== count(array_unique($keys))) {
            throw new LogicException('同じ倉庫・商品・ロットの行が1回の呼び出しに2行以上あります。');
        }
    }

    /**
     * 動かす倉庫の行を共有ロックで読む（S8）。棚卸の開始は倉庫の行を排他ロックで読むため、開始の途中の
     * 処理があればここで待ち、開始のあとに来た処理は次の棚卸中の確認で止まる。在庫を動かす処理どうしは
     * 共有ロックなので互いを待たない。会社による絞り込みが効くため、他社の倉庫IDは見つからない。
     *
     * @param  array<int, StockLine>  $lines
     * @return array<int, Warehouse> 倉庫ID => 倉庫
     */
    private function lockWarehouses(array $lines): array
    {
        $ids = array_values(array_unique(array_map(fn (StockLine $line) => $line->warehouseId, $lines)));
        sort($ids);

        $warehouses = Warehouse::query()
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->sharedLock()
            ->get()
            ->keyBy('id')
            ->all();

        if (count($warehouses) !== count($ids)) {
            throw new LogicException('自社の倉庫ではないIDが渡されました: '.implode(', ', array_diff($ids, array_keys($warehouses))));
        }

        return $warehouses;
    }

    /**
     * 動かす倉庫に実施中の棚卸が無いことを確かめる（S8）。
     *
     * ロックを伴う読み取り（sharedLock）にするのは、最新のコミット済みの行を読むため。MariaDB/MySQL の既定の
     * 分離レベル（REPEATABLE READ）では、通常の SELECT はトランザクションで最初に読んだ時点の状態を読み続ける。
     * 伝票の採番で先に SELECT していると、倉庫のロックを待つ間に確定した棚卸の開始が見えず、すり抜けてしまう。
     *
     * @param  array<int, int>  $warehouseIds
     */
    private function assertNoStocktakeInProgress(array $warehouseIds): void
    {
        $stocktake = Stocktake::query()
            ->whereIn('warehouse_id', $warehouseIds)
            ->inProgress()
            ->orderBy('id')
            ->sharedLock()
            ->first();

        if ($stocktake !== null) {
            throw StockOperationException::stocktakeInProgress($stocktake);
        }
    }

    /**
     * 「ロット管理する商品の行は lot_id が必ず入り、しない商品の行は必ず NULL」と、
     * 「ロットはその商品のもの」を守る（S4・横断注意）。画面の入力チェックが先に弾くため、ここで
     * 引っかかるのは呼び出し側の誤り（開発者向けの LogicException）。
     *
     * @param  array<int, StockLine>  $lines
     */
    private function assertLotRules(array $lines): void
    {
        $productIds = array_values(array_unique(array_map(fn (StockLine $line) => $line->productId, $lines)));
        $products = Product::withTrashed()->whereIn('id', $productIds)->get()->keyBy('id');

        $lotIds = array_values(array_unique(array_filter(array_map(fn (StockLine $line) => $line->lotId, $lines))));
        $lots = $lotIds === [] ? collect() : Lot::query()->whereIn('id', $lotIds)->get()->keyBy('id');

        foreach ($lines as $line) {
            $product = $products->get($line->productId);

            if ($product === null) {
                throw new LogicException('自社の商品ではないIDが渡されました: '.$line->productId);
            }

            if ($product->is_lot_managed && $line->lotId === null) {
                throw new LogicException(sprintf('ロット管理する商品（%s）の行にロットがありません。', $product->code));
            }

            if (! $product->is_lot_managed && $line->lotId !== null) {
                throw new LogicException(sprintf('ロット管理しない商品（%s）の行にロットが渡されました。', $product->code));
            }

            if ($line->lotId !== null && $lots->get($line->lotId)?->product_id !== $line->productId) {
                throw new LogicException(sprintf('ロットID %d は商品（%s）のロットではありません。', $line->lotId, $product->code));
            }
        }
    }

    /**
     * 在庫の行を用意する（S4）。無ければ作り、002 で削除された行は生き返らせる（002 D11 の復活の処理を移した）。
     * 作るときは会社ID・商品・倉庫・ロットを入れ、数は0から動かす。
     *
     * 同時に同じ行を作ろうとして UNIQUE の重複（SQLSTATE 23000）になった側は、作らずに読み直して既存の行を使う
     * （行を作る部分だけ。全体はやり直さない）。
     *
     * @param  array<int, StockLine>  $lines
     * @param  array<int, Warehouse>  $warehouses
     * @return array<string, int> 行のキー => 在庫ID
     */
    private function prepareInventories(array $lines, array $warehouses): array
    {
        $existing = Inventory::withTrashed()
            ->whereIn('warehouse_id', array_keys($warehouses))
            ->whereIn('product_id', array_values(array_unique(array_map(fn (StockLine $line) => $line->productId, $lines))))
            ->get()
            ->keyBy(fn (Inventory $inventory) => StockLine::keyOf($inventory->warehouse_id, $inventory->product_id, $inventory->lot_id));

        $ids = [];

        foreach ($lines as $line) {
            $inventory = $existing->get($line->key()) ?? $this->createInventory($line, $warehouses[$line->warehouseId]);

            if ($inventory->trashed()) {
                $inventory->restore();
            }

            $ids[$line->key()] = $inventory->getKey();
        }

        return $ids;
    }

    private function createInventory(StockLine $line, Warehouse $warehouse): Inventory
    {
        $inventory = new Inventory;
        $inventory->forceFill([
            'company_id' => $warehouse->company_id,
            'product_id' => $line->productId,
            'warehouse_id' => $line->warehouseId,
            'lot_id' => $line->lotId,
            'actual_quantity' => '0.00',
            'allocated_quantity' => '0.00',
        ]);

        try {
            $inventory->save();

            return $inventory;
        } catch (QueryException $exception) {
            if ((string) $exception->getCode() !== '23000') {
                throw $exception;
            }
        }

        // 他の処理が先に作った。通常の SELECT では最初に読んだ時点の状態しか見えないため、
        // ロックを伴う読み取りで最新のコミット済みの行を読む。
        $found = Inventory::withTrashed()
            ->where('warehouse_id', $line->warehouseId)
            ->where('product_id', $line->productId)
            ->where('lot_key', $line->lotId ?? 0)
            ->lockForUpdate()
            ->first();

        if ($found === null) {
            throw new RuntimeException('在庫の行の作成が重複しましたが、既存の行が見つかりません。');
        }

        return $found;
    }

    /**
     * 在庫の行をIDの昇順に lockForUpdate() で読み直す（S2 の3番目）。
     *
     * @param  array<int, int>  $ids
     * @return array<int, Inventory> 在庫ID => ロックした在庫の行
     */
    private function lockInventories(array $ids): array
    {
        $ids = array_values(array_unique($ids));
        sort($ids);

        $locked = Inventory::query()
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id')
            ->all();

        if (count($locked) !== count($ids)) {
            throw new RuntimeException('ロックしようとした在庫の行が見つかりません。');
        }

        return $locked;
    }
}
