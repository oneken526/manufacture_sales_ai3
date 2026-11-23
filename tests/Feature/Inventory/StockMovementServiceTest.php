<?php

namespace Tests\Feature\Inventory;

use App\Enums\InventoryReferenceType;
use App\Enums\InventoryTransactionType;
use App\Enums\LotExpiryStatus;
use App\Enums\StocktakeStatus;
use App\Enums\TaxCategory;
use App\Exceptions\StockOperationException;
use App\Models\Inventory;
use App\Models\InventoryTransaction;
use App\Models\Lot;
use App\Models\Product;
use App\Models\Stocktake;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\StockLine;
use App\Services\Inventory\StockMovementService;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\Feature\Inventory\Concerns\CreatesInventoryFixtures;
use Tests\TestCase;

/**
 * 在庫を動かす共通のサービス（004a design.html S2〜S4・S8、coding_plan フェーズ1 の Feature テスト①〜⑦）。
 *
 * Feature テストは SQLite（:memory:）で動くため、lockForUpdate()／sharedLock() はSQLに現れない。
 * 同時実行そのものは単一プロセスで再現しにくいため、⑦はロックを取るクエリの順番（IDの昇順）と、
 * 数の更新がその順に行われることの確認で代える（coding_plan フェーズ1）。
 */
class StockMovementServiceTest extends TestCase
{
    use CreatesInventoryFixtures, RefreshDatabase;

    private StockMovementService $service;

    private Warehouse $warehouse;

    private Warehouse $otherWarehouse;

    private Product $product;

    private Product $lotProduct;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(StockMovementService::class);

        $this->setUpCompanyAndUser();

        $this->warehouse = $this->makeWarehouse('WH0001', '本社倉庫');
        $this->otherWarehouse = $this->makeWarehouse('WH0002', '大阪倉庫');
        $this->product = $this->makeProduct('P0001', 'コピー用紙');
        $this->lotProduct = $this->makeProduct('P0002', 'ミネラルウォーター', lotManaged: true);
    }

    // ① 入庫・調整の増減と履歴の符号
    public function test_receive_and_adjust_update_quantity_and_write_signed_history(): void
    {
        $at = CarbonImmutable::parse('2026-11-16 10:00:00');

        DB::transaction(function () use ($at) {
            $this->service->receive([StockLine::increase($this->warehouse->id, $this->product->id, null, '10')], 101, $at);
            $this->service->adjust([StockLine::decrease($this->warehouse->id, $this->product->id, null, '3')], 201, $at);
            $this->service->adjust([StockLine::increase($this->warehouse->id, $this->product->id, null, '1.5')], 202, $at);
        });

        $inventory = $this->inventoryOf($this->warehouse, $this->product);
        $this->assertSame('8.50', $inventory->actual_quantity);
        $this->assertSame('8.50', $inventory->available_quantity);

        $rows = $inventory->transactions()->orderBy('id')->get();
        $this->assertSame(
            [[1, '10.00', 4, 101], [5, '-3.00', 3, 201], [5, '1.50', 3, 202]],
            $rows->map(fn (InventoryTransaction $row) => [
                $row->transaction_type->value, $row->quantity, $row->reference_type->value, $row->reference_id,
            ])->all()
        );
        $this->assertSame('2026-11-16 10:00:00', $rows[0]->occurred_at->format('Y-m-d H:i:s'));
        // 履歴の数量を足し上げると今の実在庫になる（D13）。
        $this->assertSame('8.50', bcadd(bcadd($rows[0]->quantity, $rows[1]->quantity, 2), $rows[2]->quantity, 2));
    }

    // ② 在庫不足で全体が巻き戻る（伝票側の保存も含めて残らない）
    public function test_insufficient_stock_rolls_back_everything_including_the_document(): void
    {
        $this->receiveNow($this->warehouse, $this->product, '10');
        $this->receiveNow($this->otherWarehouse, $this->product, '2');
        $transactionCount = InventoryTransaction::count();

        try {
            DB::transaction(function () {
                // 伝票のヘッダの保存に見立てた行（巻き戻れば残らない）。
                DB::table('inventory_adjustments')->insert([
                    'company_id' => $this->companyId, 'adjustment_no' => 'AD2026110001', 'adjustment_date' => '2026-11-16',
                    'warehouse_id' => $this->warehouse->id, 'reason' => 1, 'status' => 1, 'created_by' => $this->user->id,
                    'version' => 1, 'created_at' => now(), 'updated_at' => now(),
                ]);

                // 1行目は足りる、2行目が足りない。
                $this->service->adjust([
                    StockLine::decrease($this->warehouse->id, $this->product->id, null, '4'),
                    StockLine::decrease($this->otherWarehouse->id, $this->product->id, null, '3'),
                ], 1, now());
            });
            $this->fail('在庫不足の例外が投げられませんでした。');
        } catch (StockOperationException $exception) {
            $this->assertSame(StockOperationException::INSUFFICIENT_STOCK, $exception->reason);
            $this->assertSame('コピー用紙の在庫が足りません。有効在庫 2、必要 3', $exception->getMessage());
        }

        $this->assertSame(0, DB::table('inventory_adjustments')->count());
        $this->assertSame('10.00', $this->inventoryOf($this->warehouse, $this->product)->actual_quantity);
        $this->assertSame('2.00', $this->inventoryOf($this->otherWarehouse, $this->product)->actual_quantity);
        $this->assertSame($transactionCount, InventoryTransaction::count());
    }

    public function test_availability_check_uses_actual_minus_allocated_after_lock(): void
    {
        $this->receiveNow($this->warehouse, $this->product, '10');
        // 004b の引当に見立てて引当残数を直接入れる（テストの準備だけ。アプリのコードは直接書かない）。
        $inventory = $this->inventoryOf($this->warehouse, $this->product);
        $inventory->allocated_quantity = '5.00';
        $inventory->save();

        try {
            DB::transaction(fn () => $this->service->adjust(
                [StockLine::decrease($this->warehouse->id, $this->product->id, null, '6')], 1, now()
            ));
            $this->fail('在庫不足の例外が投げられませんでした。');
        } catch (StockOperationException $exception) {
            $this->assertSame('コピー用紙の在庫が足りません。有効在庫 5、必要 6', $exception->getMessage());
        }

        // 有効在庫ちょうどまでは減らせる。
        DB::transaction(fn () => $this->service->adjust(
            [StockLine::decrease($this->warehouse->id, $this->product->id, null, '5')], 2, now()
        ));
        $this->assertSame('0.00', $this->inventoryOf($this->warehouse, $this->product)->available_quantity);
    }

    // ③ 棚卸中の倉庫で止まる（棚卸の確定だけは止まらない）
    public function test_stocktake_in_progress_stops_movements_except_stocktake_confirmation(): void
    {
        $this->receiveNow($this->warehouse, $this->product, '10');
        $stocktake = $this->makeStocktake($this->warehouse, StocktakeStatus::InProgress);

        try {
            DB::transaction(fn () => $this->service->receive(
                [StockLine::increase($this->warehouse->id, $this->product->id, null, '1')], 1, now()
            ));
            $this->fail('棚卸中の例外が投げられませんでした。');
        } catch (StockOperationException $exception) {
            $this->assertSame(StockOperationException::STOCKTAKE_IN_PROGRESS, $exception->reason);
            $this->assertSame('この倉庫は棚卸中のため、在庫を動かせません。（棚卸番号 ST2026110001）', $exception->getMessage());
        }

        // 別の倉庫は止まらない。
        DB::transaction(fn () => $this->service->receive(
            [StockLine::increase($this->otherWarehouse->id, $this->product->id, null, '1')], 2, now()
        ));

        // 棚卸の確定は、実施中の棚卸自身があっても止まらず、有効在庫の確認もしない。
        DB::transaction(fn () => $this->service->applyStocktake(
            [new StockLine($this->warehouse->id, $this->product->id, null, '-12', expectedActual: '10')], $stocktake->id, now()
        ));

        $inventory = $this->inventoryOf($this->warehouse, $this->product);
        $this->assertSame('-2.00', $inventory->actual_quantity);
        $last = $inventory->transactions()->latest('id')->first();
        $this->assertSame(InventoryTransactionType::Stocktake, $last->transaction_type);
        $this->assertSame(InventoryReferenceType::Stocktake, $last->reference_type);
    }

    public function test_stocktake_confirmation_rolls_back_when_book_quantity_differs(): void
    {
        $this->receiveNow($this->warehouse, $this->product, '10');
        $stocktake = $this->makeStocktake($this->warehouse, StocktakeStatus::InProgress);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/帳簿の数と今の実在庫が一致しません/');

        DB::transaction(fn () => $this->service->applyStocktake(
            [new StockLine($this->warehouse->id, $this->product->id, null, '1', expectedActual: '9')], $stocktake->id, now()
        ));
    }

    // ④ 削除済みの行が生き返る（002 D11 の復活をサービスへ移した）
    public function test_soft_deleted_inventory_row_is_restored_and_reused(): void
    {
        $inventory = new Inventory;
        $inventory->forceFill([
            'company_id' => $this->companyId, 'product_id' => $this->product->id, 'warehouse_id' => $this->warehouse->id,
            'actual_quantity' => '0.00', 'allocated_quantity' => '0.00',
        ])->save();
        $inventory->delete();
        $this->assertSoftDeleted($inventory);

        $this->receiveNow($this->warehouse, $this->product, '5');

        $this->assertSame(1, Inventory::withTrashed()->count());
        $restored = Inventory::query()->findOrFail($inventory->id);
        $this->assertNull($restored->deleted_at);
        $this->assertSame('5.00', $restored->actual_quantity);
    }

    // ⑤ ロット無しの行が同じ商品×倉庫に2行できない（DB の制約で弾かれる）。ロット付きはロットごとに1行。
    public function test_unique_constraint_allows_only_one_row_without_lot_per_product_and_warehouse(): void
    {
        $this->receiveNow($this->warehouse, $this->product, '1');

        try {
            $duplicate = new Inventory;
            $duplicate->forceFill([
                'company_id' => $this->companyId, 'product_id' => $this->product->id, 'warehouse_id' => $this->warehouse->id,
                'lot_id' => null, 'actual_quantity' => '0.00', 'allocated_quantity' => '0.00',
            ])->save();
            $this->fail('ロット無しの行が2行目も作れてしまいました。');
        } catch (QueryException $exception) {
            $this->assertSame('23000', (string) $exception->getCode());
        }

        $lotA = $this->makeLot($this->lotProduct, 'LOT-A');
        $lotB = $this->makeLot($this->lotProduct, 'LOT-B');

        DB::transaction(fn () => $this->service->receive([
            StockLine::increase($this->warehouse->id, $this->lotProduct->id, $lotA->id, '3'),
            StockLine::increase($this->warehouse->id, $this->lotProduct->id, $lotB->id, '4'),
        ], 1, now()));
        DB::transaction(fn () => $this->service->receive([
            StockLine::increase($this->warehouse->id, $this->lotProduct->id, $lotA->id, '2'),
        ], 2, now()));

        $rows = Inventory::query()->where('product_id', $this->lotProduct->id)->orderBy('lot_id')->get();
        $this->assertSame([[$lotA->id, '5.00'], [$lotB->id, '4.00']], $rows->map(fn ($row) => [$row->lot_id, $row->actual_quantity])->all());
    }

    public function test_lot_rules_are_enforced_by_the_service(): void
    {
        $lot = $this->makeLot($this->lotProduct, 'LOT-A');
        $otherLot = $this->makeLot($this->makeProduct('P0003', 'コーヒー豆', lotManaged: true), 'LOT-X');

        $cases = [
            'ロット管理する商品にロットが無い' => StockLine::increase($this->warehouse->id, $this->lotProduct->id, null, '1'),
            'ロット管理しない商品にロットがある' => StockLine::increase($this->warehouse->id, $this->product->id, $lot->id, '1'),
            '他の商品のロット' => StockLine::increase($this->warehouse->id, $this->lotProduct->id, $otherLot->id, '1'),
        ];

        foreach ($cases as $label => $line) {
            try {
                DB::transaction(fn () => $this->service->receive([$line], 1, now()));
                $this->fail($label.'：LogicException が投げられませんでした。');
            } catch (LogicException) {
                $this->assertSame(0, Inventory::count(), $label);
            }
        }
    }

    // ⑥ 取り消しの行が reversal_of_id を持ち、元の行が変わらない
    public function test_reverse_appends_opposite_rows_pointing_to_originals(): void
    {
        DB::transaction(fn () => $this->service->receive([
            StockLine::increase($this->warehouse->id, $this->product->id, null, '10'),
            StockLine::increase($this->otherWarehouse->id, $this->product->id, null, '4'),
        ], 301, CarbonImmutable::parse('2026-11-10 09:00:00')));
        $originals = InventoryTransaction::query()->orderBy('id')->get();

        $reversals = DB::transaction(fn () => $this->service->reverse(InventoryReferenceType::Receipt, 301, CarbonImmutable::parse('2026-11-16 15:00:00')));

        $this->assertCount(2, $reversals);
        foreach ($reversals as $index => $reversal) {
            $original = $originals[$index];
            $this->assertSame($original->id, $reversal->reversal_of_id);
            $this->assertSame(InventoryTransactionType::Receipt, $reversal->transaction_type);
            $this->assertSame(InventoryReferenceType::Receipt, $reversal->reference_type);
            $this->assertSame(301, $reversal->reference_id);
            $this->assertSame(bcmul($original->quantity, '-1', 2), $reversal->quantity);
        }

        // 元の行は書き換わっていない。
        $snapshot = fn ($rows) => $rows->map(fn (InventoryTransaction $row) => [
            $row->id, $row->quantity, $row->reversal_of_id, $row->occurred_at->format('Y-m-d H:i:s'),
        ])->all();
        $this->assertSame(
            $snapshot($originals),
            $snapshot(InventoryTransaction::query()->whereIn('id', $originals->pluck('id'))->orderBy('id')->get())
        );
        $this->assertSame('0.00', $this->inventoryOf($this->warehouse, $this->product)->actual_quantity);
        $this->assertSame('0.00', $this->inventoryOf($this->otherWarehouse, $this->product)->actual_quantity);

        // 取り消し済みの行は2回目の取り消しの対象にならない。
        $this->assertCount(0, DB::transaction(fn () => $this->service->reverse(InventoryReferenceType::Receipt, 301, now())));
    }

    public function test_reverse_is_rejected_when_available_stock_would_go_negative(): void
    {
        DB::transaction(fn () => $this->service->receive([StockLine::increase($this->warehouse->id, $this->product->id, null, '10')], 401, now()));
        DB::transaction(fn () => $this->service->adjust([StockLine::decrease($this->warehouse->id, $this->product->id, null, '8')], 501, now()));

        try {
            DB::transaction(fn () => $this->service->reverse(InventoryReferenceType::Receipt, 401, now()));
            $this->fail('取り消しの拒否の例外が投げられませんでした。');
        } catch (StockOperationException $exception) {
            $this->assertSame(StockOperationException::CANCEL_WOULD_GO_NEGATIVE, $exception->reason);
            $this->assertSame('この入庫を取り消すと、コピー用紙 の有効在庫がマイナスになるため取り消せません。', $exception->getMessage());
        }

        $this->assertSame('2.00', $this->inventoryOf($this->warehouse, $this->product)->actual_quantity);
        $this->assertSame(0, InventoryTransaction::query()->whereNotNull('reversal_of_id')->count());
    }

    // ⑦ 2つの在庫の行を逆の順で渡しても、同じ順（IDの昇順）でロックし、その順に更新する
    public function test_inventory_rows_are_locked_and_updated_in_ascending_id_order(): void
    {
        $this->receiveNow($this->warehouse, $this->product, '5');
        $this->receiveNow($this->otherWarehouse, $this->product, '5');
        $first = $this->inventoryOf($this->warehouse, $this->product);
        $second = $this->inventoryOf($this->otherWarehouse, $this->product);
        $this->assertLessThan($second->id, $first->id);

        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            // SQLite は "列"、MariaDB は `列` で囲むため、囲みを外して比べる。
            $queries[] = ['sql' => str_replace(['"', '`'], '', $query->sql), 'bindings' => $query->bindings];
        });

        $transactions = DB::transaction(fn () => $this->service->adjust([
            StockLine::decrease($this->otherWarehouse->id, $this->product->id, null, '1'),
            StockLine::decrease($this->warehouse->id, $this->product->id, null, '2'),
        ], 1, now()));

        $lockQuery = collect($queries)->first(fn ($q) => str_starts_with($q['sql'], 'select * from inventories where id in'));
        $this->assertNotNull($lockQuery, 'ロックのクエリが見つかりません。');
        $this->assertStringContainsString('order by id asc', $lockQuery['sql']);
        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->assertStringEndsWith('for update', $lockQuery['sql']);
        }
        // 後ろのバインドは会社による絞り込みの会社ID。
        $this->assertSame([$first->id, $second->id], array_slice($lockQuery['bindings'], 0, 2));

        $updatedIds = collect($queries)
            ->filter(fn ($q) => str_starts_with($q['sql'], 'update inventories'))
            ->map(fn ($q) => end($q['bindings']))
            ->values()
            ->all();
        $this->assertSame([$first->id, $second->id], $updatedIds);

        // 戻り値（追記した履歴）は渡した行の順。
        $this->assertSame([$second->id, $first->id], $transactions->pluck('inventory_id')->all());
    }

    public function test_service_refuses_to_run_outside_a_transaction(): void
    {
        // RefreshDatabase はテストごとにトランザクションを開くため、いったん閉じてトランザクションの外にする。
        DB::rollBack(0);
        $this->assertSame(0, DB::transactionLevel());

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageMatches('/トランザクションの中で呼んでください/');

        $this->service->receive([StockLine::increase($this->warehouse->id, $this->product->id, null, '1')], 1, now());
    }

    public function test_lot_expiry_status_and_scope_use_the_same_boundaries(): void
    {
        $today = CarbonImmutable::parse('2026-11-16');
        $this->lotProduct->expiry_warning_days = 10;
        $this->lotProduct->save();

        $expired = $this->makeLot($this->lotProduct, 'E', '2026-11-15');
        $nearToday = $this->makeLot($this->lotProduct, 'N0', '2026-11-16');
        $nearLimit = $this->makeLot($this->lotProduct, 'N10', '2026-11-26');
        $valid = $this->makeLot($this->lotProduct, 'V', '2026-11-27');
        $noExpiry = $this->makeLot($this->lotProduct, 'X', null);
        // 間近の日数が空の商品は30日。
        $defaultProduct = $this->makeProduct('P0009', '紅茶', lotManaged: true);
        $default30 = $this->makeLot($defaultProduct, 'D30', '2026-12-16');
        $default31 = $this->makeLot($defaultProduct, 'D31', '2026-12-17');

        $expected = [
            $expired->id => LotExpiryStatus::Expired,
            $nearToday->id => LotExpiryStatus::NearExpiry,
            $nearLimit->id => LotExpiryStatus::NearExpiry,
            $valid->id => LotExpiryStatus::Valid,
            $noExpiry->id => LotExpiryStatus::Valid,
            $default30->id => LotExpiryStatus::NearExpiry,
            $default31->id => LotExpiryStatus::Valid,
        ];

        foreach ($expected as $lotId => $status) {
            $this->assertSame($status, Lot::query()->findOrFail($lotId)->expiryStatus($today), 'ロットID '.$lotId);
        }

        foreach (LotExpiryStatus::cases() as $status) {
            $ids = Lot::query()->expiryStatus([$status], $today)->orderBy('id')->pluck('id')->all();
            $this->assertSame(
                array_keys(array_filter($expected, fn ($value) => $value === $status)),
                $ids,
                $status->label()
            );
        }

        $both = Lot::query()->expiryStatus([LotExpiryStatus::Expired, LotExpiryStatus::NearExpiry], $today)->orderBy('id')->pluck('id')->all();
        $this->assertSame([$expired->id, $nearToday->id, $nearLimit->id, $default30->id], $both);
    }

    public function test_latest_confirmed_stocktake_is_the_newest_by_date_then_confirmed_at(): void
    {
        $this->makeStocktake($this->warehouse, StocktakeStatus::Confirmed, '2026-10-01', '2026-10-01 18:00:00');
        $this->makeStocktake($this->warehouse, StocktakeStatus::Confirmed, '2026-11-01', '2026-11-01 17:00:00');
        $latest = $this->makeStocktake($this->warehouse, StocktakeStatus::Confirmed, '2026-11-01', '2026-11-01 19:00:00');
        $this->makeStocktake($this->warehouse, StocktakeStatus::Cancelled, '2026-11-10');
        $this->makeStocktake($this->warehouse, StocktakeStatus::InProgress, '2026-11-12');
        $this->makeStocktake($this->otherWarehouse, StocktakeStatus::Confirmed, '2026-11-15', '2026-11-15 10:00:00');

        $this->assertSame($latest->id, Stocktake::latestConfirmedFor($this->warehouse)?->id);
    }

    private function receiveNow(Warehouse $warehouse, Product $product, string $quantity): void
    {
        DB::transaction(fn () => $this->service->receive([StockLine::increase($warehouse->id, $product->id, null, $quantity)], 1, now()));
    }

    private function inventoryOf(Warehouse $warehouse, Product $product): Inventory
    {
        return Inventory::query()->where('warehouse_id', $warehouse->id)->where('product_id', $product->id)->whereNull('lot_id')->firstOrFail();
    }
}
