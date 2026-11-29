<?php

namespace Tests\Feature\Fulfillment;

use App\Enums\InventoryDocumentStatus;
use App\Enums\InventoryReferenceType;
use App\Enums\InventoryTransactionType;
use App\Enums\OrderStatus;
use App\Enums\ReturnCondition;
use App\Enums\ReturnReason;
use App\Enums\WarehouseType;
use App\Exceptions\FulfillmentException;
use App\Exceptions\StockOperationException;
use App\Models\InventoryTransaction;
use App\Models\Order;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\Warehouse;
use App\Services\Fulfillment\OrderAllocator;
use App\Services\Fulfillment\ReturnRecorder;
use App\Services\Fulfillment\ShipmentConfirmer;
use App\Services\Fulfillment\ShipmentInstructor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Feature\Fulfillment\Concerns\CreatesFulfillmentFixtures;
use Tests\TestCase;

/**
 * 返品（004b coding_plan フェーズ7）：良品・不良品を分けて元のロットに戻す、取り消しで戻る、受注は変わらない、返品できる数の上限。
 */
class ReturnTest extends TestCase
{
    use CreatesFulfillmentFixtures, RefreshDatabase;

    private Warehouse $warehouse;

    private Warehouse $defective;

    private Product $water;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-24 10:00:00');

        $this->setUpCompanyAndUser();
        $this->warehouse = $this->makeWarehouse('WH0001', '本社倉庫');
        $this->defective = $this->makeWarehouse('WH0009', '不良品倉庫', WarehouseType::Defective);
        $this->customer = $this->makeCustomer('C0001', $this->warehouse);
        $this->water = $this->makeProduct('P0002', 'ミネラルウォーター', lotManaged: true);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function shippedShipment(): Shipment
    {
        $lot = $this->makeLot($this->water, 'W1', '2027-03-31');
        $this->receiveStock($this->warehouse, $this->water, $lot, '10');
        $order = $this->makeOrder([[$this->water, $this->warehouse, '5']]);
        app(OrderAllocator::class)->allocate($order, 1);
        app(ShipmentInstructor::class)->bulkCreate([$order->id], $this->warehouse->id, '2026-11-24', $this->user->id);
        $shipment = Shipment::query()->firstOrFail();
        app(ShipmentConfirmer::class)->confirm($shipment, null, '2026-11-24', null, $this->user->id);

        return $shipment->refresh();
    }

    public function test_return_good_and_defective_to_original_lot_and_cancel(): void
    {
        $shipment = $this->shippedShipment();
        $detail = $shipment->details()->firstOrFail();
        $lot = $detail->inventory->lot;

        try {
            app(ReturnRecorder::class)->register($shipment, [
                'return_date' => '2026-11-24', 'reason' => ReturnReason::Defective->value,
                'lines' => [$detail->id => ['quantity' => '1', 'condition' => ReturnCondition::Good->value, 'warehouse_id' => $this->defective->id]],
            ], $this->user->id);
            $this->fail('区分と倉庫の種類が合わない返品が通りました。');
        } catch (FulfillmentException $exception) {
            $this->assertSame('行 1（ミネラルウォーター）：良品は通常の倉庫、不良品は不良品の倉庫を選んでください。', $exception->getMessage());
        }

        $return = app(ReturnRecorder::class)->register($shipment, [
            'return_date' => '2026-11-24', 'reason' => ReturnReason::Defective->value, 'note' => null,
            'lines' => [$detail->id => ['quantity' => '2', 'condition' => ReturnCondition::Defective->value, 'warehouse_id' => $this->defective->id]],
        ], $this->user->id);

        $this->assertMatchesRegularExpression('/^RT202611\d{4}$/', $return->return_no);
        $this->assertSame('2.00', (string) $this->stockOf($this->defective, $this->water, $lot)->actual_quantity, '不良品の倉庫に元のロットで入る');
        $this->assertSame('5.00', (string) $this->stockOf($this->warehouse, $this->water, $lot)->actual_quantity);
        $row = InventoryTransaction::query()->where('reference_type', InventoryReferenceType::SalesReturn->value)->firstOrFail();
        $this->assertSame(InventoryTransactionType::ReturnReceipt, $row->transaction_type);

        // 元の受注は変えない（出荷済数を減らさない・完了のまま）。
        $order = Order::find($shipment->order_id);
        $this->assertSame(OrderStatus::Completed, $order->status);
        $this->assertSame('5.00', (string) $order->details()->value('shipped_quantity'));

        // 良品の残り（返品できる数 3）を超えては返品できない。
        try {
            app(ReturnRecorder::class)->register($shipment, [
                'return_date' => '2026-11-24', 'reason' => ReturnReason::WrongQuantity->value,
                'lines' => [$detail->id => ['quantity' => '4', 'condition' => ReturnCondition::Good->value, 'warehouse_id' => $this->warehouse->id]],
            ], $this->user->id);
            $this->fail('返品できる数を超えた返品が通りました。');
        } catch (FulfillmentException $exception) {
            $this->assertStringContainsString('返品できる数（3）より多くは返品できません。', $exception->getMessage());
        }

        // 取り消していない返品がある出荷は確定を取り消せない → 返品を取り消すと在庫が戻り、確定を取り消せる。
        app(ReturnRecorder::class)->cancel($return, 1, $this->user->id);
        $this->assertSame(InventoryDocumentStatus::Cancelled, $return->refresh()->status);
        $this->assertSame('0.00', (string) $this->stockOf($this->defective, $this->water, $lot)->actual_quantity);

        app(ShipmentConfirmer::class)->cancelConfirmation($shipment, $shipment->version);
        $this->assertSame(OrderStatus::Confirmed, Order::find($shipment->order_id)->status);
    }

    // 画面：出荷詳細の「＋ 返品」→ 返品の登録 → 返品詳細 → 一覧 → 取り消し。受注詳細・出荷詳細に返品のカード
    public function test_return_screens(): void
    {
        $this->grantPermissions($this->user, [
            \App\Enums\PermissionCode::OrderView, \App\Enums\PermissionCode::ShipmentView,
            \App\Enums\PermissionCode::ReturnView, \App\Enums\PermissionCode::ReturnCreate, \App\Enums\PermissionCode::InventoryView,
        ]);
        $shipment = $this->shippedShipment();
        $detailId = $shipment->details()->value('id');

        $this->get(route('shipments.show', $shipment))->assertOk()->assertSee('＋ 返品');
        $this->get(route('shipments.returns.create', $shipment))->assertOk()->assertSee('返品できる数');

        // 理由「その他」は備考が必須。区分と倉庫が合わなければ赤い文字。
        $this->post(route('shipments.returns.store', $shipment), [
            'return_date' => '2026-11-24', 'reason' => ReturnReason::Other->value, 'note' => '',
            'lines' => [$detailId => ['quantity' => '1', 'condition' => ReturnCondition::Good->value, 'warehouse_id' => $this->defective->id]],
        ])->assertSessionHasErrors(['note', "lines.{$detailId}.warehouse_id"]);

        $this->post(route('shipments.returns.store', $shipment), [
            'return_date' => '2026-11-24', 'reason' => ReturnReason::WrongItem->value,
            'lines' => [$detailId => ['quantity' => '1', 'condition' => ReturnCondition::Good->value, 'warehouse_id' => $this->warehouse->id]],
        ])->assertRedirect();

        $return = \App\Models\ReturnSlip::query()->firstOrFail();
        $this->get(route('returns.show', $return))->assertOk()->assertSee($return->return_no)->assertSee('取り消す');
        $this->get(route('returns.index'))->assertOk()->assertSee($return->return_no);
        $this->get(route('orders.show', $shipment->order_id))->assertOk()->assertSee($return->return_no);
        $this->get(route('shipments.show', $shipment))->assertOk()->assertSee($return->return_no);

        $this->patch(route('returns.cancel', $return), ['version' => 1])->assertSessionHas('status');
        $this->assertSame(InventoryDocumentStatus::Cancelled, $return->refresh()->status);
    }

    // 返品の取り消しで有効在庫がマイナスになるなら拒否（004a の reverse のまま）
    public function test_return_cancel_rejected_when_stock_used(): void
    {
        $shipment = $this->shippedShipment();
        $detail = $shipment->details()->firstOrFail();
        $return = app(ReturnRecorder::class)->register($shipment, [
            'return_date' => '2026-11-24', 'reason' => ReturnReason::CustomerReason->value,
            'lines' => [$detail->id => ['quantity' => '5', 'condition' => ReturnCondition::Good->value, 'warehouse_id' => $this->warehouse->id]],
        ], $this->user->id);

        // 戻った在庫を別の受注が引き当てる（有効在庫 10 → 0）。
        $other = $this->makeOrder([[$this->water, $this->warehouse, '10']]);
        app(OrderAllocator::class)->allocate($other, 1);

        $this->expectException(StockOperationException::class);
        app(ReturnRecorder::class)->cancel($return, 1, $this->user->id);
    }
}
