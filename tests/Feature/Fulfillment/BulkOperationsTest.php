<?php

namespace Tests\Feature\Fulfillment;

use App\Enums\BatchExecutionStatus;
use App\Enums\BatchName;
use App\Enums\OrderStatus;
use App\Enums\PermissionCode;
use App\Enums\ShipmentStatus;
use App\Enums\StocktakeStatus;
use App\Exceptions\FulfillmentException;
use App\Models\BatchExecutionLog;
use App\Models\Order;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\Warehouse;
use App\Services\Fulfillment\AllocationBatchRunner;
use App\Services\Fulfillment\OrderAllocator;
use App\Services\Fulfillment\ShipmentConfirmer;
use App\Services\Fulfillment\ShipmentInstructor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Feature\Fulfillment\Concerns\CreatesFulfillmentFixtures;
use Tests\TestCase;

/**
 * まとめて行う処理（一括引当・出荷指示の一括作成・まとめて確定。004b coding_plan フェーズ5 の Feature テスト）。
 *
 * 一括引当の順番（納期 → 受注日 → 受注番号）と条件（納期の指定・倉庫の指定でその倉庫の行だけ）、多重起動の拒否、
 * 途中のエラーで次へ進むことを確かめる。
 */
class BulkOperationsTest extends TestCase
{
    use CreatesFulfillmentFixtures, RefreshDatabase;

    private AllocationBatchRunner $runner;

    private Warehouse $warehouse;

    private Warehouse $osaka;

    private Product $paper;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-24 10:00:00');

        $this->runner = app(AllocationBatchRunner::class);
        $this->setUpCompanyAndUser([
            PermissionCode::AllocationBatch, PermissionCode::OrderView,
            PermissionCode::ShipmentView, PermissionCode::ShipmentInstruct, PermissionCode::ShipmentConfirm,
        ]);
        $this->warehouse = $this->makeWarehouse('WH0001', '本社倉庫');
        $this->osaka = $this->makeWarehouse('WH0002', '大阪倉庫');
        $this->customer = $this->makeCustomer('C0001', $this->warehouse);
        $this->paper = $this->makeProduct('P0001', 'コピー用紙');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // 順番：納期の早い順 → 同じ納期は受注日の古い順 → 受注番号の昇順。在庫が足りなければ先の受注が取る
    public function test_batch_allocates_in_delivery_date_order(): void
    {
        $this->receiveStock($this->warehouse, $this->paper, null, '7');
        $late = $this->makeOrder([[$this->paper, $this->warehouse, '5']], deliveryDate: '2026-12-20', number: 'SO2026110001');
        $earlyB = $this->makeOrder([[$this->paper, $this->warehouse, '3']], deliveryDate: '2026-12-01', orderDate: '2026-11-21', number: 'SO2026110002');
        $earlyA = $this->makeOrder([[$this->paper, $this->warehouse, '3']], deliveryDate: '2026-12-01', orderDate: '2026-11-20', number: 'SO2026110003');

        $log = $this->runner->run(null, null, $this->user);

        $this->assertSame(BatchExecutionStatus::Succeeded, $log->status);
        $this->assertSame(BatchName::Allocation, $log->batch_name);
        $this->assertSame([3, 3, 0], [$log->total_count, $log->success_count, $log->error_count]);
        $this->assertSame(['SO2026110003', 'SO2026110002', 'SO2026110001'], array_column($log->result_summary['orders'], 'order_no'));
        $this->assertSame(['allocated', 'allocated', 'partial'], array_column($log->result_summary['orders'], 'result'));
        $this->assertSame('1.00', (string) $late->details()->value('allocated_quantity'));
        $this->assertAllocationTotalsAgree();
    }

    // 条件：納期の指定（その日まで）・倉庫の指定（その倉庫の行だけ。同じ受注の他の倉庫の行は引き当てない）
    public function test_batch_conditions_filter_orders_and_lines(): void
    {
        $this->receiveStock($this->warehouse, $this->paper, null, '10');
        $this->receiveStock($this->osaka, $this->paper, null, '10');
        $mixed = $this->makeOrder([[$this->paper, $this->warehouse, '2'], [$this->paper, $this->osaka, '2']], deliveryDate: '2026-11-30');
        $later = $this->makeOrder([[$this->paper, $this->osaka, '2']], deliveryDate: '2026-12-31');

        $this->assertSame(['orders' => 1, 'lines' => 1], $this->runner->countTargets('2026-11-30', $this->osaka->id));

        $this->runner->run('2026-11-30', $this->osaka->id, $this->user);

        $this->assertSame(['0.00', '2.00'], $mixed->details()->orderBy('line_no')->pluck('allocated_quantity')->map(fn ($v) => (string) $v)->all());
        $this->assertSame('0.00', (string) $later->details()->value('allocated_quantity'));
    }

    // 多重起動の拒否。60分を過ぎた実行中の記録は異常終了にしてから始める。0件なら何も記録しない
    public function test_batch_rejects_concurrent_run_and_recovers_stale_log(): void
    {
        $this->receiveStock($this->warehouse, $this->paper, null, '10');
        $this->makeOrder([[$this->paper, $this->warehouse, '2']]);

        $running = new BatchExecutionLog;
        $running->company_id = $this->companyId;
        $running->batch_name = BatchName::Allocation;
        $running->executed_by = $this->user->id;
        $running->started_at = now()->subMinutes(10);
        $running->status = BatchExecutionStatus::Running;
        $running->save();

        try {
            $this->runner->run(null, null, $this->user);
            $this->fail('多重起動が拒否されませんでした。');
        } catch (FulfillmentException $exception) {
            $this->assertStringContainsString('から実行中です。終わってから実行してください。', $exception->getMessage());
        }

        $running->started_at = now()->subMinutes(61);
        $running->save();

        $log = $this->runner->run(null, null, $this->user);

        $this->assertSame(BatchExecutionStatus::Failed, $running->refresh()->status);
        $this->assertSame('終わらないまま60分を過ぎたため、異常終了にしました', $running->error_message);
        $this->assertSame(BatchExecutionStatus::Succeeded, $log->status);

        $count = BatchExecutionLog::count();

        try {
            $this->runner->run(null, null, $this->user);
            $this->fail('対象0件が拒否されませんでした。');
        } catch (FulfillmentException $exception) {
            $this->assertSame('対象の受注がありません。', $exception->getMessage());
        }

        $this->assertSame($count, BatchExecutionLog::count());
    }

    // 途中の1件がエラーでも次の受注へ進む（その受注だけ巻き戻る）
    public function test_batch_continues_after_an_error(): void
    {
        $this->receiveStock($this->warehouse, $this->paper, null, '10');
        // 壊れたデータ：ロット無しで在庫を持つ商品をあとからロット管理にする（引当でサービスが LogicException を投げる）。
        $broken = $this->makeProduct('P0009', '壊れた商品');
        $this->receiveStock($this->warehouse, $broken, null, '10');
        $broken->is_lot_managed = true;
        $broken->save();
        $brokenOrder = $this->makeOrder([[$this->paper, $this->warehouse, '1'], [$broken, $this->warehouse, '2']], deliveryDate: '2026-11-30');
        $ok = $this->makeOrder([[$this->paper, $this->warehouse, '2']], deliveryDate: '2026-12-01');

        // 画面から実行する。実行の直後の結果の詳細には、エラーの件数の赤い帯が出る。
        $banner = 'エラーになった受注が 1 件あります。';
        $this->followingRedirects()->post(route('allocation-batches.store'), [])->assertOk()
            ->assertSee('一括引当が終わりました：')->assertSee($banner);
        $log = BatchExecutionLog::query()->latest('id')->firstOrFail();
        // 実行履歴の「詳細」から開き直したときは出さない（エラーの受注は結果の表で分かる。RQ-1）。
        $this->get(route('allocation-batches.show', $log))->assertOk()->assertDontSee($banner)->assertSee('エラー');

        $this->assertSame(BatchExecutionStatus::Succeeded, $log->status);
        $this->assertSame([1, 1], [$log->success_count, $log->error_count]);
        $this->assertSame('error', $log->result_summary['orders'][0]['result']);
        $this->assertSame('2.00', (string) $ok->details()->value('allocated_quantity'));
        $this->assertSame('0.00', (string) $brokenOrder->details()->where('line_no', 1)->value('allocated_quantity'), 'エラーの受注は1行目も巻き戻る');
    }

    // 処理そのものが止まる例外（DB の接続切れ）は異常終了にし、画面は赤で知らせる（レビュー R3）。権限が無ければ 403
    public function test_failed_batch_is_reported_in_red_and_requires_permission(): void
    {
        $this->receiveStock($this->warehouse, $this->paper, null, '10');
        $this->makeOrder([[$this->paper, $this->warehouse, '2']]);

        $this->app->instance(OrderAllocator::class, new class extends OrderAllocator
        {
            public function __construct() {}

            public function allocate(\App\Models\Order|int $order, ?int $expectedVersion, ?int $warehouseId = null): \App\Services\Fulfillment\AllocationResult
            {
                throw new \Illuminate\Database\QueryException('mysql', 'select 1', [], new \PDOException('SQLSTATE[HY000]: General error: 2006 MySQL server has gone away'));
            }
        });

        $this->post(route('allocation-batches.store'), [])->assertSessionHas('error', function (string $message) {
            return str_starts_with($message, '一括引当が途中で止まりました（') && str_contains($message, 'それまでに引き当てた受注はそのまま残っています。');
        });
        $this->assertSame(BatchExecutionStatus::Failed, BatchExecutionLog::query()->firstOrFail()->status);

        $viewer = \App\Models\User::withoutEvents(fn () => \App\Models\User::factory()->create(['company_id' => $this->companyId]));
        $this->grantPermissions($viewer, [PermissionCode::OrderView]);
        $this->actingAs($viewer)->get(route('allocation-batches.index'))->assertForbidden();
        $this->actingAs($viewer)->post(route('allocation-batches.store'), [])->assertForbidden();
    }

    // まとめて確定で想定外のエラーが1件出ても、理由（固定の文）を残して次の出荷へ進む（レビュー R4）
    public function test_bulk_confirmation_continues_after_unexpected_error(): void
    {
        $this->receiveStock($this->warehouse, $this->paper, null, '10');
        $first = $this->makeOrder([[$this->paper, $this->warehouse, '2']]);
        $second = $this->makeOrder([[$this->paper, $this->warehouse, '3']]);
        app(OrderAllocator::class)->allocate($first, 1);
        app(OrderAllocator::class)->allocate($second, 1);
        app(ShipmentInstructor::class)->bulkCreate([$first->id, $second->id], $this->warehouse->id, '2026-11-24', $this->user->id);
        [$broken, $ok] = Shipment::query()->orderBy('id')->get()->all();

        // 1件目だけ整合の崩れ（RuntimeException）で落ちる確定のサービスにする。
        $confirmer = new class(app(\App\Services\Inventory\StockMovementService::class), app(\App\Services\Fulfillment\OrderProgress::class), app(OrderAllocator::class), app(\App\Services\Fulfillment\ShipmentCancellationGuard::class), app(ShipmentInstructor::class), $broken->id) extends ShipmentConfirmer
        {
            public function __construct($stock, $progress, $allocator, $guard, $instructor, private readonly int $brokenId)
            {
                parent::__construct($stock, $progress, $allocator, $guard, $instructor);
            }

            public function confirm(Shipment|int $shipment, ?array $quantities, string $shipmentDate, ?int $expectedVersion, int $userId): bool
            {
                if ((is_int($shipment) ? $shipment : $shipment->id) === $this->brokenId) {
                    throw new \RuntimeException('内部の整合が崩れました');
                }

                return parent::confirm($shipment, $quantities, $shipmentDate, $expectedVersion, $userId);
            }
        };

        $result = $confirmer->bulkConfirm([$broken->id, $ok->id], '2026-11-24', $this->user->id);

        $this->assertSame([$ok->shipment_no], $result['confirmed']);
        $this->assertSame([['shipment_no' => $broken->shipment_no, 'message' => '想定外のエラーで処理できませんでした。']], $result['failed']);
    }

    // 実行中のまま60分を過ぎた記録は画面で「実行中」とせず、実行のボタンを出す（押すと異常終了にしてから始める。レビュー R2）
    public function test_stale_running_log_does_not_block_the_screen(): void
    {
        $this->receiveStock($this->warehouse, $this->paper, null, '10');
        $this->makeOrder([[$this->paper, $this->warehouse, '2']]);

        $running = new BatchExecutionLog;
        $running->company_id = $this->companyId;
        $running->batch_name = BatchName::Allocation;
        $running->executed_by = $this->user->id;
        $running->started_at = now()->subMinutes(10);
        $running->status = BatchExecutionStatus::Running;
        $running->save();

        $this->get(route('allocation-batches.index'))->assertOk()->assertSee('から実行中です。')->assertDontSee('一括引当を実行</button>', false);

        $running->started_at = now()->subMinutes(61);
        $running->save();

        $this->get(route('allocation-batches.index'))->assertOk()->assertDontSee('から実行中です。')->assertSee('一括引当を実行</button>', false);
        $this->post(route('allocation-batches.store'), [])->assertSessionHas('status');
        $this->assertSame(BatchExecutionStatus::Failed, $running->refresh()->status);
    }

    // 出荷指示の一括作成（受注×倉庫ごと。期限切れのロットの行は入れない）とまとめて確定（指示どおりの数）
    public function test_bulk_instruction_and_bulk_confirmation(): void
    {
        $water = $this->makeProduct('P0002', 'ミネラルウォーター', lotManaged: true);
        $expired = $this->makeLot($water, 'W-OLD', '2026-11-25');
        $this->receiveStock($this->warehouse, $this->paper, null, '10');
        $this->receiveStock($this->warehouse, $water, $expired, '3');
        $first = $this->makeOrder([[$this->paper, $this->warehouse, '2'], [$water, $this->warehouse, '1']]);
        $onlyExpired = $this->makeOrder([[$water, $this->warehouse, '1']]);
        app(OrderAllocator::class)->allocate($first, 1);
        app(OrderAllocator::class)->allocate($onlyExpired, 1);

        Carbon::setTestNow('2026-11-26 10:00:00');

        $result = app(ShipmentInstructor::class)->bulkCreate([$first->id, $onlyExpired->id], $this->warehouse->id, '2026-11-26', $this->user->id);

        $this->assertCount(1, $result['created']);
        $this->assertSame([$onlyExpired->order_no], array_column($result['failed'], 'order_no'));
        $this->assertStringContainsString('期限切れのロット', $result['failed'][0]['message']);
        $shipment = Shipment::query()->where('order_id', $first->id)->firstOrFail();
        $this->assertSame(1, $shipment->details()->count(), '期限切れのロットの行は入れない');

        // もう一度同じ受注で作ろうとしても、指示していない引当が無いので飛ばす。
        $again = app(ShipmentInstructor::class)->bulkCreate([$first->id], $this->warehouse->id, '2026-11-26', $this->user->id);
        $this->assertSame([], $again['created']);

        $this->makeStocktake($this->osaka, StocktakeStatus::InProgress);
        $confirmed = app(ShipmentConfirmer::class)->bulkConfirm([$shipment->id], '2026-11-26', $this->user->id);

        $this->assertSame([$shipment->shipment_no], $confirmed['confirmed']);
        $this->assertSame(ShipmentStatus::Shipped, $shipment->refresh()->status);
        $this->assertSame('2.00', (string) $shipment->details()->value('quantity'));
        $this->assertSame(OrderStatus::Confirmed, Order::find($first->id)->status, '期限切れのロットの行が残るので完了しない');

        // 2回目は出荷指示済でないため確定できなかったものとして残る。
        $twice = app(ShipmentConfirmer::class)->bulkConfirm([$shipment->id], '2026-11-26', $this->user->id);
        $this->assertSame([], $twice['confirmed']);
        $this->assertCount(1, $twice['failed']);
    }

    // 画面：一括引当の実行と実行結果、一括作成・まとめて確定の経路
    public function test_bulk_screens(): void
    {
        $this->receiveStock($this->warehouse, $this->paper, null, '10');
        $order = $this->makeOrder([[$this->paper, $this->warehouse, '2']]);

        $this->get(route('allocation-batches.index'))->assertOk()->assertSee('受注 <span class="font-semibold">1</span> 件', false);
        $this->post(route('allocation-batches.store'), [])->assertRedirect()->assertSessionHas('status');
        $log = BatchExecutionLog::query()->firstOrFail();
        $this->get(route('allocation-batches.show', $log))->assertOk()->assertSee($order->order_no)->assertSee('全部引当');

        $this->get(route('shipment-instructions.bulk.create'))->assertOk()->assertSee('倉庫を選んでください。');
        // 確認の文に、選んだ件数（送る直前に数えたチェックの数）と倉庫を入れる（004b design_shipment.html「出荷指示の一括作成」）。
        $this->get(route('shipment-instructions.bulk.create', ['warehouse_id' => $this->warehouse->id]))->assertOk()->assertSee($order->order_no)
            ->assertSee("const n = this.querySelectorAll('input[name=\\'order_ids[]\\']:checked').length; return confirm('選んだ ' + n + ' 件の受注について、' + ".\Illuminate\Support\Js::from($this->warehouse->name)." + ' の出荷指示を作ります。よろしいですか？');", false);
        $this->post(route('shipment-instructions.bulk.store'), [
            'warehouse_id' => $this->warehouse->id, 'planned_shipment_date' => '2026-11-24', 'order_ids' => [$order->id],
        ])->assertSessionHas('status');

        $shipment = Shipment::query()->firstOrFail();
        $this->get(route('shipments.index'))->assertOk()->assertSee('選んだ出荷を指示どおりに確定');
        $this->post(route('shipments.bulk-confirmation.store'), ['shipment_date' => '2026-11-24', 'shipment_ids' => [$shipment->id]])
            ->assertRedirect(route('shipments.index'))
            ->assertSessionHas('status', '1 件を確定しました。完了した受注：'.$order->order_no.'。');
    }
}
