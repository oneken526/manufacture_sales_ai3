<?php

namespace Tests\Feature\Inventory;

use App\Enums\InventoryDocumentStatus;
use App\Enums\InventoryReferenceType;
use App\Enums\PermissionCode;
use App\Enums\StocktakeStatus;
use App\Enums\WarehouseType;
use App\Models\Inventory;
use App\Models\InventoryReceipt;
use App\Models\InventoryTransaction;
use App\Models\Lot;
use App\Models\Product;
use App\Models\Warehouse;
use App\Services\Inventory\StockLine;
use App\Services\Inventory\StockMovementService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Inventory\Concerns\CreatesInventoryFixtures;
use Tests\TestCase;

/**
 * 入庫の登録・取り消し（004a design_receipt.html、coding_plan フェーズ3）。
 */
class InventoryReceiptTest extends TestCase
{
    use CreatesInventoryFixtures, RefreshDatabase;

    private Warehouse $warehouse;

    private Product $paper;

    private Product $water;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-11-16 10:00:00');
        \Illuminate\Support\Carbon::setTestNow('2026-11-16 10:00:00');

        $this->setUpCompanyAndUser([PermissionCode::InventoryView, PermissionCode::InventoryUpdate]);
        $this->warehouse = $this->makeWarehouse('WH0001', '本社倉庫');
        $this->paper = $this->makeProduct('P0001', 'コピー用紙');
        $this->water = $this->makeProduct('P0002', 'ミネラルウォーター', lotManaged: true, expiryRequired: true);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        \Illuminate\Support\Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_register_creates_lots_details_and_stock(): void
    {
        $response = $this->post(route('inventory-receipts.store'), $this->payload([
            ['product_id' => $this->paper->id, 'quantity' => '10'],
            ['product_id' => $this->water->id, 'lot_no' => ' MK-001 ', 'expiry_date' => '2027-05-31', 'manufactured_date' => '2026-11-01', 'quantity' => '24'],
            // ロット番号が空の行は自動で振る（同じ商品の空の行どうしは別のロットになり、重複にしない）。
            ['product_id' => $this->water->id, 'expiry_date' => '2027-06-30', 'quantity' => '12'],
            ['product_id' => $this->water->id, 'expiry_date' => '2027-07-31', 'quantity' => '6'],
        ]));

        $receipt = InventoryReceipt::query()->firstOrFail();
        $response->assertRedirect(route('inventory-receipts.show', $receipt))->assertSessionHas('status', '入庫を登録しました。');

        $this->assertSame('RC2026110001', $receipt->receipt_no);
        $this->assertSame(InventoryDocumentStatus::Registered, $receipt->status);
        $this->assertSame($this->user->id, $receipt->created_by);
        // 明細は画面の順（送った順）で1から。ロット番号を持つ行が先に並び替わらないこと。
        $this->assertSame(
            [[1, $this->paper->id], [2, $this->water->id], [3, $this->water->id], [4, $this->water->id]],
            $receipt->details->map(fn ($detail) => [$detail->line_no, $detail->product_id])->all()
        );
        $this->assertSame(['10.00', '24.00', '12.00', '6.00'], $receipt->details->pluck('quantity')->all());

        $lots = Lot::query()->where('product_id', $this->water->id)->orderBy('id')->get();
        $this->assertSame(['MK-001', '20261116-001', '20261116-002'], $lots->pluck('lot_no')->all());
        $this->assertSame('2026-11-16', $lots[0]->first_received_date->format('Y-m-d'));
        $this->assertSame(3, DB::table('h_lots')->where('action', 1)->count());

        $this->assertSame('10.00', $this->stockOf($this->paper));
        $this->assertSame('24.00', $this->stockOf($this->water, $lots[0]));
        $this->assertSame('12.00', $this->stockOf($this->water, $lots[1]));

        $transaction = InventoryTransaction::query()->orderBy('id')->firstOrFail();
        $this->assertSame(InventoryReferenceType::Receipt, $transaction->reference_type);
        $this->assertSame($receipt->id, $transaction->reference_id);
        $this->assertSame('2026-11-16 10:00:00', $transaction->occurred_at->format('Y-m-d H:i:s'));
    }

    public function test_same_lot_number_adds_to_the_registered_lot_and_mismatch_is_rejected(): void
    {
        $lot = $this->makeLot($this->water, 'MK-001', '2027-05-31', '2026-11-01');

        // 期限・製造日が空なら登録済みの値を使い、同じロットに足す。
        $this->post(route('inventory-receipts.store'), $this->payload([
            ['product_id' => $this->water->id, 'lot_no' => 'MK-001', 'quantity' => '5'],
        ]))->assertSessionHasNoErrors();
        $this->assertSame('5.00', $this->stockOf($this->water, $lot));
        $this->assertSame(1, Lot::query()->count());

        $this->post(route('inventory-receipts.store'), $this->payload([
            ['product_id' => $this->water->id, 'lot_no' => 'MK-001', 'expiry_date' => '2027-06-01', 'manufactured_date' => '2026-10-01', 'quantity' => '5'],
        ]))->assertSessionHasErrors([
            'details.0.expiry_date' => 'ロット MK-001 は賞味期限 2027-05-31 で登録済みです。',
            'details.0.manufactured_date' => 'ロット MK-001 は製造日 2026-11-01 で登録済みです。',
        ]);
    }

    public function test_input_rules_are_reported_per_row(): void
    {
        $this->makeLot($this->water, 'MK-001');
        $defective = $this->makeWarehouse('WH0004', '本社不良品倉庫', WarehouseType::Defective);

        $this->post(route('inventory-receipts.store'), $this->payload([
            ['product_id' => $this->water->id, 'quantity' => '1'],                                  // 0: 新しいロットで期限が空
            ['product_id' => $this->paper->id, 'quantity' => '1.5'],                                // 1: 量り売りでない商品の小数
            ['product_id' => $this->paper->id, 'quantity' => '2'],                                  // 2: 同じ商品の2行目
            ['product_id' => $this->water->id, 'lot_no' => 'ロット', 'quantity' => '1'],            // 3: 使えない文字
            ['product_id' => $this->water->id, 'expiry_date' => '2027-01-01', 'manufactured_date' => '2027-02-01', 'quantity' => '0'], // 4
        ], ['warehouse_id' => $defective->id, 'receipt_date' => '2026-11-17']))->assertSessionHasErrors([
            'warehouse_id',
            'receipt_date' => '入庫日は今日以前の日付にしてください。',
            'details.0.expiry_date' => 'この商品は賞味期限の入力が必要です。',
            'details.1.quantity' => '量り売りでない商品の数は整数で入力してください。',
            'details.2.product_id' => '同じ商品・ロットが複数の行にあります。',
            'details.3.lot_no' => 'ロット番号は半角の英数字と - _ / . で入力してください。',
            'details.4.quantity' => '数は0より大きい値を入力してください。',
        ]);

        $this->assertSame(0, InventoryReceipt::query()->count());
    }

    public function test_lot_numbers_differing_only_in_case_are_duplicates(): void
    {
        // DB（MariaDB の utf8mb4_unicode_ci）はロット番号の大文字・小文字を区別しないため、同じロットの2行として断る（2026-11-23）。
        $this->post(route('inventory-receipts.store'), $this->payload([
            ['product_id' => $this->water->id, 'lot_no' => 'mk-001', 'expiry_date' => '2027-05-31', 'quantity' => '1'],
            ['product_id' => $this->water->id, 'lot_no' => 'MK-001', 'expiry_date' => '2027-05-31', 'quantity' => '2'],
        ]))->assertSessionHasErrors(['details.1.product_id' => '同じ商品・ロットが複数の行にあります。']);

        $this->assertSame(0, InventoryReceipt::query()->count());
    }

    public function test_receipt_date_must_not_be_before_the_last_confirmed_stocktake(): void
    {
        $this->makeStocktake($this->warehouse, StocktakeStatus::Confirmed, '2026-11-10', '2026-11-10 18:00:00');

        $this->post(route('inventory-receipts.store'), $this->payload([['product_id' => $this->paper->id, 'quantity' => '1']], ['receipt_date' => '2026-11-09']))
            ->assertSessionHasErrors(['receipt_date' => '本社倉庫は 2026-11-10 の棚卸を確定しているため、それより前の日付では登録できません。']);

        // 棚卸日と同じ日付は登録できる。
        $this->post(route('inventory-receipts.store'), $this->payload([['product_id' => $this->paper->id, 'quantity' => '1']], ['receipt_date' => '2026-11-10']))
            ->assertSessionHasNoErrors();
    }

    public function test_stocktake_in_progress_rejects_the_whole_registration(): void
    {
        $this->makeStocktake($this->warehouse, StocktakeStatus::InProgress);

        $this->post(route('inventory-receipts.store'), $this->payload([
            ['product_id' => $this->water->id, 'expiry_date' => '2027-06-30', 'quantity' => '12'],
        ]))->assertRedirect(route('inventory-receipts.create'))
            ->assertSessionHas('error', 'この倉庫は棚卸中のため、在庫を動かせません。（棚卸番号 ST2026110001） 何も登録していません。');

        $this->assertSame(0, InventoryReceipt::query()->count());
        $this->assertSame(0, Lot::query()->count());
        $this->assertSame(0, Inventory::query()->count());
    }

    public function test_cancel_reverses_stock_and_rejects_conflicts(): void
    {
        $this->post(route('inventory-receipts.store'), $this->payload([['product_id' => $this->paper->id, 'quantity' => '10']]));
        $receipt = InventoryReceipt::query()->firstOrFail();

        // 画面を開いたあとに他の人が更新していた（version が違う）。何も更新しない。
        $this->patch(route('inventory-receipts.cancel', $receipt), ['version' => 99])
            ->assertSessionHas('error', '他のユーザーがこの伝票を更新しました。最新の内容を確認してから操作し直してください。');
        $this->assertSame('10.00', $this->stockOf($this->paper));

        $this->patch(route('inventory-receipts.cancel', $receipt), ['version' => 1])
            ->assertRedirect(route('inventory-receipts.show', $receipt))
            ->assertSessionHas('status', '入庫を取り消しました。');

        $receipt->refresh();
        $this->assertSame(InventoryDocumentStatus::Cancelled, $receipt->status);
        $this->assertSame(2, $receipt->version);
        $this->assertSame($this->user->id, $receipt->cancelled_by);
        $this->assertSame('0.00', $this->stockOf($this->paper));

        $reversal = InventoryTransaction::query()->whereNotNull('reversal_of_id')->firstOrFail();
        $this->assertSame('-10.00', $reversal->quantity);

        // 古い version で送っても、もう一度は取り消せない。
        $this->patch(route('inventory-receipts.cancel', $receipt), ['version' => 1])
            ->assertSessionHas('error', 'この入庫はすでに取り消されています。');
        $this->assertSame(1, InventoryTransaction::query()->whereNotNull('reversal_of_id')->count());
    }

    public function test_cancel_is_rejected_when_stock_would_go_negative_or_before_a_confirmed_stocktake(): void
    {
        $this->post(route('inventory-receipts.store'), $this->payload([['product_id' => $this->paper->id, 'quantity' => '10']]));
        $receipt = InventoryReceipt::query()->firstOrFail();

        // 入庫した物をもう減らした（在庫調整に見立てる）。
        DB::transaction(fn () => app(StockMovementService::class)->adjust(
            [StockLine::decrease($this->warehouse->id, $this->paper->id, null, '8')], 1, now()
        ));

        $this->patch(route('inventory-receipts.cancel', $receipt), ['version' => 1])
            ->assertSessionHas('error', 'この入庫を取り消すと、コピー用紙 の有効在庫がマイナスになるため取り消せません。');
        $this->assertSame(InventoryDocumentStatus::Registered, $receipt->refresh()->status);
        $this->assertSame(1, $receipt->version);

        // 棚卸を開始する前に登録した伝票は取り消せない。
        CarbonImmutable::setTestNow('2026-11-17 09:00:00');
        \Illuminate\Support\Carbon::setTestNow('2026-11-17 09:00:00');
        $this->makeStocktake($this->warehouse, StocktakeStatus::Confirmed, '2026-11-17', '2026-11-17 18:00:00');

        $this->patch(route('inventory-receipts.cancel', $receipt), ['version' => 1])
            ->assertSessionHas('error', 'この伝票は 本社倉庫 の棚卸（ST2026110001）より前に登録したため取り消せません。数が違う場合は在庫調整で直してください。');
    }

    public function test_lot_lookup_and_permissions(): void
    {
        $this->makeLot($this->water, 'MK-001', '2027-05-31');

        $this->getJson(route('lots.lookup', ['product_id' => $this->water->id, 'lot_no' => 'MK-001']))
            ->assertOk()->assertJson(['found' => true, 'expiry_date' => '2027-05-31']);
        $this->getJson(route('lots.lookup', ['product_id' => $this->water->id, 'lot_no' => 'NONE']))
            ->assertOk()->assertJson(['found' => false]);

        $this->get(route('inventory-receipts.create'))->assertOk()->assertSee('入庫の登録');

        // 参照の権限だけのユーザーは、一覧・詳細は見られるが登録はできない。
        $viewer = \App\Models\User::withoutEvents(fn () => \App\Models\User::factory()->create(['company_id' => $this->companyId]));
        $this->grantPermissions($viewer, [PermissionCode::InventoryView]);
        $this->actingAs($viewer);

        $this->get(route('inventory-receipts.index'))->assertOk()->assertDontSee('＋ 入庫を登録');
        $this->get(route('inventory-receipts.create'))->assertForbidden();
        $this->post(route('inventory-receipts.store'), $this->payload([['product_id' => $this->paper->id, 'quantity' => '1']]))->assertForbidden();
    }

    /**
     * @param  array<int, array<string, string|int>>  $details
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $details, array $overrides = []): array
    {
        return array_merge([
            'receipt_date' => '2026-11-16',
            'warehouse_id' => $this->warehouse->id,
            'receipt_type' => 1,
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
