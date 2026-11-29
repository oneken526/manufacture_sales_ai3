<?php

namespace Tests\Feature\Fulfillment;

use App\Enums\DetailType;
use App\Enums\OrderAllocationStatus;
use App\Enums\OrderStatus;
use App\Enums\PermissionCode;
use App\Models\Product;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Feature\Fulfillment\Concerns\CreatesFulfillmentFixtures;
use Tests\TestCase;

/**
 * 受注の状態の作り直し（004b design.html S2・S3）：受注確定の出荷倉庫の確認・完了の受注の手動の 5→2 の拒否・
 * 受注確定のあとの進み具合の決め直し・受注一覧の旧ステータス 3・4 の無視（レビュー R9・R10）。
 */
class OrderStatusAndListTest extends TestCase
{
    use CreatesFulfillmentFixtures, RefreshDatabase;

    private Warehouse $warehouse;

    private Product $paper;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-24 10:00:00');

        $this->setUpCompanyAndUser([PermissionCode::OrderView, PermissionCode::OrderUpdate]);
        $this->warehouse = $this->makeWarehouse('WH0001', '本社倉庫');
        $this->customer = $this->makeCustomer('C0001', $this->warehouse);
        $this->paper = $this->makeProduct('P0001', 'コピー用紙');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_confirmation_requires_warehouse_on_every_product_line(): void
    {
        $order = $this->makeOrder([
            [$this->paper, $this->warehouse, '1'],
            [$this->paper, null, '2'],
            [null, null, null, DetailType::Note],
            [$this->paper, null, '3'],
        ], OrderStatus::Draft);

        $this->patch(route('orders.status.update', $order), ['status' => OrderStatus::Confirmed->value, 'version' => 1])
            ->assertSessionHas('error', '出荷倉庫が入っていない行があります（行 2・行 4）。受注を編集して出荷倉庫を選んでください。');
        $this->assertSame(OrderStatus::Draft, $order->refresh()->status);
    }

    public function test_confirmation_refreshes_progress_and_completed_cannot_be_reverted_manually(): void
    {
        // 区分1の行が無い受注は、受注確定のあと引当状況が「引当済」（受注残の合計0。S2 の決め方）。
        $notesOnly = $this->makeOrder([[null, null, null, DetailType::Note]], OrderStatus::Draft);
        $this->patch(route('orders.status.update', $notesOnly), ['status' => OrderStatus::Confirmed->value, 'version' => 1])->assertSessionHas('status');
        $this->assertSame(OrderAllocationStatus::Allocated, $notesOnly->refresh()->allocation_status);

        $completed = $this->makeOrder([[$this->paper, $this->warehouse, '1']], OrderStatus::Completed);
        $this->patch(route('orders.status.update', $completed), ['status' => OrderStatus::Confirmed->value, 'version' => 1])
            ->assertSessionHas('error', 'この受注は「完了」から「受注確定」へ変更できません。画面を開き直して最新の状態を確認してください。');
        $this->assertSame(OrderStatus::Completed, $completed->refresh()->status);
    }

    public function test_list_ignores_old_status_values(): void
    {
        $draft = $this->makeOrder([[$this->paper, $this->warehouse, '1']], OrderStatus::Draft);
        $cancelled = $this->makeOrder([[$this->paper, $this->warehouse, '1']], OrderStatus::Cancelled);

        // 旧「引当済」3・「一部出荷」4 だけが送られたら、既定（作成中・受注確定・完了）に戻す（キャンセルを出さない）。
        $this->get(route('orders.index', ['status' => ['3', '4']]))->assertOk()
            ->assertSee($draft->order_no)->assertDontSee($cancelled->order_no);

        // 旧値と今の値が混ざっていれば、今の値だけで絞る。
        $this->get(route('orders.index', ['status' => ['4', (string) OrderStatus::Cancelled->value]]))->assertOk()
            ->assertSee($cancelled->order_no)->assertDontSee($draft->order_no);
    }
}
