<?php

namespace Tests\Feature\Inventory;

use App\Enums\AdjustmentReason;
use App\Enums\InventoryDocumentStatus;
use App\Enums\InventoryReferenceType;
use App\Enums\InventoryTransactionType;
use App\Enums\PermissionCode;
use App\Enums\StocktakeStatus;
use App\Exceptions\StockOperationException;
use App\Models\Inventory;
use App\Models\InventoryAdjustment;
use App\Models\InventoryTransaction;
use App\Models\Lot;
use App\Models\Product;
use App\Models\Warehouse;
use App\Services\Inventory\AdjustmentRecorder;
use App\Services\Inventory\StockLine;
use App\Services\Inventory\StockMovementService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Inventory\Concerns\CreatesInventoryFixtures;
use Tests\TestCase;

/**
 * 在庫調整の登録・取り消し（004a design_adjustment.html、coding_plan フェーズ4）。
 */
class InventoryAdjustmentTest extends TestCase
{
    use CreatesInventoryFixtures, RefreshDatabase;

    private Warehouse $warehouse;

    private Product $paper;

    private Product $water;

    private Lot $lot;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-11-16 10:00:00');
        Carbon::setTestNow('2026-11-16 10:00:00');

        $this->setUpCompanyAndUser([PermissionCode::InventoryView, PermissionCode::InventoryUpdate]);
        $this->warehouse = $this->makeWarehouse('WH0001', '本社倉庫');
        $this->paper = $this->makeProduct('P0001', 'コピー用紙');
        $this->water = $this->makeProduct('P0002', 'ミネラルウォーター', lotManaged: true);
        $this->lot = $this->makeLot($this->water, 'MK-001');

        DB::transaction(fn () => app(StockMovementService::class)->receive([
            StockLine::increase($this->warehouse->id, $this->paper->id, null, '10'),
            StockLine::increase($this->warehouse->id, $this->water->id, $this->lot->id, '24'),
        ], 1, now()));
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_register_moves_stock_with_signed_quantities(): void
    {
        $response = $this->post(route('inventory-adjustments.store'), $this->payload(AdjustmentReason::Recount, [
            ['product_id' => $this->paper->id, 'direction' => 'decrease', 'quantity' => '3'],
            ['product_id' => $this->water->id, 'lot_id' => $this->lot->id, 'direction' => 'increase', 'quantity' => '2'],
        ]));

        $adjustment = InventoryAdjustment::query()->firstOrFail();
        $response->assertRedirect(route('inventory-adjustments.show', $adjustment))->assertSessionHas('status', '在庫調整を登録しました。');

        $this->assertSame('AD2026110001', $adjustment->adjustment_no);
        $this->assertSame(['-3.00', '2.00'], $adjustment->details->pluck('quantity')->all());
        $this->assertSame('7.00', $this->stockOf($this->paper));
        $this->assertSame('26.00', $this->stockOf($this->water, $this->lot));

        $rows = InventoryTransaction::query()->where('reference_type', InventoryReferenceType::Adjustment->value)->orderBy('id')->get();
        $this->assertSame([[5, '-3.00'], [5, '2.00']], $rows->map(fn ($row) => [$row->transaction_type->value, $row->quantity])->all());
    }

    public function test_reason_and_lot_rules_are_reported(): void
    {
        $otherLot = $this->makeLot($this->makeProduct('P0003', 'コーヒー豆', lotManaged: true), 'CB-001');
        $inactive = $this->makeProduct('P0009', '蛍光ペン');
        $inactive->is_active = false;
        $inactive->save();

        // 減だけの理由で増・ロットの未選択・他の商品のロット・同じ行の重複・無効な商品の増。
        $this->post(route('inventory-adjustments.store'), $this->payload(AdjustmentReason::Disposal, [
            ['product_id' => $this->paper->id, 'direction' => 'increase', 'quantity' => '1'],
            ['product_id' => $this->water->id, 'direction' => 'decrease', 'quantity' => '1'],
            ['product_id' => $this->water->id, 'lot_id' => $otherLot->id, 'direction' => 'decrease', 'quantity' => '1'],
            ['product_id' => $this->paper->id, 'direction' => 'decrease', 'quantity' => '1'],
        ]))->assertSessionHasErrors([
            'details.0.direction' => '理由「廃棄」では増やせません（減だけ）。',
            'details.1.lot_id' => 'ロットを選んでください。',
            'details.2.lot_id' => '選んだ商品のロットを選んでください。',
            'details.3.product_id' => '同じ商品・ロットが複数の行にあります。',
        ]);

        // 「その他」は備考が必須。無効な商品は増やせない。
        $this->post(route('inventory-adjustments.store'), $this->payload(AdjustmentReason::Other, [
            ['product_id' => $inactive->id, 'direction' => 'increase', 'quantity' => '1'],
        ]))->assertSessionHasErrors([
            'note' => '理由が「その他」のときは、備考を入力してください。',
            'details.0.direction' => '無効な商品は増やせません（減らすことだけできます）。',
        ]);

        $this->assertSame(0, InventoryAdjustment::query()->count());
    }

    public function test_insufficient_stock_rejects_the_whole_registration(): void
    {
        $this->post(route('inventory-adjustments.store'), $this->payload(AdjustmentReason::Damage, [
            ['product_id' => $this->paper->id, 'direction' => 'decrease', 'quantity' => '2'],
            ['product_id' => $this->water->id, 'lot_id' => $this->lot->id, 'direction' => 'decrease', 'quantity' => '25'],
        ]))->assertRedirect(route('inventory-adjustments.create'))
            ->assertSessionHas('error', 'ミネラルウォーター（MK-001）の在庫が足りません。有効在庫 24、必要 25 何も登録していません。');

        $this->assertSame(0, InventoryAdjustment::query()->count());
        $this->assertSame('10.00', $this->stockOf($this->paper));
    }

    public function test_date_rules(): void
    {
        $this->makeStocktake($this->warehouse, StocktakeStatus::Confirmed, '2026-11-10', '2026-11-10 18:00:00');

        $this->post(route('inventory-adjustments.store'), $this->payload(AdjustmentReason::Damage, [
            ['product_id' => $this->paper->id, 'direction' => 'decrease', 'quantity' => '1'],
        ], ['adjustment_date' => '2026-11-09']))->assertSessionHasErrors([
            'adjustment_date' => '本社倉庫は 2026-11-10 の棚卸を確定しているため、それより前の日付では登録できません。',
        ]);

        $this->post(route('inventory-adjustments.store'), $this->payload(AdjustmentReason::Damage, [
            ['product_id' => $this->paper->id, 'direction' => 'decrease', 'quantity' => '1'],
        ], ['adjustment_date' => '2026-11-17']))->assertSessionHasErrors(['adjustment_date' => '調整日は今日以前の日付にしてください。']);
    }

    public function test_cancel_reverses_and_increase_cancel_can_be_rejected(): void
    {
        $this->post(route('inventory-adjustments.store'), $this->payload(AdjustmentReason::Recount, [
            ['product_id' => $this->paper->id, 'direction' => 'increase', 'quantity' => '5'],
        ]));
        $increase = InventoryAdjustment::query()->firstOrFail();

        // 増やした分をもう減らしてしまった（別の調整）ので、増の取り消しは有効在庫がマイナスになる。
        $this->post(route('inventory-adjustments.store'), $this->payload(AdjustmentReason::Disposal, [
            ['product_id' => $this->paper->id, 'direction' => 'decrease', 'quantity' => '14'],
        ]));
        $decrease = InventoryAdjustment::query()->where('id', '!=', $increase->id)->firstOrFail();
        $this->assertSame('1.00', $this->stockOf($this->paper));

        $this->patch(route('inventory-adjustments.cancel', $increase), ['version' => 1])
            ->assertSessionHas('error', 'この在庫調整を取り消すと、コピー用紙 の有効在庫がマイナスになるため取り消せません。');

        // version が違えば競合で止める。
        $this->patch(route('inventory-adjustments.cancel', $decrease), ['version' => 99])
            ->assertSessionHas('error', '他のユーザーがこの伝票を更新しました。最新の内容を確認してから操作し直してください。');

        // 減らした調整は取り消せる（数が戻る）。
        $this->patch(route('inventory-adjustments.cancel', $decrease), ['version' => 1])
            ->assertSessionHas('status', '在庫調整を取り消しました。');
        $this->assertSame(InventoryDocumentStatus::Cancelled, $decrease->refresh()->status);
        $this->assertSame('15.00', $this->stockOf($this->paper));
    }

    public function test_registration_within_a_transaction_for_transfer_shortage(): void
    {
        $transferId = DB::table('inventory_transfers')->insertGetId([
            'company_id' => $this->companyId, 'transfer_no' => 'TR2026110001', 'from_warehouse_id' => $this->warehouse->id,
            'to_warehouse_id' => $this->warehouse->id, 'transfer_date' => '2026-11-16', 'status' => 1,
            'created_by' => $this->user->id, 'version' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $adjustment = DB::transaction(fn () => app(AdjustmentRecorder::class)->registerWithinTransaction(
            $this->companyId, CarbonImmutable::parse('2026-11-16'), $this->warehouse->id, AdjustmentReason::Damage, null,
            $transferId, $this->user->id, [['product_id' => $this->paper->id, 'lot_id' => null, 'quantity' => '-1.00']],
            'もう一度着荷確定してください。'
        ));

        $this->assertSame('AD2026110001', $adjustment->adjustment_no);
        $this->assertTrue($adjustment->isTransferShortage());
        $this->assertSame('9.00', $this->stockOf($this->paper));

        // 移動差異は単独で取り消せない。
        $this->patch(route('inventory-adjustments.cancel', $adjustment), ['version' => 1])
            ->assertSessionHas('error', '移動差異の在庫調整は単独で取り消せません。差の数が誤っていたら、別の在庫調整（理由「数え直し」）で直してください。');

        // 番号を求めたあと保存するまでに、他の登録が同じ番号を使った（保存の直前に同じ番号の行を入れて再現する）。
        // 外側のトランザクションの内側ではやり直さず、全体を巻き戻すための業務エラーになる。
        InventoryAdjustment::creating(function (InventoryAdjustment $model) {
            DB::table('inventory_adjustments')->insert([
                'company_id' => $model->company_id, 'adjustment_no' => $model->adjustment_no, 'adjustment_date' => '2026-11-16',
                'warehouse_id' => $model->warehouse_id, 'reason' => 3, 'status' => 1, 'created_by' => $this->user->id,
                'version' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        try {
            DB::transaction(fn () => app(AdjustmentRecorder::class)->registerWithinTransaction(
                $this->companyId, CarbonImmutable::parse('2026-11-16'), $this->warehouse->id, AdjustmentReason::Damage, null,
                $transferId, $this->user->id, [['product_id' => $this->paper->id, 'lot_id' => null, 'quantity' => '-1.00']],
                'もう一度着荷確定してください。'
            ));
            $this->fail('採番の重複の業務エラーが投げられませんでした。');
        } catch (StockOperationException $exception) {
            $this->assertSame(StockOperationException::REGISTRATION_CONFLICT, $exception->reason);
            $this->assertSame('もう一度着荷確定してください。', $exception->getMessage());
        }

        $this->assertSame('9.00', $this->stockOf($this->paper));
    }

    public function test_create_screen_prefills_from_inventory(): void
    {
        $inventory = Inventory::query()->where('lot_id', $this->lot->id)->firstOrFail();

        $this->get(route('inventory-adjustments.create', ['inventory_id' => $inventory->id]))
            ->assertOk()
            ->assertViewHas('initialWarehouseId', $this->warehouse->id)
            ->assertViewHas('initialRows', [[
                'product_id' => $this->water->id,
                'lot_id' => $this->lot->id,
                'direction' => 'decrease',
            ]]);
    }

    /**
     * @param  array<int, array<string, string|int>>  $details
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(AdjustmentReason $reason, array $details, array $overrides = []): array
    {
        return array_merge([
            'adjustment_date' => '2026-11-16',
            'warehouse_id' => $this->warehouse->id,
            'reason' => $reason->value,
            'note' => '',
            'details' => $details,
        ], $overrides);
    }

    private function stockOf(Product $product, ?Lot $lot = null): string
    {
        return (string) Inventory::query()
            ->where('warehouse_id', $this->warehouse->id)
            ->where('product_id', $product->id)
            ->where('lot_key', $lot?->id ?? 0)
            ->value('actual_quantity');
    }
}
