<?php

namespace Tests\Feature\Fulfillment;

use App\Enums\InventoryDocumentStatus;
use App\Enums\InventoryReferenceType;
use App\Enums\InventoryTransactionType;
use App\Enums\OrderShipmentStatus;
use App\Enums\OrderStatus;
use App\Enums\ReturnReason;
use App\Enums\ShipmentStatus;
use App\Enums\StocktakeStatus;
use App\Exceptions\FulfillmentException;
use App\Exceptions\StockOperationException;
use App\Models\InventoryAllocation;
use App\Models\InventoryTransaction;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\Warehouse;
use App\Services\Fulfillment\OrderAllocator;
use App\Services\Fulfillment\ShipmentConfirmer;
use App\Services\Fulfillment\ShipmentInstructor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Fulfillment\Concerns\CreatesFulfillmentFixtures;
use Tests\TestCase;

/**
 * 出荷指示・出荷確定・取り消し（004b coding_plan フェーズ4 の Feature テスト）。
 *
 * 指示より少なく確定したときの残りの引当・確定数0の行・棚卸中の確定の停止・実在庫を超える確定の拒否・確定の取り消しの足し上げ・
 * 全部出荷したときの完了（2→5）と取り消しでの受注確定への戻り（5→2）を確かめる。
 */
class ShipmentTest extends TestCase
{
    use CreatesFulfillmentFixtures, RefreshDatabase;

    private OrderAllocator $allocator;

    private ShipmentInstructor $instructor;

    private ShipmentConfirmer $confirmer;

    private Warehouse $warehouse;

    private Product $paper;

    private Product $water;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-24 10:00:00');

        $this->allocator = app(OrderAllocator::class);
        $this->instructor = app(ShipmentInstructor::class);
        $this->confirmer = app(ShipmentConfirmer::class);

        $this->setUpCompanyAndUser();
        $this->warehouse = $this->makeWarehouse('WH0001', '本社倉庫');
        $this->customer = $this->makeCustomer('C0001', $this->warehouse);
        $this->paper = $this->makeProduct('P0001', 'コピー用紙');
        $this->water = $this->makeProduct('P0002', 'ミネラルウォーター', lotManaged: true);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * 受注を作って引き当て、その倉庫の引当をすべて指示した出荷を返す。
     *
     * @param  array<int, array{0: Product, 1: string}>  $lines
     */
    private function instructedShipment(array $lines): Shipment
    {
        $order = $this->makeOrder(array_map(fn ($line) => [$line[0], $this->warehouse, $line[1]], $lines));
        $this->allocator->allocate($order, 1);
        $order->refresh();

        $quantities = $this->instructor->formLines($order, $this->warehouse->id)
            ->mapWithKeys(fn ($line) => [$line['allocation']->id => ['quantity' => $line['instructable']]])->all();

        return $this->instructor->create($order, $this->warehouse->id, [
            'planned_shipment_date' => '2026-11-25',
            'delivery_address_id' => null,
            'note' => null,
            'lines' => $quantities,
        ], $order->version, $this->user->id);
    }

    private function quantitiesOf(Shipment $shipment, array $byLineNo): array
    {
        return $shipment->details()->get()->mapWithKeys(fn ($detail) => [$detail->id => ['quantity' => $byLineNo[$detail->line_no]]])->all();
    }

    // 出荷指示：在庫は動かず、引当の行の指示数だけが動く。受注の version が＋1
    public function test_instruction_only_moves_instructed_quantity(): void
    {
        $this->receiveStock($this->warehouse, $this->paper, null, '10');
        $shipment = $this->instructedShipment([[$this->paper, '6']]);

        $this->assertMatchesRegularExpression('/^SH202611\d{4}$/', $shipment->shipment_no);
        $this->assertSame(ShipmentStatus::Instructed, $shipment->refresh()->status);
        $this->assertSame('6.00', (string) InventoryAllocation::query()->value('instructed_quantity'));
        $inventory = $this->stockOf($this->warehouse, $this->paper);
        $this->assertSame(['10.00', '6.00'], [(string) $inventory->actual_quantity, (string) $inventory->allocated_quantity]);
        $this->assertSame(0, InventoryTransaction::query()->where('reference_type', InventoryReferenceType::Shipment->value)->count());

        // 指示中の分は引当解除できない。
        $order = $shipment->order()->first();
        $this->expectException(FulfillmentException::class);
        $this->allocator->release($order, $order->version);
    }

    // 指示より少なく確定：残りは引当のまま受注に戻り、確定数0の行も残る。2行の履歴
    public function test_confirm_less_than_instructed_keeps_remaining_allocation(): void
    {
        $this->receiveStock($this->warehouse, $this->paper, null, '10');
        $lot = $this->makeLot($this->water, 'W1', '2027-03-31');
        $this->receiveStock($this->warehouse, $this->water, $lot, '5');
        $shipment = $this->instructedShipment([[$this->paper, '6'], [$this->water, '2']]);

        $completed = $this->confirmer->confirm($shipment, $this->quantitiesOf($shipment, [1 => '4', 2 => '0']), '2026-11-24', $shipment->version, $this->user->id);

        $this->assertFalse($completed);
        $shipment->refresh();
        $this->assertSame(ShipmentStatus::Shipped, $shipment->status);
        $this->assertSame(['4.00', '0.00'], $shipment->details()->orderBy('line_no')->pluck('quantity')->map(fn ($v) => (string) $v)->all(), '確定数0の行も残す');

        $order = Order::find($shipment->order_id);
        [$paperLine, $waterLine] = $order->details()->orderBy('line_no')->get()->all();
        $this->assertSame(['4.00', '2.00'], [(string) $paperLine->shipped_quantity, (string) $paperLine->allocated_quantity]);
        $this->assertSame(['0.00', '2.00'], [(string) $waterLine->shipped_quantity, (string) $waterLine->allocated_quantity]);
        $this->assertSame('0.00', bcadd((string) InventoryAllocation::query()->sum('instructed_quantity'), '0', 2), '指示は閉じる');
        $this->assertSame(OrderShipmentStatus::PartiallyShipped, $order->shipment_status);

        $inventory = $this->stockOf($this->warehouse, $this->paper);
        $this->assertSame(['6.00', '2.00'], [(string) $inventory->actual_quantity, (string) $inventory->allocated_quantity]);
        $this->assertSame(
            [InventoryTransactionType::Issue, InventoryTransactionType::Release],
            InventoryTransaction::query()->where('reference_type', InventoryReferenceType::Shipment->value)->orderBy('id')->pluck('transaction_type')->all()
        );
        $this->assertAllocationTotalsAgree();
    }

    // 全部出荷すると完了（2→5）。確定の取り消しで受注確定へ戻り（5→2）、引当・指示数・在庫が元に戻る
    public function test_full_shipment_completes_order_and_cancellation_reverts(): void
    {
        $this->receiveStock($this->warehouse, $this->paper, null, '10');
        $shipment = $this->instructedShipment([[$this->paper, '6']]);

        $this->assertTrue($this->confirmer->confirm($shipment, null, '2026-11-24', null, $this->user->id));
        $order = Order::find($shipment->order_id);
        $this->assertSame(OrderStatus::Completed, $order->status);
        $this->assertSame(0, InventoryAllocation::count(), '全部出荷したら引当の行は消える');

        $this->confirmer->cancelConfirmation($shipment, $shipment->refresh()->version);

        $order->refresh();
        $this->assertSame(OrderStatus::Confirmed, $order->status);
        $this->assertSame(
            [[2, 5], [5, 2]],
            OrderStatusHistory::query()->where('order_id', $order->id)->whereNotNull('from_status')->orderBy('id')->get()
                ->map(fn ($h) => [$h->from_status->value, $h->to_status->value])->all()
        );
        $shipment->refresh();
        $this->assertSame(ShipmentStatus::Instructed, $shipment->status);
        $this->assertNull($shipment->shipment_date);
        $detail = $shipment->details()->first();
        $this->assertSame(['6.00', null], [(string) $detail->instructed_quantity, $detail->quantity]);
        $allocation = InventoryAllocation::query()->first();
        $this->assertSame(['6.00', '6.00'], [(string) $allocation->quantity, (string) $allocation->instructed_quantity]);
        $inventory = $this->stockOf($this->warehouse, $this->paper);
        $this->assertSame(['10.00', '6.00'], [(string) $inventory->actual_quantity, (string) $inventory->allocated_quantity]);
        $this->assertAllocationTotalsAgree();

        // もう一度確定できる（取り消しの行は2回戻さない）。
        $this->confirmer->confirm($shipment, null, '2026-11-24', null, $this->user->id);
        $this->assertSame('4.00', (string) $this->stockOf($this->warehouse, $this->paper)->actual_quantity);
        $this->assertAllocationTotalsAgree();
    }

    // 部分確定 → 確定の取り消し：指示数が確定数に戻り、確定数0の行は消え、行番号を振り直す。そのあと残りの引当で別の出荷指示を作れる
    public function test_partial_confirmation_then_cancellation_and_new_instruction(): void
    {
        $this->receiveStock($this->warehouse, $this->paper, null, '10');
        $lot = $this->makeLot($this->water, 'W1', '2027-03-31');
        $this->receiveStock($this->warehouse, $this->water, $lot, '5');
        $shipment = $this->instructedShipment([[$this->water, '2'], [$this->paper, '6']]);
        $this->assertSame([1, 2], $shipment->details()->orderBy('line_no')->pluck('line_no')->all());

        // 1行目（水）は0、2行目（紙）は 6 のうち 4 を確定。
        $this->confirmer->confirm($shipment, $this->quantitiesOf($shipment, [1 => '0', 2 => '4']), '2026-11-24', $shipment->version, $this->user->id);
        $this->assertAllocationTotalsAgree();

        $this->confirmer->cancelConfirmation($shipment, $shipment->refresh()->version);

        $details = $shipment->details()->orderBy('line_no')->get();
        $this->assertCount(1, $details, '確定数0の行は消える');
        $this->assertSame([1, '4.00', null], [$details[0]->line_no, (string) $details[0]->instructed_quantity, $details[0]->quantity], '指示数が確定数に戻り、行番号を振り直す');
        $this->assertAllocationTotalsAgree();

        // 残りの引当（水 2・紙 2）で別の出荷指示を作れる。
        $order = Order::find($shipment->order_id);
        $lines = $this->instructor->formLines($order, $this->warehouse->id)
            ->mapWithKeys(fn ($line) => [$line['allocation']->id => ['quantity' => $line['instructable']]])->all();
        $this->assertSame(['2.00', '2.00'], array_values(array_map(fn ($line) => $line['quantity'], $lines)));
        $second = $this->instructor->create($order, $this->warehouse->id, ['planned_shipment_date' => '2026-11-25', 'lines' => $lines], $order->version, $this->user->id);
        $this->assertSame(2, $second->details()->count());
        $this->assertAllocationTotalsAgree();
    }

    // 3つの数（受注明細の引当数＝引当の行の合計＝在庫の引当残数）が、引当・指示・確定・取り消し・解除のどの操作のあとでも一致する
    public function test_allocation_totals_agree_after_every_operation(): void
    {
        $this->receiveStock($this->warehouse, $this->paper, null, '10');
        $order = $this->makeOrder([[$this->paper, $this->warehouse, '8']]);

        $this->allocator->allocate($order, 1);
        $this->assertAllocationTotalsAgree();

        $order->refresh();
        $allocationId = InventoryAllocation::query()->value('id');
        $shipment = $this->instructor->create($order, $this->warehouse->id, ['planned_shipment_date' => '2026-11-24', 'lines' => [$allocationId => ['quantity' => '5']]], $order->version, $this->user->id);
        $this->assertAllocationTotalsAgree();

        $this->confirmer->confirm($shipment, null, '2026-11-24', null, $this->user->id);
        $this->assertAllocationTotalsAgree();

        $this->confirmer->cancelConfirmation($shipment, $shipment->refresh()->version);
        $this->assertAllocationTotalsAgree();

        $this->instructor->cancel($shipment, $shipment->refresh()->version, $this->user->id);
        $this->allocator->release($order, $order->refresh()->version);
        $this->assertSame(0, InventoryAllocation::count(), '数が0になった引当の行は消える');
        $this->assertAllocationTotalsAgree();
    }

    // 棚卸中の倉庫：出荷指示は止めないが、出荷確定は止まる
    public function test_stocktake_in_progress_stops_confirmation_but_not_instruction(): void
    {
        $this->receiveStock($this->warehouse, $this->paper, null, '10');
        $this->makeStocktake($this->warehouse, StocktakeStatus::InProgress);
        $shipment = $this->instructedShipment([[$this->paper, '3']]);

        $this->expectException(StockOperationException::class);
        $this->confirmer->confirm($shipment, null, '2026-11-24', null, $this->user->id);
    }

    // 実在庫を超える確定は拒否（棚卸で実在庫が引当を下回った在庫）
    public function test_confirmation_beyond_actual_is_rejected(): void
    {
        $this->receiveStock($this->warehouse, $this->paper, null, '10');
        $shipment = $this->instructedShipment([[$this->paper, '6']]);
        // 棚卸で実在庫が 4 に減った状態にする（テストの準備だけ）。
        $inventory = $this->stockOf($this->warehouse, $this->paper);
        $inventory->actual_quantity = '4.00';
        $inventory->save();

        try {
            $this->confirmer->confirm($shipment, null, '2026-11-24', null, $this->user->id);
            $this->fail('実在庫が足りない例外が投げられませんでした。');
        } catch (StockOperationException $exception) {
            $this->assertSame(StockOperationException::ACTUAL_WOULD_GO_NEGATIVE, $exception->reason);
        }

        $this->assertSame(ShipmentStatus::Instructed, $shipment->refresh()->status, '巻き戻る');
    }

    // 期限切れのロットは指示・確定できない。全行0の確定は拒否
    public function test_expired_lot_and_all_zero_are_rejected(): void
    {
        $lot = $this->makeLot($this->water, 'W1', '2026-11-30');
        $this->receiveStock($this->warehouse, $this->water, $lot, '5');
        $shipment = $this->instructedShipment([[$this->water, '2']]);

        try {
            $this->confirmer->confirm($shipment, $this->quantitiesOf($shipment, [1 => '0']), '2026-11-24', $shipment->version, $this->user->id);
            $this->fail('全行0の確定が通りました。');
        } catch (FulfillmentException $exception) {
            $this->assertSame('確定数が全行0です。出せない場合は出荷指示を取り消してください。', $exception->getMessage());
        }

        Carbon::setTestNow('2026-12-01 10:00:00');

        try {
            $this->confirmer->confirm($shipment, null, '2026-12-01', null, $this->user->id);
            $this->fail('期限切れのロットの確定が通りました。');
        } catch (FulfillmentException $exception) {
            $this->assertSame('ミネラルウォーターのロット W1 は期限切れのため出荷できません。出荷指示を取り消し、引当を解除して引き当て直してください。', $exception->getMessage());
        }
    }

    // 出荷指示の修正（差を引当の行へ）と取り消し（論理削除・指示数を戻す）
    public function test_update_and_cancel_instruction(): void
    {
        $this->receiveStock($this->warehouse, $this->paper, null, '10');
        $shipment = $this->instructedShipment([[$this->paper, '6']]);
        $allocationId = InventoryAllocation::query()->value('id');

        $this->instructor->update($shipment, [
            'planned_shipment_date' => '2026-11-26',
            'delivery_address_id' => null,
            'note' => '午前中',
            'lines' => [$allocationId => ['quantity' => '2']],
        ], $shipment->version);

        $this->assertSame('2.00', (string) InventoryAllocation::query()->value('instructed_quantity'));
        $this->assertSame('2026-11-26', $shipment->refresh()->planned_shipment_date->format('Y-m-d'));
        $this->assertSame(2, $shipment->version);

        $this->instructor->cancel($shipment, $shipment->version, $this->user->id);

        $this->assertSoftDeleted('shipments', ['id' => $shipment->id, 'deleted_by' => $this->user->id]);
        $this->assertSame('0.00', (string) InventoryAllocation::query()->value('instructed_quantity'));
        $this->assertSame('6.00', (string) InventoryAllocation::query()->value('quantity'), '引当は受注に残る');
    }

    // 取り消していない返品がある出荷は、確定を取り消せない
    public function test_cancellation_is_rejected_when_active_return_exists(): void
    {
        $this->receiveStock($this->warehouse, $this->paper, null, '10');
        $shipment = $this->instructedShipment([[$this->paper, '3']]);
        $this->confirmer->confirm($shipment, null, '2026-11-24', null, $this->user->id);

        DB::table('returns')->insert([
            'company_id' => $this->companyId, 'return_no' => 'RT2026110001', 'shipment_id' => $shipment->id, 'return_date' => '2026-11-24',
            'reason' => ReturnReason::Defective->value, 'status' => InventoryDocumentStatus::Registered->value, 'created_by' => $this->user->id,
            'version' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->expectException(FulfillmentException::class);
        $this->expectExceptionMessage('取り消していない返品があるため');
        $this->confirmer->cancelConfirmation($shipment, $shipment->refresh()->version);
    }
}
