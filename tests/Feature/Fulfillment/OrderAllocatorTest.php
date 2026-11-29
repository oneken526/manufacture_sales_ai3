<?php

namespace Tests\Feature\Fulfillment;

use App\Enums\DetailType;
use App\Enums\InventoryReferenceType;
use App\Enums\InventoryTransactionType;
use App\Enums\OrderAllocationStatus;
use App\Enums\OrderStatus;
use App\Enums\StocktakeStatus;
use App\Enums\WarehouseType;
use App\Exceptions\FulfillmentException;
use App\Exceptions\StockOperationException;
use App\Models\InventoryAllocation;
use App\Models\InventoryTransaction;
use App\Models\Order;
use App\Models\Product;
use App\Models\Warehouse;
use App\Services\Fulfillment\AllocationResult;
use App\Services\Fulfillment\OrderAllocator;
use App\Services\Inventory\StockLine;
use App\Services\Inventory\StockMovementService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\Feature\Fulfillment\Concerns\CreatesFulfillmentFixtures;
use Tests\TestCase;

/**
 * 在庫引当・引当解除と、在庫を動かすサービスの 004b の入口（004b coding_plan フェーズ3 の Feature テスト）。
 *
 * 引当の順番（ロットの期限・期限切れの除外・不良品の倉庫の除外）・一部引当・3つの数の一致・2つの受注が同じ在庫を取り合う場合・
 * 棚卸中でも引当・解除できること・ship の2行の履歴と reverse の足し上げ（004a D13 の再現）を確かめる。
 */
class OrderAllocatorTest extends TestCase
{
    use CreatesFulfillmentFixtures, RefreshDatabase;

    private OrderAllocator $allocator;

    private StockMovementService $stock;

    private Warehouse $warehouse;

    private Product $paper;

    private Product $coffee;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-24 10:00:00');

        $this->allocator = app(OrderAllocator::class);
        $this->stock = app(StockMovementService::class);

        $this->setUpCompanyAndUser();
        $this->warehouse = $this->makeWarehouse('WH0001', '本社倉庫');
        $this->customer = $this->makeCustomer('C0001', $this->warehouse);
        $this->paper = $this->makeProduct('P0001', 'コピー用紙');
        $this->coffee = $this->makeProduct('P0002', 'コーヒー豆', lotManaged: true, soldByWeight: true);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // 引当の順番：期限の近い順・ロットをまたぐ・期限切れの除外・期限が空のロットは最初の入庫日の古い順で最後
    public function test_allocates_lots_by_expiry_and_skips_expired_lots(): void
    {
        $expired = $this->makeLot($this->coffee, 'L-EXP', '2026-11-20');
        $near = $this->makeLot($this->coffee, 'L-NEAR', '2026-12-05');
        $far = $this->makeLot($this->coffee, 'L-FAR', '2027-06-30');
        $noExpiryNew = $this->makeLot($this->coffee, 'L-NOEXP-NEW', null);
        $noExpiryNew->first_received_date = '2026-11-20';
        $noExpiryNew->save();
        $noExpiryOld = $this->makeLot($this->coffee, 'L-NOEXP-OLD', null);
        $noExpiryOld->first_received_date = '2026-11-01';
        $noExpiryOld->save();

        foreach ([$expired, $far, $near, $noExpiryNew, $noExpiryOld] as $lot) {
            $this->receiveStock($this->warehouse, $this->coffee, $lot, '3');
        }

        $order = $this->makeOrder([[$this->coffee, $this->warehouse, '10.5']]);

        $result = $this->allocator->allocate($order, 1);

        $this->assertTrue($result->applicable);
        $this->assertSame(AllocationResult::ALL, $result->kind());
        $taken = InventoryAllocation::query()->with('inventory.lot')->orderBy('id')->get()
            ->map(fn ($allocation) => [$allocation->inventory->lot->lot_no, (string) $allocation->quantity])->all();
        // 期限切れは取らない。期限のあるロット（近い順）→ 期限が空のロット（最初の入庫日の古い順）。
        $this->assertSame([['L-NEAR', '3.00'], ['L-FAR', '3.00'], ['L-NOEXP-OLD', '3.00'], ['L-NOEXP-NEW', '1.50']], $taken);
        $this->assertSame('0.00', (string) $this->stockOf($this->warehouse, $this->coffee, $expired)->allocated_quantity);

        $order->refresh();
        $this->assertSame(OrderAllocationStatus::Allocated, $order->allocation_status);
        $this->assertSame(2, $order->version, '引当で受注の version が＋1される');
        $this->assertAllocationTotalsAgree();

        // 履歴：区分3 引当・関連元1 受注・操作者が入る。
        $transaction = InventoryTransaction::query()->where('transaction_type', InventoryTransactionType::Allocate->value)->first();
        $this->assertSame(InventoryReferenceType::Order, $transaction->reference_type);
        $this->assertSame($order->id, $transaction->reference_id);
        $this->assertSame($this->user->id, $transaction->created_by);
    }

    // 一部引当：足りる分だけ引き当て、残りは未引当で残る。値引き・備考の行は対象外
    public function test_partial_allocation_and_non_product_lines_are_ignored(): void
    {
        $this->receiveStock($this->warehouse, $this->paper, null, '6');
        $order = $this->makeOrder([
            [$this->paper, $this->warehouse, '10'],
            [null, null, null, DetailType::Discount],
            [null, null, null, DetailType::Note],
        ]);

        $result = $this->allocator->allocate($order, 1);

        $this->assertSame(AllocationResult::PARTIAL, $result->kind());
        $this->assertSame('1 行を引き当てました。在庫が足りず、1 行に未引当が残っています（行 1：あと 4個）。', $result->message());
        $detail = $order->details()->where('line_no', 1)->first();
        $this->assertSame('6.00', (string) $detail->allocated_quantity);
        $this->assertSame('4.00', $detail->unallocatedQuantity());
        $this->assertSame(OrderAllocationStatus::PartiallyAllocated, $order->refresh()->allocation_status);
        $this->assertSame('0.00', (string) $order->details()->where('line_no', 2)->value('allocated_quantity'));
        $this->assertAllocationTotalsAgree();

        // 在庫が0のまま引き当て直すと「引き当てられなかった」（例外ではない）。
        $versionBefore = $order->refresh()->version;
        $again = $this->allocator->allocate($order, $versionBefore);
        $this->assertSame(AllocationResult::NONE, $again->kind());
        $this->assertSame('在庫が足りず、引き当てられませんでした。', $again->message());
        $this->assertSame($versionBefore, $order->refresh()->version, '1つも引き当てられなければ version を進めない（レビュー R8）');
    }

    // 不良品の倉庫の在庫は引き当てない
    public function test_defective_warehouse_is_not_allocated(): void
    {
        $defective = $this->makeWarehouse('WH0009', '不良品倉庫', WarehouseType::Defective);
        $this->receiveStock($this->warehouse, $this->paper, null, '1');
        // 不良品の倉庫の在庫は返品などで入る（ここではサービスの入庫で入れる）。
        $this->receiveStock($defective, $this->paper, null, '5');
        $order = $this->makeOrder([[$this->paper, $defective, '3']]);

        $result = $this->allocator->allocate($order, 1);

        $this->assertSame(AllocationResult::NONE, $result->kind());
        $this->assertSame('0.00', (string) $this->stockOf($defective, $this->paper)->allocated_quantity);
    }

    // 同じ受注に同じ商品・同じ倉庫の行が2つ：上の行から取り、受注明細の行ごとにサービスを呼ぶ
    public function test_two_lines_of_the_same_product_take_from_the_upper_line_first(): void
    {
        $this->receiveStock($this->warehouse, $this->paper, null, '5');
        $order = $this->makeOrder([[$this->paper, $this->warehouse, '3'], [$this->paper, $this->warehouse, '4']]);

        $result = $this->allocator->allocate($order, 1);

        $this->assertSame(AllocationResult::PARTIAL, $result->kind());
        $this->assertSame(['3.00', '2.00'], $order->details()->orderBy('line_no')->pluck('allocated_quantity')->map(fn ($v) => (string) $v)->all());
        $this->assertSame(2, InventoryTransaction::query()->where('transaction_type', InventoryTransactionType::Allocate->value)->count());
        $this->assertAllocationTotalsAgree();
    }

    // 2つの受注が同じ在庫を取り合う：先に引き当てた受注が取り、あとの受注は残りだけ
    public function test_two_orders_compete_for_the_same_stock(): void
    {
        $this->receiveStock($this->warehouse, $this->paper, null, '8');
        $first = $this->makeOrder([[$this->paper, $this->warehouse, '5']]);
        $second = $this->makeOrder([[$this->paper, $this->warehouse, '5']]);

        $this->allocator->allocate($first, 1);
        $result = $this->allocator->allocate($second, 1);

        $this->assertSame(AllocationResult::PARTIAL, $result->kind());
        $this->assertSame('5.00', (string) $first->details()->value('allocated_quantity'));
        $this->assertSame('3.00', (string) $second->details()->value('allocated_quantity'));
        $this->assertSame('0.00', $this->stockOf($this->warehouse, $this->paper)->available_quantity);
        $this->assertAllocationTotalsAgree();
    }

    // 画面を開いたあとに別の人が引き当てた（version 違い）なら競合で止まり、何も変わらない
    public function test_version_mismatch_is_a_conflict(): void
    {
        $this->receiveStock($this->warehouse, $this->paper, null, '8');
        $order = $this->makeOrder([[$this->paper, $this->warehouse, '5']]);
        $this->allocator->allocate($order, 1);

        $this->expectException(FulfillmentException::class);
        $this->expectExceptionMessage(Order::CONFLICT_MESSAGE);

        $this->allocator->allocate($order, 1);
    }

    // 受注確定でない受注・未引当の行が無い受注は「対象外」（何も更新しない）
    public function test_not_applicable_orders_are_left_untouched(): void
    {
        $this->receiveStock($this->warehouse, $this->paper, null, '8');
        $draft = $this->makeOrder([[$this->paper, $this->warehouse, '5']], OrderStatus::Draft);

        $result = $this->allocator->allocate($draft, 1);

        $this->assertFalse($result->applicable);
        $this->assertSame(1, $draft->refresh()->version);
        $this->assertSame(0, InventoryAllocation::count());
    }

    // 棚卸中の倉庫でも引当・引当解除は止まらない
    public function test_allocate_and_release_are_not_stopped_during_stocktake(): void
    {
        $this->receiveStock($this->warehouse, $this->paper, null, '8');
        $this->makeStocktake($this->warehouse, StocktakeStatus::InProgress);
        $order = $this->makeOrder([[$this->paper, $this->warehouse, '5']]);

        $this->allocator->allocate($order, 1);
        $this->assertSame('5.00', (string) $this->stockOf($this->warehouse, $this->paper)->allocated_quantity);

        $released = $this->allocator->release($order, $order->refresh()->version);
        $this->assertSame('5.00', $released->total);
        $this->assertSame('0.00', (string) $this->stockOf($this->warehouse, $this->paper)->allocated_quantity);
        $this->assertSame(0, InventoryAllocation::count(), '数が0になった引当の行は消える');
        $this->assertSame(OrderAllocationStatus::Unallocated, $order->refresh()->allocation_status);
        $this->assertAllocationTotalsAgree();
    }

    // 引当解除は指示していない分だけ。行ごとの解除はその受注明細だけ
    public function test_release_only_uninstructed_quantity_and_by_line(): void
    {
        $this->receiveStock($this->warehouse, $this->paper, null, '20');
        $this->receiveStock($this->warehouse, $this->coffee, $this->makeLot($this->coffee, 'L1'), '20');
        $order = $this->makeOrder([[$this->paper, $this->warehouse, '5'], [$this->coffee, $this->warehouse, '4']]);
        $this->allocator->allocate($order, 1);

        // 1行目のうち2つに出荷指示を出したことにする（出荷指示のサービスはフェーズ4）。
        $paperAllocation = InventoryAllocation::query()->where('order_detail_id', $order->details()->where('line_no', 1)->value('id'))->first();
        $paperAllocation->instructed_quantity = '2';
        $paperAllocation->save();

        $coffeeDetailId = $order->details()->where('line_no', 2)->value('id');
        $byLine = $this->allocator->release($order, $order->refresh()->version, $coffeeDetailId);
        $this->assertSame(1, $byLine->lineCount);
        $this->assertSame('5.00', (string) $order->details()->where('line_no', 1)->value('allocated_quantity'), '行ごとの解除は他の行に触らない');

        $all = $this->allocator->release($order, $order->refresh()->version);
        $this->assertSame('3.00', $all->total);
        $this->assertSame('引当を外しました（1 行）。出荷指示を出している分（2）は外していません。', $all->message());
        $this->assertSame('2.00', (string) $paperAllocation->refresh()->quantity);
        $this->assertAllocationTotalsAgree();

        // 外せる分が無ければ拒否。
        $this->expectException(FulfillmentException::class);
        $this->allocator->release($order, $order->refresh()->version);
    }

    // 引当解除で引当残数がマイナスになる呼び出しは拒否される（新しい確認）
    public function test_release_cannot_make_allocated_negative(): void
    {
        $this->receiveStock($this->warehouse, $this->paper, null, '5');

        $this->expectException(StockOperationException::class);

        DB::transaction(fn () => $this->stock->release(
            [StockLine::decrease($this->warehouse->id, $this->paper->id, null, '1')], 1, CarbonImmutable::now()
        ));
    }

    // ship：1つの在庫の行に出庫と引当解除の2行。reverse は区分の違う2行を戻し、足し上げ（004a D13）が成り立つ
    public function test_ship_writes_issue_and_release_and_reverse_restores_both(): void
    {
        $this->receiveStock($this->warehouse, $this->paper, null, '10');
        $order = $this->makeOrder([[$this->paper, $this->warehouse, '6']]);
        $this->allocator->allocate($order, 1);

        DB::transaction(fn () => $this->stock->ship(
            [StockLine::decrease($this->warehouse->id, $this->paper->id, null, '6')], 77, CarbonImmutable::now()
        ));

        $inventory = $this->stockOf($this->warehouse, $this->paper);
        $this->assertSame(['4.00', '0.00'], [(string) $inventory->actual_quantity, (string) $inventory->allocated_quantity]);
        $rows = InventoryTransaction::query()->where('reference_type', InventoryReferenceType::Shipment->value)->orderBy('id')->get();
        $this->assertSame(
            [[InventoryTransactionType::Issue, '-6.00'], [InventoryTransactionType::Release, '-6.00']],
            $rows->map(fn ($row) => [$row->transaction_type, (string) $row->quantity])->all()
        );

        // 取り消し（関連元：出荷）。実在庫・引当残数が戻り、元の行ごとに逆向きの行が書かれる。
        DB::transaction(fn () => $this->stock->reverse(InventoryReferenceType::Shipment, 77, CarbonImmutable::now()));

        $inventory->refresh();
        $this->assertSame(['10.00', '6.00'], [(string) $inventory->actual_quantity, (string) $inventory->allocated_quantity]);
        $this->assertSame(4, InventoryTransaction::query()->where('reference_type', InventoryReferenceType::Shipment->value)->count());

        $actual = bcadd((string) $inventory->transactions()->whereNotIn('transaction_type', [3, 4])->sum('quantity'), '0', 2);
        $allocated = bcadd((string) $inventory->transactions()->whereIn('transaction_type', [3, 4])->sum('quantity'), '0', 2);
        $this->assertSame(['10.00', '6.00'], [$actual, $allocated]);
    }

    // ship：実在庫を超える出荷は拒否。棚卸中は止まる
    public function test_ship_rejects_more_than_actual_and_stops_during_stocktake(): void
    {
        $this->receiveStock($this->warehouse, $this->paper, null, '3');
        // 棚卸で実在庫が引当を下回った状態（引当残数 5・実在庫 3）を作る（テストの準備だけ）。
        $inventory = $this->stockOf($this->warehouse, $this->paper);
        $inventory->allocated_quantity = '5.00';
        $inventory->save();

        try {
            DB::transaction(fn () => $this->stock->ship(
                [StockLine::decrease($this->warehouse->id, $this->paper->id, null, '5')], 1, CarbonImmutable::now()
            ));
            $this->fail('実在庫が足りない例外が投げられませんでした。');
        } catch (StockOperationException $exception) {
            $this->assertSame(StockOperationException::ACTUAL_WOULD_GO_NEGATIVE, $exception->reason);
            $this->assertSame('コピー用紙の実在庫が足りません。実在庫 3、出荷 5', $exception->getMessage());
        }

        $this->makeStocktake($this->warehouse, StocktakeStatus::InProgress);

        $this->expectException(StockOperationException::class);
        DB::transaction(fn () => $this->stock->ship(
            [StockLine::decrease($this->warehouse->id, $this->paper->id, null, '1')], 2, CarbonImmutable::now()
        ));
    }

    // ship は1つの在庫の行に1行（同じ在庫の行を2行渡すのは呼び出し側の誤り）。受注は reverse で戻さない
    public function test_ship_rejects_duplicate_lines_and_order_reverse_is_forbidden(): void
    {
        $this->receiveStock($this->warehouse, $this->paper, null, '10');

        try {
            DB::transaction(fn () => $this->stock->ship([
                StockLine::decrease($this->warehouse->id, $this->paper->id, null, '1'),
                StockLine::decrease($this->warehouse->id, $this->paper->id, null, '2'),
            ], 1, CarbonImmutable::now()));
            $this->fail('重複の例外が投げられませんでした。');
        } catch (LogicException) {
            $this->assertTrue(true);
        }

        $this->expectException(LogicException::class);
        DB::transaction(fn () => $this->stock->reverse(InventoryReferenceType::Order, 1, CarbonImmutable::now()));
    }

    // returnReceive：区分9・関連元7。在庫の行が無ければ作る。棚卸中は止まる
    public function test_return_receive_creates_row_and_stops_during_stocktake(): void
    {
        $other = $this->makeWarehouse('WH0002', '大阪倉庫');

        DB::transaction(fn () => $this->stock->returnReceive(
            [StockLine::increase($other->id, $this->paper->id, null, '2')], 5, CarbonImmutable::now()
        ));

        $this->assertSame('2.00', (string) $this->stockOf($other, $this->paper)->actual_quantity);
        $row = InventoryTransaction::query()->latest('id')->first();
        $this->assertSame([InventoryTransactionType::ReturnReceipt, InventoryReferenceType::SalesReturn], [$row->transaction_type, $row->reference_type]);

        $this->makeStocktake($other, StocktakeStatus::InProgress);

        $this->expectException(StockOperationException::class);
        DB::transaction(fn () => $this->stock->returnReceive(
            [StockLine::increase($other->id, $this->paper->id, null, '1')], 6, CarbonImmutable::now()
        ));
    }
}
