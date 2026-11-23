<?php

namespace App\Services\Inventory;

use App\Enums\StocktakeStatus;
use App\Exceptions\StockOperationException;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\Stocktake;
use App\Models\StocktakeDetail;
use App\Models\Warehouse;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * 実地棚卸の開始・実数の保存・確定・取りやめ（004a design_stocktake.html・design.html S8）。
 *
 * - 開始：倉庫の行を排他ロックしてから実施中の棚卸が無いことを確かめ、実在庫が0でない在庫の行を帳簿の数ごと写す。
 *   在庫を動かす処理は倉庫の行を共有ロックで読むため、開始は動いている途中の処理が終わるのを待ち、開始のあとに来た処理は
 *   「棚卸中」で止まる。
 * - 実数の保存：値が変わった行だけを更新し、ヘッダの version を上げない（数える人が別々の棚の行を同時に保存できるように）。
 * - 確定：差（数えた数 − 帳簿の数）を在庫を動かすサービスの「棚卸の確定」の入口で反映する。
 * - 取りやめ：何も反映せずに終える。
 */
class StocktakeRecorder
{
    public function __construct(
        private readonly StockMovementService $stock,
        private readonly LotResolver $lots,
    ) {}

    /**
     * 棚卸を開始する。業務エラー（すでに実施中・採番の重複が続いた）は StockOperationException。
     */
    public function start(int $warehouseId, ?string $note, int $companyId, int $userId): Stocktake
    {
        $today = CarbonImmutable::today();

        $stocktake = new Stocktake;
        $stocktake->company_id = $companyId;
        $stocktake->warehouse_id = $warehouseId;
        $stocktake->stocktake_date = $today->format('Y-m-d');
        $stocktake->note = $note;
        $stocktake->status = StocktakeStatus::InProgress;
        $stocktake->started_by = $userId;
        $stocktake->version = 1;

        $saved = $stocktake->saveWithDocumentNumber($today, function (Stocktake $saved): void {
            // 倉庫の行を排他ロックで読む（在庫を動かしている途中の処理が終わるのを待つ。design.html S8）。
            Warehouse::query()->whereKey($saved->warehouse_id)->lockForUpdate()->firstOrFail();

            // 実施中の棚卸が無いことを改めて確かめる。ロックを伴う読み取りで、最新のコミット済みの行を読む。
            $other = Stocktake::query()
                ->where('warehouse_id', $saved->warehouse_id)
                ->inProgress()
                ->whereKeyNot($saved->getKey())
                ->lockForUpdate()
                ->first();

            if ($other !== null) {
                throw StockOperationException::stocktakeAlreadyStarted($other);
            }

            $this->copyBookQuantities($saved);
        });

        if (! $saved) {
            throw StockOperationException::registrationConflict('棚卸番号の採番が他の登録と重複しました。もう一度開始してください。');
        }

        return $stocktake;
    }

    /**
     * 実数を保存する。保存できないときは理由の文を返し、何も更新しない。保存できたら null。
     *
     * @param  array<string, mixed>  $data  UpdateStocktakeCountRequest::validated()
     */
    public function saveCounts(Stocktake $stocktake, array $data, int $userId): ?string
    {
        try {
            return DB::transaction(function () use ($stocktake, $data, $userId): ?string {
                // 棚卸の行を共有ロックで読み、実施中であることを確かめる（確定・取りやめと重ならないように）。
                $current = Stocktake::query()->whereKey($stocktake->getKey())->sharedLock()->first();

                if ($current === null || ! $current->isInProgress()) {
                    return 'この棚卸は実施中ではないため、保存できません。';
                }

                $now = CarbonImmutable::now();
                $details = $current->details()->get()->keyBy('id');

                // 値が変わった行だけを更新する（表示している行だけが送られてくる）。
                foreach ((array) ($data['rows'] ?? []) as $id => $row) {
                    $detail = $details->get((int) $id);
                    $value = ($row['counted_quantity'] ?? null) === null ? null : bcadd((string) $row['counted_quantity'], '0', 2);
                    $old = $detail?->counted_quantity === null ? null : (string) $detail->counted_quantity;

                    if ($detail === null || $value === $old) {
                        continue;
                    }

                    $detail->counted_quantity = $value;
                    $detail->counted_by = $userId;
                    $detail->counted_at = $now;
                    $detail->save();
                }

                // 足した行の削除（実施中のあいだ、足した行だけ）。
                $removed = array_map('intval', (array) ($data['removed'] ?? []));

                if ($removed !== []) {
                    $current->details()->where('is_added', true)->whereIn('id', $removed)->delete();
                }

                $this->addRows($current, (array) ($data['added'] ?? []), $userId, $now);

                return null;
            });
        } catch (QueryException $exception) {
            if (LotResolver::isDuplicateLotNumber($exception)) {
                return 'ロット番号の採番が他の登録と重複しました。もう一度保存してください。';
            }

            throw $exception;
        }
    }

    /**
     * 確定する。確定できないときは理由の文を返し、何も更新しない。確定できたら null（差のあった行数は $differences に入る）。
     */
    public function confirm(Stocktake $stocktake, int $version, int $userId, ?int &$differences = null): ?string
    {
        return DB::transaction(function () use ($stocktake, $version, $userId, &$differences): ?string {
            // 棚卸の行を排他ロックで読み、version と状態を確かめる。
            $current = Stocktake::query()->whereKey($stocktake->getKey())->lockForUpdate()->first();

            if ($current === null || $current->version !== $version || ! $current->isInProgress()) {
                return Stocktake::CONFLICT_MESSAGE;
            }

            $details = $current->details()->get();
            $uncounted = $details->whereNull('counted_quantity')->count();

            if ($uncounted > 0) {
                return sprintf('未入力の行が %d 行あります。すべての行に数えた数を入れてから確定してください。', $uncounted);
            }

            $targets = $details->filter(fn (StocktakeDetail $detail) => bccomp($detail->difference(), '0', 2) !== 0)->values();
            $lines = $targets->map(fn (StocktakeDetail $detail) => new StockLine(
                $current->warehouse_id,
                $detail->product_id,
                $detail->lot_id,
                $detail->difference(),
                expectedActual: (string) $detail->book_quantity,
            ))->all();

            // 差を反映する（有効在庫がマイナスになっても止めない。棚卸中の停止はこの棚卸自身には効かせない。S8）。
            $transactions = $this->stock->applyStocktake($lines, $current->getKey(), CarbonImmutable::now());

            // 足した行には、確定のときに用意した在庫の行を入れる。
            foreach ($targets as $index => $detail) {
                if ($detail->inventory_id === null) {
                    $detail->inventory_id = $transactions[$index]->inventory_id;
                    $detail->save();
                }
            }

            $current->updateWithVersion([
                'status' => StocktakeStatus::Confirmed,
                'confirmed_by' => $userId,
                'confirmed_at' => CarbonImmutable::now(),
            ], $version);

            $differences = $targets->count();

            return null;
        });
    }

    /**
     * 取りやめる。在庫は動かない。取りやめられないときは理由の文を返す。
     */
    public function cancel(Stocktake $stocktake, int $version, int $userId): ?string
    {
        if (! $stocktake->isInProgress()) {
            return 'この棚卸は実施中ではないため、取りやめられません。';
        }

        $updated = $stocktake->updateWithVersion([
            'status' => StocktakeStatus::Cancelled,
            'cancelled_by' => $userId,
            'cancelled_at' => CarbonImmutable::now(),
        ], $version);

        return $updated ? null : Stocktake::CONFLICT_MESSAGE;
    }

    /**
     * 開始のときに、実在庫が0でない在庫の行を帳簿の数ごと写す（商品コード → ロットの賞味期限 → ロット番号の順）。
     *
     * 在庫の行はロックを伴う読み取り（sharedLock）で読む。採番で先に SELECT しているため、通常の SELECT では最初に読んだ
     * 時点の状態しか見えず、倉庫のロックを待つあいだに確定した在庫の動きが帳簿の数に入らないため。
     */
    private function copyBookQuantities(Stocktake $stocktake): void
    {
        $inventories = Inventory::query()
            ->select('inventories.*')
            ->join('products', 'products.id', '=', 'inventories.product_id')
            ->leftJoin('lots', 'lots.id', '=', 'inventories.lot_id')
            ->where('inventories.warehouse_id', $stocktake->warehouse_id)
            ->where('inventories.actual_quantity', '!=', 0)
            ->orderBy('products.code')
            ->orderByRaw('lots.expiry_date IS NULL')
            ->orderBy('lots.expiry_date')
            ->orderBy('lots.lot_no')
            ->orderBy('inventories.id')
            ->sharedLock()
            ->get();

        foreach ($inventories->values() as $index => $inventory) {
            $detail = new StocktakeDetail;
            $detail->stocktake_id = $stocktake->getKey();
            $detail->line_no = $index + 1;
            $detail->inventory_id = $inventory->getKey();
            $detail->product_id = $inventory->product_id;
            $detail->lot_id = $inventory->lot_id;
            $detail->book_quantity = (string) $inventory->actual_quantity;
            $detail->counted_quantity = null;
            $detail->is_added = false;
            $detail->save();
        }
    }

    /**
     * 棚卸表に無く、数えて見つかった物の行を足す（行番号は続きの番号。帳簿の数は0）。
     * ロット管理する商品で既存のロットを選ばなかった行は、新しいロットを作る（入庫と同じ規則。番号が空なら自動で振る）。
     *
     * @param  array<int|string, array<string, mixed>>  $added
     */
    private function addRows(Stocktake $stocktake, array $added, int $userId, CarbonImmutable $now): void
    {
        if ($added === []) {
            return;
        }

        ksort($added);
        $products = Product::withTrashed()->whereIn('id', array_map(fn ($row) => (int) $row['product_id'], $added))->get()->keyBy('id');
        $lineNo = (int) $stocktake->details()->max('line_no');

        foreach ($added as $row) {
            $product = $products->get((int) $row['product_id']);
            $lotId = null;

            if ($product->is_lot_managed) {
                $lotId = ! empty($row['lot_id'])
                    ? (int) $row['lot_id']
                    : $this->lots->resolve($product, $row['lot_no'] ?? null, $row['expiry_date'] ?? null, $row['manufactured_date'] ?? null, $stocktake->stocktake_date)->getKey();
            }

            $detail = new StocktakeDetail;
            $detail->stocktake_id = $stocktake->getKey();
            $detail->line_no = ++$lineNo;
            $detail->inventory_id = null;
            $detail->product_id = $product->getKey();
            $detail->lot_id = $lotId;
            $detail->book_quantity = '0.00';
            $detail->counted_quantity = bcadd((string) $row['counted_quantity'], '0', 2);
            $detail->is_added = true;
            $detail->counted_by = $userId;
            $detail->counted_at = $now;
            $detail->save();
        }
    }
}
