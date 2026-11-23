<?php

namespace Tests\Feature\Inventory;

use App\Enums\AdjustmentReason;
use App\Enums\InventoryReferenceType;
use App\Enums\InventoryTransactionType;
use App\Enums\InventoryTransferStatus;
use App\Enums\PermissionCode;
use App\Enums\StocktakeStatus;
use App\Models\Inventory;
use App\Models\InventoryAdjustment;
use App\Models\InventoryTransaction;
use App\Models\InventoryTransfer;
use App\Models\Lot;
use App\Models\Product;
use App\Models\Warehouse;
use App\Services\Inventory\InTransitStock;
use App\Services\Inventory\StockLine;
use App\Services\Inventory\StockMovementService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Inventory\Concerns\CreatesInventoryFixtures;
use Tests\TestCase;

/**
 * 倉庫間移動の出庫・着荷確定・取り消し（004a design_transfer.html、coding_plan フェーズ5）。
 */
class InventoryTransferTest extends TestCase
{
    use CreatesInventoryFixtures, RefreshDatabase;

    private Warehouse $head;

    private Warehouse $osaka;

    private Product $paper;

    private Product $water;

    private Lot $lot;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-11-16 10:00:00');
        Carbon::setTestNow('2026-11-16 10:00:00');

        $this->setUpCompanyAndUser([PermissionCode::InventoryView, PermissionCode::InventoryUpdate]);
        $this->head = $this->makeWarehouse('WH0001', '本社倉庫');
        $this->osaka = $this->makeWarehouse('WH0002', '大阪倉庫');
        $this->paper = $this->makeProduct('P0001', 'コピー用紙');
        $this->water = $this->makeProduct('P0002', 'ミネラルウォーター', lotManaged: true);
        $this->lot = $this->makeLot($this->water, 'MK-001');

        DB::transaction(fn () => app(StockMovementService::class)->receive([
            StockLine::increase($this->head->id, $this->paper->id, null, '50'),
            StockLine::increase($this->head->id, $this->water->id, $this->lot->id, '24'),
            StockLine::increase($this->osaka->id, $this->paper->id, null, '5'),
        ], 1, now()));
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_out_then_arrival_with_shortages_follows_the_flow_in_the_design(): void
    {
        // 本社のコピー用紙10箱・水6箱を大阪へ。
        $this->post(route('inventory-transfers.store'), $this->payload([
            ['product_id' => $this->paper->id, 'quantity' => '10'],
            ['product_id' => $this->water->id, 'lot_id' => $this->lot->id, 'quantity' => '6'],
        ]))->assertSessionHas('status', '移動を登録しました。着いたら着荷確定をしてください。');

        $transfer = InventoryTransfer::query()->firstOrFail();
        $this->assertSame('TR2026110001', $transfer->transfer_no);
        $this->assertSame(InventoryTransferStatus::InTransit, $transfer->status);
        $this->assertSame('40.00', $this->stockOf($this->head, $this->paper));
        $this->assertSame('5.00', $this->stockOf($this->osaka, $this->paper));

        // 移動先の在庫の行は数0で用意され、移動中の数が出る。
        $osakaWater = $this->inventoryOf($this->osaka, $this->water, $this->lot);
        $this->assertSame('0.00', $osakaWater->actual_quantity);
        $osakaPaper = $this->inventoryOf($this->osaka, $this->paper);
        $this->assertSame(
            [$osakaPaper->id => '10.00', $osakaWater->id => '6.00'],
            InTransitStock::quantitiesFor([$osakaPaper, $osakaWater])
        );

        // 着いたのはコピー用紙9箱（1箱破損）、水4箱（1箱破損・1箱は…紛失として別の行には出せないため、破損と紛失は商品ごと）。
        $details = $transfer->details;
        $this->patch(route('inventory-transfers.arrival.update', $transfer), [
            'version' => 1,
            'arrival_date' => '2026-11-16',
            'details' => [
                $details[0]->id => ['arrived_quantity' => '9', 'shortage_reason' => AdjustmentReason::Damage->value],
                $details[1]->id => ['arrived_quantity' => '4', 'shortage_reason' => AdjustmentReason::Loss->value],
            ],
        ])->assertRedirect(route('inventory-transfers.show', $transfer))
            ->assertSessionHas('status', '着荷を確定しました。差は在庫調整 AD2026110001、AD2026110002 に記録しました。');

        $transfer->refresh();
        $this->assertSame(InventoryTransferStatus::Arrived, $transfer->status);
        $this->assertSame('2026-11-16', $transfer->arrival_date->format('Y-m-d'));
        $this->assertSame(2, $transfer->version);
        $this->assertSame('14.00', $this->stockOf($this->osaka, $this->paper));
        $this->assertSame('4.00', $this->stockOf($this->osaka, $this->water, $this->lot));
        $this->assertSame([], array_filter(InTransitStock::quantitiesFor([$osakaPaper, $osakaWater]), fn ($q) => $q !== '0.00'));

        // 移動先の履歴：移動入庫 ＋出した数、在庫調整 −差（design_transfer.html「移動の流れ」）。
        $rows = InventoryTransaction::query()->where('inventory_id', $osakaPaper->id)->orderBy('id')->get()
            ->map(fn ($row) => [$row->transaction_type, $row->quantity, $row->reference_type])->all();
        $this->assertSame([
            [InventoryTransactionType::Receipt, '5.00', InventoryReferenceType::Receipt],
            [InventoryTransactionType::TransferIn, '10.00', InventoryReferenceType::Transfer],
            [InventoryTransactionType::Adjustment, '-1.00', InventoryReferenceType::Adjustment],
        ], $rows);

        $adjustments = InventoryAdjustment::query()->orderBy('id')->get();
        $this->assertSame([AdjustmentReason::Damage, AdjustmentReason::Loss], $adjustments->pluck('reason')->all());
        $this->assertSame([$transfer->id, $transfer->id], $adjustments->pluck('inventory_transfer_id')->all());
        $this->assertSame($this->osaka->id, $adjustments[0]->warehouse_id);

        // 着荷済の移動は取り消せず、着荷確定の画面も開けない。
        $this->get(route('inventory-transfers.arrival', $transfer))
            ->assertSessionHas('error', 'この移動は着荷確定できる状態ではありません。');
    }

    public function test_arrival_without_shortage_creates_no_adjustment(): void
    {
        $transfer = $this->registerTransfer();
        $detail = $transfer->details->first();

        $this->patch(route('inventory-transfers.arrival.update', $transfer), [
            'version' => 1, 'arrival_date' => '2026-11-16',
            'details' => [$detail->id => ['arrived_quantity' => '10', 'shortage_reason' => '']],
        ])->assertSessionHas('status', '着荷を確定しました。');

        $this->assertSame(0, InventoryAdjustment::query()->count());
        $this->assertSame('15.00', $this->stockOf($this->osaka, $this->paper));
    }

    public function test_input_rules(): void
    {
        $this->post(route('inventory-transfers.store'), $this->payload([
            ['product_id' => $this->water->id, 'quantity' => '1'],
        ], ['to_warehouse_id' => $this->head->id]))->assertSessionHasErrors([
            'to_warehouse_id' => '移動元と移動先に同じ倉庫は選べません。',
            'details.0.lot_id' => 'ロットを選んでください。',
        ]);

        $transfer = $this->registerTransfer();
        $detail = $transfer->details->first();
        $other = $this->registerTransfer()->details->first();

        $this->patch(route('inventory-transfers.arrival.update', $transfer), [
            'version' => 1, 'arrival_date' => '2026-11-15',
            'details' => [$detail->id => ['arrived_quantity' => '11']],
        ])->assertSessionHasErrors([
            'arrival_date' => '着荷日は出庫日以降の日付にしてください。',
            "details.{$detail->id}.arrived_quantity" => '出した数より多くは入力できません。',
        ]);

        $this->patch(route('inventory-transfers.arrival.update', $transfer), [
            'version' => 1, 'arrival_date' => '2026-11-16',
            'details' => [
                $detail->id => ['arrived_quantity' => '8'],
                $other->id => ['arrived_quantity' => '1'],
            ],
        ])->assertSessionHasErrors([
            'details' => 'この移動の明細ではない行が送られました。',
            "details.{$detail->id}.shortage_reason" => '着いた数が少ない行は、差の理由を選んでください。',
        ]);
    }

    public function test_insufficient_stock_and_stocktake_roll_back(): void
    {
        $this->post(route('inventory-transfers.store'), $this->payload([
            ['product_id' => $this->paper->id, 'quantity' => '51'],
        ]))->assertSessionHas('error', 'コピー用紙の在庫が足りません。有効在庫 50、必要 51 何も登録していません。');
        $this->assertSame(0, InventoryTransfer::query()->count());

        // 移動先が棚卸中でも出庫はできるが、着荷確定は止まる（全体を巻き戻す）。
        $this->makeStocktake($this->osaka, StocktakeStatus::InProgress);
        $transfer = $this->registerTransfer();
        $detail = $transfer->details->first();

        $this->patch(route('inventory-transfers.arrival.update', $transfer), [
            'version' => 1, 'arrival_date' => '2026-11-16',
            'details' => [$detail->id => ['arrived_quantity' => '9', 'shortage_reason' => AdjustmentReason::Damage->value]],
        ])->assertRedirect(route('inventory-transfers.arrival', $transfer))
            ->assertSessionHas('error', 'この倉庫は棚卸中のため、在庫を動かせません。（棚卸番号 ST2026110001） 何も更新していません。');

        $this->assertSame(InventoryTransferStatus::InTransit, $transfer->refresh()->status);
        $this->assertNull($detail->refresh()->arrived_quantity);
        $this->assertSame(0, InventoryAdjustment::query()->count());
    }

    public function test_adjustment_number_conflict_during_arrival_rolls_back_everything(): void
    {
        $transfer = $this->registerTransfer();
        $detail = $transfer->details->first();

        // 着荷確定の中で在庫調整の番号を求めたあと、保存するまでに他の登録が同じ番号を使った。
        InventoryAdjustment::creating(function (InventoryAdjustment $model) {
            DB::table('inventory_adjustments')->insert([
                'company_id' => $model->company_id, 'adjustment_no' => $model->adjustment_no, 'adjustment_date' => '2026-11-16',
                'warehouse_id' => $model->warehouse_id, 'reason' => 3, 'status' => 1, 'created_by' => $this->user->id,
                'version' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        $this->patch(route('inventory-transfers.arrival.update', $transfer), [
            'version' => 1, 'arrival_date' => '2026-11-16',
            'details' => [$detail->id => ['arrived_quantity' => '9', 'shortage_reason' => AdjustmentReason::Damage->value]],
        ])->assertSessionHas('error', '在庫調整の番号の採番が他の登録と重複しました。もう一度着荷確定してください。 何も更新していません。');

        $this->assertSame(InventoryTransferStatus::InTransit, $transfer->refresh()->status);
        $this->assertSame('5.00', $this->stockOf($this->osaka, $this->paper));
    }

    public function test_cancel_returns_stock_and_conflicts_are_rejected(): void
    {
        $transfer = $this->registerTransfer();

        $this->patch(route('inventory-transfers.cancel', $transfer), ['version' => 1])
            ->assertSessionHas('status', '移動を取り消しました。');

        $this->assertSame(InventoryTransferStatus::Cancelled, $transfer->refresh()->status);
        $this->assertSame('50.00', $this->stockOf($this->head, $this->paper));
        // 移動先に作った在庫の行は残る（数は変わらない）。
        $this->assertSame('5.00', $this->stockOf($this->osaka, $this->paper));

        $this->patch(route('inventory-transfers.cancel', $transfer), ['version' => 1])
            ->assertSessionHas('error', 'この移動は移動中ではないため取り消せません。');

        // 着荷確定の画面を開いたあとに他の人が取り消した（version が古い）。
        $second = $this->registerTransfer();
        $this->patch(route('inventory-transfers.cancel', $second), ['version' => 1]);
        $this->patch(route('inventory-transfers.arrival.update', $second), [
            'version' => 1, 'arrival_date' => '2026-11-16',
            'details' => [$second->details->first()->id => ['arrived_quantity' => '10']],
        ])->assertRedirect(route('inventory-transfers.show', $second))
            ->assertSessionHas('error', '他のユーザーがこの伝票を更新しました。最新の内容を確認してから操作し直してください。');
    }

    public function test_warehouse_with_transfer_in_transit_cannot_be_inactivated(): void
    {
        $this->grantPermissions($this->user, [PermissionCode::WarehouseUpdate]);
        $this->registerTransfer();
        // 移動元の残存在庫をなくしても、移動中の移動があると無効にできない。
        $empty = $this->makeWarehouse('WH0003', '外部委託倉庫');
        $this->post(route('inventory-transfers.store'), $this->payload([['product_id' => $this->paper->id, 'quantity' => '1']], ['to_warehouse_id' => $empty->id]));

        $this->put(route('warehouses.update', $empty), [
            'code' => 'WH0003', 'name' => '外部委託倉庫', 'warehouse_type' => 1, 'is_inactive' => '1',
        ])->assertSessionHas('error', 'この倉庫には移動中の在庫（または実施中の棚卸）があるため無効にできません。');

        $this->assertTrue($empty->refresh()->is_active);
    }

    private function registerTransfer(): InventoryTransfer
    {
        $this->post(route('inventory-transfers.store'), $this->payload([['product_id' => $this->paper->id, 'quantity' => '10']]))
            ->assertSessionHasNoErrors();

        return InventoryTransfer::query()->latest('id')->firstOrFail();
    }

    /**
     * @param  array<int, array<string, string|int>>  $details
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $details, array $overrides = []): array
    {
        return array_merge([
            'transfer_date' => '2026-11-16',
            'from_warehouse_id' => $this->head->id,
            'to_warehouse_id' => $this->osaka->id,
            'note' => '',
            'details' => $details,
        ], $overrides);
    }

    private function inventoryOf(Warehouse $warehouse, Product $product, ?Lot $lot = null): Inventory
    {
        return Inventory::query()->where('warehouse_id', $warehouse->id)->where('product_id', $product->id)->where('lot_key', $lot?->id ?? 0)->firstOrFail();
    }

    private function stockOf(Warehouse $warehouse, Product $product, ?Lot $lot = null): string
    {
        return (string) $this->inventoryOf($warehouse, $product, $lot)->actual_quantity;
    }
}
