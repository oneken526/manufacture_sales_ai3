<?php

namespace Tests\Feature\Inventory;

use App\Enums\InventoryReferenceType;
use App\Enums\InventoryTransactionType;
use App\Enums\PermissionCode;
use App\Enums\StocktakeStatus;
use App\Models\Inventory;
use App\Models\InventoryReceipt;
use App\Models\InventoryTransaction;
use App\Models\Lot;
use App\Models\Product;
use App\Models\Stocktake;
use App\Models\StocktakeDetail;
use App\Models\User;
use App\Models\Warehouse;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Feature\Inventory\Concerns\CreatesInventoryFixtures;
use Tests\TestCase;

/**
 * 実地棚卸（004a design_stocktake.html・design.html S7・S8、coding_plan フェーズ6）。
 */
class StocktakeTest extends TestCase
{
    use CreatesInventoryFixtures, RefreshDatabase;

    private Warehouse $head;

    private Warehouse $osaka;

    private Product $paper;

    private Product $pen;

    private Product $water;

    private Lot $lot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelToDay('2026-11-16 09:00:00');

        $this->setUpCompanyAndUser([PermissionCode::InventoryView, PermissionCode::InventoryUpdate, PermissionCode::WarehouseUpdate]);
        $this->head = $this->makeWarehouse('WH0001', '本社倉庫');
        $this->osaka = $this->makeWarehouse('WH0002', '大阪倉庫');
        $this->paper = $this->makeProduct('P0003', 'コピー用紙');
        $this->pen = $this->makeProduct('P0001', 'ボールペン');
        $this->water = $this->makeProduct('P0007', 'ミネラルウォーター', lotManaged: true, expiryRequired: true);
        $this->lot = $this->makeLot($this->water, 'MK-001', '2027-05-31');

        // 帳簿の数は画面に出ないことを確かめるため、ほかに現れない数（777・333）にする。
        $this->receive([
            ['product_id' => $this->paper->id, 'quantity' => '777'],
            ['product_id' => $this->pen->id, 'quantity' => '333'],
            ['product_id' => $this->water->id, 'lot_no' => 'MK-001', 'quantity' => '24'],
        ]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_start_copies_book_quantities_and_rejects_a_second_start(): void
    {
        $stocktake = $this->start();

        $this->assertSame('ST2026110001', $stocktake->stocktake_no);
        $this->assertSame('2026-11-16', $stocktake->stocktake_date->format('Y-m-d'));
        $this->assertSame(StocktakeStatus::InProgress, $stocktake->status);
        // 商品コードの順、帳簿の数＝その時点の実在庫、数えた数は空。
        $this->assertSame(
            [[1, $this->pen->id, '333.00'], [2, $this->paper->id, '777.00'], [3, $this->water->id, '24.00']],
            $stocktake->details->map(fn ($d) => [$d->line_no, $d->product_id, (string) $d->book_quantity])->all()
        );
        $this->assertSame(0, $stocktake->details->whereNotNull('counted_quantity')->count());

        $this->post(route('stocktakes.store'), ['warehouse_id' => $this->head->id])
            ->assertSessionHasErrors(['warehouse_id' => 'この倉庫は棚卸中です（ST2026110001）。']);
    }

    public function test_count_screens_do_not_show_book_quantities(): void
    {
        $stocktake = $this->start();

        $this->get(route('stocktakes.count', $stocktake))->assertOk()->assertDontSee('777')->assertDontSee('333');
        $this->get(route('stocktakes.show', $stocktake))->assertOk()->assertDontSee('777')->assertDontSee('333');
        // 差の確認で初めて出す。
        $this->get(route('stocktakes.review', $stocktake))->assertOk()->assertSee('777');
    }

    public function test_saving_counts_updates_only_changed_rows_without_bumping_the_version(): void
    {
        $stocktake = $this->start();
        [$pen, $paper, $water] = $stocktake->details->all();

        $this->put(route('stocktakes.count.update', $stocktake), ['rows' => [
            $pen->id => ['counted_quantity' => '333'],
            $paper->id => ['counted_quantity' => ''],
        ]])->assertRedirect(route('stocktakes.count', $stocktake))
            ->assertSessionHas('status', '保存しました（入力済 1 / 全 3 行）。');

        // 別の人が別の行を保存しても、version を上げないので競合にならない。前の人の行も書き換わらない。
        $other = User::withoutEvents(fn () => User::factory()->create(['company_id' => $this->companyId]));
        $this->grantPermissions($other, [PermissionCode::InventoryUpdate]);
        $this->actingAs($other)->put(route('stocktakes.count.update', $stocktake), ['rows' => [
            $pen->id => ['counted_quantity' => '333'],
            $water->id => ['counted_quantity' => '20'],
        ]])->assertSessionHas('status', '保存しました（入力済 2 / 全 3 行）。');

        $this->assertSame(1, $stocktake->refresh()->version);
        $this->assertSame($this->user->id, $pen->refresh()->counted_by);
        $this->assertSame($other->id, $water->refresh()->counted_by);
        $this->assertNull($paper->refresh()->counted_quantity);
    }

    public function test_adding_and_removing_rows(): void
    {
        $stocktake = $this->start();
        $newLotProduct = $this->makeProduct('P0008', 'コーヒー豆', lotManaged: true, expiryRequired: true);

        $this->put(route('stocktakes.count.update', $stocktake), ['added' => [
            ['product_id' => $this->water->id, 'lot_id' => $this->lot->id, 'counted_quantity' => '1'],          // 棚卸表にある
            ['product_id' => $newLotProduct->id, 'lot_no' => '', 'counted_quantity' => '2'],                    // 新しいロットで期限が空
            ['product_id' => $this->paper->id, 'counted_quantity' => '0'],                                      // 0
        ]])->assertSessionHasErrors([
            'added.0.product_id' => 'この商品・ロットは棚卸表の 3 行目にあります。',
            'added.1.expiry_date' => 'この商品は賞味期限の入力が必要です。',
            'added.2.counted_quantity' => '数えた数は0より大きい値を入力してください。',
        ]);

        $this->put(route('stocktakes.count.update', $stocktake), ['added' => [
            ['product_id' => $newLotProduct->id, 'lot_no' => '', 'expiry_date' => '2027-01-31', 'counted_quantity' => '2'],
            ['product_id' => $this->water->id, 'lot_no' => 'MK-002', 'expiry_date' => '2027-06-30', 'counted_quantity' => '5'],
        ]])->assertSessionHasNoErrors();

        $added = $stocktake->details()->where('is_added', true)->orderBy('line_no')->get();
        $this->assertSame([4, 5], $added->pluck('line_no')->all());
        $this->assertSame(['20261116-001', 'MK-002'], $added->map(fn ($d) => $d->lot->lot_no)->all());
        $this->assertSame(['0.00', '0.00'], $added->pluck('book_quantity')->all());

        // 足した行は消せる。もとからある行は消せない。
        $original = $stocktake->details()->where('is_added', false)->first();
        $this->put(route('stocktakes.count.update', $stocktake), ['removed' => [$original->id]])
            ->assertSessionHasErrors('removed.0');
        $this->put(route('stocktakes.count.update', $stocktake), ['removed' => [$added[1]->id]])->assertSessionHasNoErrors();
        $this->assertSame(4, $stocktake->details()->count());
        // 作ったロットは残る。
        $this->assertTrue(Lot::query()->where('lot_no', 'MK-002')->exists());

        // 未登録のロット番号どうしは、大文字・小文字だけの違いも重複として断る（DB の照合順序が区別しないため。2026-11-23）。
        $this->put(route('stocktakes.count.update', $stocktake), ['added' => [
            ['product_id' => $newLotProduct->id, 'lot_no' => 'cb-1', 'expiry_date' => '2027-01-31', 'counted_quantity' => '1'],
            ['product_id' => $newLotProduct->id, 'lot_no' => 'CB-1', 'expiry_date' => '2027-01-31', 'counted_quantity' => '1'],
        ]])->assertSessionHasErrors('added.1.product_id');
    }

    public function test_count_screen_tells_saved_rows_for_the_uncounted_filter(): void
    {
        $stocktake = $this->start();
        [$pen] = $stocktake->details->all();
        $this->put(route('stocktakes.count.update', $stocktake), ['rows' => [$pen->id => ['counted_quantity' => '333']]]);

        // 「未入力の行だけ」は開いた時点の保存済みの値で絞る（入力中の値で絞ると、打った行が隠れて送られないため。2026-11-23）。
        $rows = $this->get(route('stocktakes.count', $stocktake))->assertOk()->viewData('rows');
        $this->assertSame([true, false, false], array_column($rows, 'isCounted'));
    }

    public function test_confirm_applies_differences(): void
    {
        $stocktake = $this->start();
        [$pen, $paper, $water] = $stocktake->details->all();

        // 未入力の行があると確定できない。
        $this->patch(route('stocktakes.confirm', $stocktake), ['version' => 1])
            ->assertRedirect(route('stocktakes.review', $stocktake))
            ->assertSessionHas('error', '未入力の行が 3 行あります。すべての行に数えた数を入れてから確定してください。');

        $this->put(route('stocktakes.count.update', $stocktake), [
            'rows' => [
                $pen->id => ['counted_quantity' => '333'],
                $paper->id => ['counted_quantity' => '770'],
                $water->id => ['counted_quantity' => '25'],
            ],
            'added' => [['product_id' => $this->water->id, 'lot_no' => 'MK-009', 'expiry_date' => '2027-08-31', 'counted_quantity' => '3']],
        ])->assertSessionHasNoErrors();

        $this->travelToDay('2026-11-17 18:00:00');
        $this->patch(route('stocktakes.confirm', $stocktake), ['version' => 1])
            ->assertRedirect(route('stocktakes.show', $stocktake))
            ->assertSessionHas('status', '棚卸を確定しました。差のあった 3 行を在庫に反映しました。');

        $stocktake->refresh();
        $this->assertSame(StocktakeStatus::Confirmed, $stocktake->status);
        $this->assertSame(2, $stocktake->version);
        $this->assertSame($this->user->id, $stocktake->confirmed_by);

        $this->assertSame('770.00', $this->stockOf($this->paper));
        $this->assertSame('25.00', $this->stockOf($this->water, $this->lot));
        $newLot = Lot::query()->where('lot_no', 'MK-009')->firstOrFail();
        $this->assertSame('3.00', $this->stockOf($this->water, $newLot));

        $rows = InventoryTransaction::query()->where('reference_type', InventoryReferenceType::Stocktake->value)->orderBy('id')->get();
        $this->assertSame(['-7.00', '1.00', '3.00'], $rows->pluck('quantity')->all());
        $this->assertTrue($rows->every(fn ($row) => $row->transaction_type === InventoryTransactionType::Stocktake && $row->reference_id === $stocktake->id));

        // 足した行には確定のときに用意した在庫の行が入る。
        $this->assertNotNull(StocktakeDetail::query()->where('lot_id', $newLot->id)->value('inventory_id'));

        // 確定した棚卸は2回は確定できない。
        $this->patch(route('stocktakes.confirm', $stocktake), ['version' => 2])
            ->assertSessionHas('error', '他のユーザーがこの伝票を更新しました。最新の内容を確認してから操作し直してください。');
    }

    public function test_movements_stop_while_the_stocktake_is_in_progress(): void
    {
        $receipt = InventoryReceipt::query()->firstOrFail();
        $this->start();
        $message = 'この倉庫は棚卸中のため、在庫を動かせません。（棚卸番号 ST2026110001）';

        $this->post(route('inventory-receipts.store'), $this->receiptPayload([['product_id' => $this->paper->id, 'quantity' => '1']]))
            ->assertSessionHas('error', $message.' 何も登録していません。');
        $this->patch(route('inventory-receipts.cancel', $receipt), ['version' => 1])->assertSessionHas('error', $message);
        $this->post(route('inventory-adjustments.store'), [
            'adjustment_date' => '2026-11-16', 'warehouse_id' => $this->head->id, 'reason' => 1,
            'details' => [['product_id' => $this->paper->id, 'direction' => 'decrease', 'quantity' => '1']],
        ])->assertSessionHas('error', $message.' 何も登録していません。');
        $this->post(route('inventory-transfers.store'), [
            'transfer_date' => '2026-11-16', 'from_warehouse_id' => $this->head->id, 'to_warehouse_id' => $this->osaka->id,
            'details' => [['product_id' => $this->paper->id, 'quantity' => '1']],
        ])->assertSessionHas('error', $message.' 何も登録していません。');

        // 棚卸中の倉庫は無効にできない。
        $this->put(route('warehouses.update', $this->osaka), [
            'code' => 'WH0002', 'name' => '大阪倉庫', 'warehouse_type' => 1, 'is_inactive' => '1',
        ])->assertSessionHasNoErrors();
        $this->put(route('warehouses.update', $this->head), [
            'code' => 'WH0001', 'name' => '本社倉庫', 'warehouse_type' => 1, 'is_inactive' => '1',
        ])->assertSessionHas('error');
        $this->assertTrue($this->head->refresh()->is_active);

        $this->assertSame('777.00', $this->stockOf($this->paper));
        $this->get(route('inventories.show', Inventory::query()->where('product_id', $this->paper->id)->firstOrFail()))
            ->assertSee('この倉庫は棚卸中です（');
    }

    public function test_cancel_releases_the_warehouse_and_confirmed_stocktake_sets_the_cutoff(): void
    {
        $receipt = InventoryReceipt::query()->firstOrFail();
        $first = $this->start();

        $this->patch(route('stocktakes.cancel', $first), ['version' => 1])->assertSessionHas('status', '棚卸を取りやめました。');
        $this->assertSame(StocktakeStatus::Cancelled, $first->refresh()->status);
        $this->assertSame('777.00', $this->stockOf($this->paper));

        // 取りやめたあとは在庫を動かせる。
        $this->post(route('inventory-receipts.store'), $this->receiptPayload([['product_id' => $this->paper->id, 'quantity' => '1']]))
            ->assertSessionHas('status', '入庫を登録しました。');

        // 確定した棚卸：棚卸日より前の日付は登録できず、棚卸を開始する前に登録した伝票は取り消せない。
        $this->travelToDay('2026-11-18 09:00:00');
        $second = $this->start();
        $this->put(route('stocktakes.count.update', $second), ['rows' => $second->details->mapWithKeys(fn ($d) => [$d->id => ['counted_quantity' => (string) $d->book_quantity]])->all()]);
        $this->patch(route('stocktakes.confirm', $second), ['version' => 1])->assertSessionHas('status');

        $this->post(route('inventory-receipts.store'), $this->receiptPayload([['product_id' => $this->paper->id, 'quantity' => '1']], '2026-11-17'))
            ->assertSessionHasErrors(['receipt_date' => '本社倉庫は 2026-11-18 の棚卸を確定しているため、それより前の日付では登録できません。']);
        $this->post(route('inventory-receipts.store'), $this->receiptPayload([['product_id' => $this->paper->id, 'quantity' => '1']], '2026-11-18'))
            ->assertSessionHas('status', '入庫を登録しました。');
        $this->patch(route('inventory-receipts.cancel', $receipt), ['version' => 1])
            ->assertSessionHas('error', 'この伝票は 本社倉庫 の棚卸（ST2026110002）より前に登録したため取り消せません。数が違う場合は在庫調整で直してください。');
    }

    private function start(): Stocktake
    {
        $this->post(route('stocktakes.store'), ['warehouse_id' => $this->head->id, 'note' => ''])
            ->assertSessionHas('status', '棚卸を開始しました。');

        return Stocktake::query()->latest('id')->firstOrFail()->load('details');
    }

    /**
     * @param  array<int, array<string, string|int>>  $details
     */
    private function receive(array $details): void
    {
        $this->post(route('inventory-receipts.store'), $this->receiptPayload($details))->assertSessionHasNoErrors();
    }

    /**
     * @param  array<int, array<string, string|int>>  $details
     * @return array<string, mixed>
     */
    private function receiptPayload(array $details, string $date = ''): array
    {
        return [
            'receipt_date' => $date !== '' ? $date : now()->format('Y-m-d'),
            'warehouse_id' => $this->head->id,
            'receipt_type' => 1,
            'details' => $details,
        ];
    }

    private function travelToDay(string $at): void
    {
        CarbonImmutable::setTestNow($at);
        Carbon::setTestNow($at);
    }

    private function stockOf(Product $product, ?Lot $lot = null): string
    {
        return (string) Inventory::query()
            ->where('warehouse_id', $this->head->id)
            ->where('product_id', $product->id)
            ->where('lot_key', $lot?->id ?? 0)
            ->value('actual_quantity');
    }
}
