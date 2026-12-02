<?php

namespace Tests\Browser;

use App\Enums\AdjustmentReason;
use App\Enums\InventoryDocumentStatus;
use App\Enums\InventoryTransferStatus;
use App\Enums\StocktakeStatus;
use App\Models\InventoryAdjustment;
use App\Models\InventoryReceipt;
use App\Models\InventoryTransfer;
use App\Models\Stocktake;
use App\Services\Inventory\StocktakeRecorder;
use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use Tests\Browser\Concerns\InventoryVerificationData;
use Tests\Browser\Concerns\LogsInAsAdmin;
use Tests\DuskTestCase;

/**
 * 004a 在庫管理の Dusk 検証（A群：今回の修正で動作が変わる部分）。
 *
 * テストケース: docs/spec/004a_inventory_management/changes/001_20261116/001_7_dusk_testcase_004a_inventory_management.md
 * 各メソッドは A-1〜A-23 と1対1で対応する。検証用データ（ZZ の接頭辞）はテストの前後で物理削除する（InventoryVerificationData）。
 * 開発データの倉庫（WH0001〜WH0004）では棚卸を開始しない（棚卸は ZZW404 だけ）。
 */
class InventoryManagementTest extends DuskTestCase
{
    use InventoryVerificationData, LogsInAsAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpInventoryVerificationData();
    }

    protected function tearDown(): void
    {
        $this->purgeInventoryVerificationData();
        parent::tearDown();
    }

    // ───────────── 第1章 在庫の動き ─────────────

    /** A-1: 入庫を登録すると在庫一覧・在庫詳細・ロットに反映される */
    public function test_a1_receipt_is_reflected_in_inventory_and_lots(): void
    {
        $this->browse(function (Browser $browser) {
            $this->login($browser);

            $browser->visit('/inventory-receipts?reset=1')->clickLink('＋ 入庫を登録')->waitForText('入庫の登録')
                ->select('warehouse_id', (string) $this->warehouses['ZZW401']->id)
                ->type('note', 'ZZ検証入庫');
            $this->chooseInCombobox($browser, 'details[0][product_id]', 'ZZP401');
            $browser->type('details[0][lot_no]', 'ZZL-A1');
            $this->setDate($browser, '[name="details[0][expiry_date]"]', now()->addDays(90)->format('Y-m-d'));
            $browser->type('details[0][quantity]', '10')->press('行を追加')->pause(200);
            $this->chooseInCombobox($browser, 'details[1][product_id]', 'ZZP402');
            $browser->assertDisabled('details[1][lot_no]')->type('details[1][quantity]', '5')->press('行を追加')->pause(200);
            $this->chooseInCombobox($browser, 'details[2][product_id]', 'ZZP403');
            $browser->type('details[2][quantity]', '1.25')
                ->press('登録する')
                ->waitForText('入庫を登録しました。')
                ->assertSee('RC'.now()->format('Ym'))
                ->assertSee('登録済')
                ->assertSee('システム管理者')
                ->assertSee(now()->format('Ymd').'-001');

            $this->assertSame('10.00', $this->stockOf('ZZW401', 'ZZP401', 'ZZL-A1'));
            $this->assertSame('5.00', $this->stockOf('ZZW401', 'ZZP402'));
            $this->assertSame('1.25', $this->stockOf('ZZW401', 'ZZP403', now()->format('Ymd').'-001'));

            $receiptNo = InventoryReceipt::query()->where('note', 'ZZ検証入庫')->value('receipt_no');
            $browser->visit('/inventories/'.$this->inventoryId('ZZW401', 'ZZP402'))
                ->assertSee('入庫')
                ->assertSee('+5.00')
                ->assertSeeLink($receiptNo);

            $browser->visit('/lots/'.$this->lotId('ZZL-A1'))
                ->assertSee('ZZL-A1')
                ->assertSee(now()->addDays(90)->format('Y-m-d'))
                ->assertSee(now()->format('Y-m-d'))
                ->assertSee('ZZ検証倉庫A')
                ->assertSee('10.00')
                ->assertSee('作成');
        });
    }

    /** A-2: 同じロット番号の再入荷は足され、期限・製造日が食い違うと入力エラーになる */
    public function test_a2_same_lot_number_adds_and_mismatch_is_rejected(): void
    {
        $this->prepareReceipt('ZZW401', [['ZZP401', '10', 'ZZL-A1', 90]]);
        $registered = now()->addDays(90)->format('Y-m-d');

        $this->browse(function (Browser $browser) use ($registered) {
            $this->login($browser);

            $browser->visit('/inventory-receipts/create')->select('warehouse_id', (string) $this->warehouses['ZZW401']->id);
            $this->chooseInCombobox($browser, 'details[0][product_id]', 'ZZP401');
            $browser->type('details[0][lot_no]', 'ZZL-A1')
                ->waitForText('登録済みのロットに足します（期限 '.$registered.'）')
                ->assertSee('登録済み：'.$registered);
            $this->setDate($browser, '[name="details[0][expiry_date]"]', now()->addDays(91)->format('Y-m-d'));
            $browser->type('details[0][quantity]', '3')
                ->press('登録する')
                ->waitForText('入力内容を確認してください。')
                ->assertSee('ロット ZZL-A1 は賞味期限 '.$registered.' で登録済みです。')
                ->assertInputValue('details[0][lot_no]', 'ZZL-A1')
                ->assertInputValue('details[0][quantity]', '3')
                // 入力エラーで戻った画面はロットの照会を送り直す。照会が終わる前に送ると、同じセッションを2つの
                // リクエストが書き合い、完了の文（フラッシュ）が消えることがあるため、照会の表示を待つ。
                ->waitForText('登録済みのロットに足します');

            $this->setDate($browser, '[name="details[0][expiry_date]"]', '');
            $browser->press('登録する')->waitForText('入庫を登録しました。');

            $this->assertSame('13.00', $this->stockOf('ZZW401', 'ZZP401', 'ZZL-A1'));
            $this->assertSame(1, DB::table('lots')->where('product_id', $this->products['ZZP401']->id)->count());

            // 手順5（2026-11-23 追加）：大文字・小文字だけが違うロット番号の2行は、同じ番号として入力エラーになる（エラー画面にならない）。
            $receipts = DB::table('inventory_receipts')->count();
            $browser->visit('/inventory-receipts/create')->select('warehouse_id', (string) $this->warehouses['ZZW401']->id);
            $this->chooseInCombobox($browser, 'details[0][product_id]', 'ZZP401');
            $browser->type('details[0][lot_no]', 'zzl-c1')->type('details[0][quantity]', '1');
            $this->setDate($browser, '[name="details[0][expiry_date]"]', now()->addDays(60)->format('Y-m-d'));
            $browser->press('行を追加')->pause(200);
            $this->chooseInCombobox($browser, 'details[1][product_id]', 'ZZP401');
            $browser->type('details[1][lot_no]', 'ZZL-C1')->type('details[1][quantity]', '1');
            $this->setDate($browser, '[name="details[1][expiry_date]"]', now()->addDays(60)->format('Y-m-d'));
            $browser->press('登録する')
                ->waitForText('入力内容を確認してください。')
                ->assertSee('同じ商品・ロットが複数の行にあります。');
            $this->assertSame($receipts, DB::table('inventory_receipts')->count());
            $this->assertSame(0, DB::table('lots')->where('product_id', $this->products['ZZP401']->id)->where('lot_no', 'like', 'zzl-c1')->count());
        });
    }

    /** A-3: 入庫を取り消すと在庫が戻り、履歴に取消の印が出る */
    public function test_a3_receipt_cancel_reverses_with_marks(): void
    {
        $receipt = $this->prepareReceipt('ZZW401', [['ZZP402', '5']]);

        $this->browse(function (Browser $browser) use ($receipt) {
            $this->login($browser);

            $browser->visit('/inventory-receipts/'.$receipt->id)
                ->press('取り消す')->acceptDialog()
                ->waitForText('入庫を取り消しました。')
                ->assertSee('取消済')
                ->assertSee('取り消し')
                ->assertDontSee('取り消す');

            $browser->visit('/inventories/'.$this->inventoryId('ZZW401', 'ZZP402'))
                ->assertSee('+5.00')->assertSee('-5.00')->assertSee('取消済')->assertSee('取消');

            $this->submitDirectly($browser, route('inventory-receipts.cancel', $receipt), 'PATCH', ['version' => '1']);
            $browser->waitForText('この入庫はすでに取り消されています。');

            // 在庫の行は消えず、「在庫0を表示しない」を外すと出る。
            $browser->visit('/inventories?hide_zero=&warehouse_id='.$this->warehouses['ZZW401']->id)->assertSee('ZZ検証商品');
        });

        $this->assertSame('0.00', $this->stockOf('ZZW401', 'ZZP402'));
        $this->assertSame(2, $receipt->refresh()->version);
    }

    /** A-4: 在庫調整を登録できる（理由ごとの増減・「その他」の備考・在庫詳細からの初期値） */
    public function test_a4_adjustment_registration(): void
    {
        $this->prepareReceipt('ZZW401', [['ZZP401', '10', 'ZZL-A1', 90]]);

        $this->browse(function (Browser $browser) {
            $this->login($browser);

            $browser->visit('/inventories/'.$this->inventoryId('ZZW401', 'ZZP401', 'ZZL-A1'))
                ->clickLink('＋ 在庫調整を登録')->waitForText('在庫調整の登録')
                ->assertSelected('warehouse_id', (string) $this->warehouses['ZZW401']->id)
                ->assertSelected('details[0][lot_id]', (string) $this->lotId('ZZL-A1'))
                ->assertSee('実在庫 10 ／ 有効在庫 10')
                ->select('reason', (string) AdjustmentReason::Disposal->value)
                ->assertDisabled('input[name="details[0][direction]"][value="increase"]')
                ->select('reason', (string) AdjustmentReason::Other->value)
                ->radio('details[0][direction]', 'increase')
                ->type('details[0][quantity]', '1')
                ->press('登録する')
                ->waitForText('理由が「その他」のときは、備考を入力してください。');
            $this->assertSame(0, InventoryAdjustment::query()->where('warehouse_id', $this->warehouses['ZZW401']->id)->count());

            $browser->select('reason', (string) AdjustmentReason::Disposal->value)
                ->assertRadioSelected('details[0][direction]', 'decrease')
                ->type('details[0][quantity]', '2')
                ->press('登録する')
                ->waitForText('在庫調整を登録しました。')
                ->assertSee('AD'.now()->format('Ym'))
                ->assertSee('廃棄')
                ->assertSee('-2');

            $adjustmentNo = InventoryAdjustment::query()->where('warehouse_id', $this->warehouses['ZZW401']->id)->value('adjustment_no');
            $browser->visit('/inventories/'.$this->inventoryId('ZZW401', 'ZZP401', 'ZZL-A1'))
                ->assertSee('在庫調整')->assertSee('-2.00')->assertSeeLink($adjustmentNo);
        });

        $this->assertSame('8.00', $this->stockOf('ZZW401', 'ZZP401', 'ZZL-A1'));
    }

    /** A-5: 在庫調整の取り消し */
    public function test_a5_adjustment_cancel(): void
    {
        $plus = $this->prepareAdjustment('ZZW402', AdjustmentReason::Recount, [['ZZP402', 'increase', '5']]);
        $minus = $this->prepareAdjustment('ZZW402', AdjustmentReason::Disposal, [['ZZP402', 'decrease', '4']]);

        $this->browse(function (Browser $browser) use ($plus, $minus) {
            $this->login($browser);

            $browser->visit('/inventory-adjustments/'.$plus->id)->press('取り消す')->acceptDialog()
                ->waitForText('この在庫調整を取り消すと、ZZ検証商品 の有効在庫がマイナスになるため取り消せません。')
                ->assertSee('登録済');
            $this->assertSame('1.00', $this->stockOf('ZZW402', 'ZZP402'));

            $browser->visit('/inventory-adjustments/'.$minus->id)->press('取り消す')->acceptDialog()
                ->waitForText('在庫調整を取り消しました。');
            $this->assertSame('5.00', $this->stockOf('ZZW402', 'ZZP402'));

            $browser->visit('/inventory-adjustments/'.$plus->id)->press('取り消す')->acceptDialog()
                ->waitForText('在庫調整を取り消しました。');
        });

        $this->assertSame('0.00', $this->stockOf('ZZW402', 'ZZP402'));
    }

    /** A-6: 移動の出庫で移動元が減り「移動中」が出て、差の無い着荷確定で移動先が増える */
    public function test_a6_transfer_out_and_arrival_without_shortage(): void
    {
        $this->prepareReceipt('ZZW401', [['ZZP401', '10', 'ZZL-A1', 90]]);
        $expiry = now()->addDays(90)->format('Y-m-d');

        $this->browse(function (Browser $browser) use ($expiry) {
            $this->login($browser);

            $browser->visit('/inventory-transfers?reset=1')->clickLink('＋ 移動を登録')->waitForText('移動の出庫')
                ->select('from_warehouse_id', (string) $this->warehouses['ZZW401']->id)
                ->select('to_warehouse_id', (string) $this->warehouses['ZZW402']->id);
            $this->chooseInCombobox($browser, 'details[0][product_id]', 'ZZP401');
            $browser->assertSeeIn('select[name="details[0][lot_id]"]', 'ZZL-A1（期限 '.$expiry.'・有効在庫 10）')
                ->select('details[0][lot_id]', (string) $this->lotId('ZZL-A1'))
                ->type('details[0][quantity]', '4')
                ->press('出庫する')
                ->waitForText('移動を登録しました。着いたら着荷確定をしてください。')
                ->assertSee('移動中')
                ->assertSee('TR'.now()->format('Ym'));

            $this->assertSame('6.00', $this->stockOf('ZZW401', 'ZZP401', 'ZZL-A1'));
            $this->assertSame('0.00', $this->stockOf('ZZW402', 'ZZP401', 'ZZL-A1'));

            // 在庫一覧：移動先の行は実在庫 0.00・移動中 4.00 で出る（在庫0を表示しないでも、移動中があれば出る）。
            $browser->visit('/inventories?warehouse_id='.$this->warehouses['ZZW402']->id)
                ->assertSee('ZZL-A1')->assertSee('0.00')->assertSee('4.00');

            $transfer = InventoryTransfer::query()->where('from_warehouse_id', $this->warehouses['ZZW401']->id)->firstOrFail();
            $browser->visit('/inventory-transfers/'.$transfer->id)->clickLink('着荷確定')->waitForText('移動の着荷確定')
                ->assertInputValue('details['.$transfer->details->first()->id.'][arrived_quantity]', '4')
                ->press('着荷確定')
                ->waitForText('着荷を確定しました。')
                ->assertSee('着荷済')
                ->assertDontSee('差異あり');

            $browser->visit('/inventories?warehouse_id='.$this->warehouses['ZZW402']->id)->assertSee('4.00');
            $browser->visit('/inventories/'.$this->inventoryId('ZZW402', 'ZZP401', 'ZZL-A1'))->assertSee('移動入庫')->assertSee('+4.00');
            $browser->visit('/inventories/'.$this->inventoryId('ZZW401', 'ZZP401', 'ZZL-A1'))->assertSee('移動出庫')->assertSee('-4.00');
        });

        $this->assertSame('4.00', $this->stockOf('ZZW402', 'ZZP401', 'ZZL-A1'));
    }

    /** A-7: 差のある着荷確定で移動差異の在庫調整が作られる */
    public function test_a7_arrival_with_shortage_creates_adjustments(): void
    {
        $this->prepareReceipt('ZZW401', [['ZZP402', '10'], ['ZZP401', '10', 'ZZL-A1', 90]]);
        $transfer = $this->prepareTransfer('ZZW401', 'ZZW402', [['ZZP402', '10'], ['ZZP401', '5', 'ZZL-A1']]);
        [$first, $second] = $transfer->details->all();

        $this->browse(function (Browser $browser) use ($transfer, $first, $second) {
            $this->login($browser);

            $browser->visit('/inventory-transfers/'.$transfer->id.'/arrival')
                ->type("details[{$first->id}][arrived_quantity]", '8')
                ->type("details[{$second->id}][arrived_quantity]", '4')
                ->waitForText('差 −2')
                ->assertSee('差 −1')
                ->assertEnabled("details[{$first->id}][shortage_reason]")
                ->press('着荷確定')->acceptDialog()
                ->waitForText('着いた数が少ない行は、差の理由を選んでください。')
                ->assertInputValue("details[{$first->id}][arrived_quantity]", '8');
            $this->assertSame(InventoryTransferStatus::InTransit, $transfer->refresh()->status);

            $browser->select("details[{$first->id}][shortage_reason]", (string) AdjustmentReason::Damage->value)
                ->select("details[{$second->id}][shortage_reason]", (string) AdjustmentReason::Loss->value)
                ->press('着荷確定')->acceptDialog()
                ->waitForText('着荷を確定しました。差は在庫調整 AD');

            $browser->visit('/inventory-transfers?reset=1')->assertSee('差異あり');
            $browser->visit('/inventories/'.$this->inventoryId('ZZW402', 'ZZP402'))
                ->assertSee('移動入庫')->assertSee('+10.00')->assertSee('在庫調整')->assertSee('-2.00');

            $adjustment = InventoryAdjustment::query()->where('inventory_transfer_id', $transfer->id)->orderBy('id')->firstOrFail();
            $browser->visit('/inventory-adjustments/'.$adjustment->id)
                ->assertSeeLink($transfer->transfer_no)
                ->assertDontSee('取り消す');
            $this->submitDirectly($browser, route('inventory-adjustments.cancel', $adjustment), 'PATCH', ['version' => '1']);
            $browser->waitForText('移動差異の在庫調整は単独で取り消せません。');
        });

        $this->assertSame(
            [AdjustmentReason::Damage, AdjustmentReason::Loss],
            InventoryAdjustment::query()->where('inventory_transfer_id', $transfer->id)->orderBy('id')->get()->pluck('reason')->all()
        );
        $this->assertSame('8.00', $this->stockOf('ZZW402', 'ZZP402'));
    }

    /** A-8: 移動を取り消すと移動元へ戻り、取り消したあとは着荷確定できない */
    public function test_a8_transfer_cancel_and_late_arrival_conflict(): void
    {
        $this->prepareReceipt('ZZW401', [['ZZP402', '10']]);
        $transfer = $this->prepareTransfer('ZZW401', 'ZZW402', [['ZZP402', '3']]);

        $this->browse(function (Browser $first, Browser $second) use ($transfer) {
            $this->login($first);
            $this->login($second);

            $second->visit('/inventory-transfers/'.$transfer->id.'/arrival')->waitForText('移動の着荷確定');

            $first->visit('/inventory-transfers/'.$transfer->id)->press('取り消す')->acceptDialog()
                ->waitForText('移動を取り消しました。')->assertSee('取消済');

            $second->press('着荷確定')
                ->waitForText('他のユーザーがこの伝票を更新しました。最新の内容を確認してから操作し直してください。');
        });

        $this->assertSame('10.00', $this->stockOf('ZZW401', 'ZZP402'));
        $this->assertSame('0.00', $this->stockOf('ZZW402', 'ZZP402'));
        $this->assertSame(InventoryTransferStatus::Cancelled, $transfer->refresh()->status);
    }

    /** A-9: 棚卸の開始 → 実数の入力 → 差の確認 → 確定で、差が在庫と履歴に反映される */
    public function test_a9_stocktake_full_flow(): void
    {
        $this->prepareReceipt('ZZW404', [['ZZP402', '777'], ['ZZP401', '333', 'ZZL-ST1', 90]]);

        $this->browse(function (Browser $browser) {
            $this->login($browser);

            $browser->visit('/stocktakes?reset=1')->clickLink('＋ 棚卸を開始')->waitForText('棚卸の開始')
                ->assertSee('開始すると、確定または取りやめまで、この倉庫の入庫・出荷・在庫調整・移動・返品の入庫ができなくなります。')
                ->select('warehouse_id', (string) $this->warehouses['ZZW404']->id)
                ->press('開始する')->acceptDialog()
                ->waitForText('棚卸を開始しました。')
                ->assertSee('ST'.now()->format('Ym'))
                ->assertSee('実施中');

            $stocktake = Stocktake::query()->where('warehouse_id', $this->warehouses['ZZW404']->id)->firstOrFail()->load('details');
            $this->assertCount(2, $stocktake->details);
            $paperRow = $stocktake->details->firstWhere('product_id', $this->products['ZZP402']->id);
            $lotRow = $stocktake->details->firstWhere('product_id', $this->products['ZZP401']->id);

            foreach (['/stocktakes/'.$stocktake->id, '/stocktakes/'.$stocktake->id.'/count'] as $url) {
                $browser->visit($url);
                $source = $browser->driver->getPageSource();
                $this->assertStringNotContainsString('777', $source, $url.' に帳簿の数が含まれている。');
                $this->assertStringNotContainsString('333', $source, $url.' に帳簿の数が含まれている。');
            }

            // 手順4：「未入力の行だけ」をオンにしたまま入力しても、行が隠れずに保存できる（2026-11-23 追加）。
            $uncountedOnly = 'input[x-model="onlyUncounted"]';
            $browser->check($uncountedOnly)->pause(200)
                ->type("rows[{$paperRow->id}][counted_quantity]", '770')->pause(200)
                ->assertVisible("input[name='rows[{$paperRow->id}][counted_quantity]']")
                ->assertEnabled("rows[{$paperRow->id}][counted_quantity]")
                ->press('保存する')
                ->waitForText('保存しました（入力済 1 / 全 2 行）。')
                // 未入力かは開いた時点の保存済みの値で決めるため、オンにすると保存した ZZP402 の行が隠れる。
                ->check($uncountedOnly)->pause(200)
                ->assertSee('表示 1 / 全 2 行')
                ->assertMissing("input[name='rows[{$paperRow->id}][counted_quantity]']:not([disabled])")
                ->uncheck($uncountedOnly)->pause(200)
                ->press('行を追加')->pause(200);
            $this->chooseInCombobox($browser, 'added[0][product_id]', 'ZZP401');
            $browser->type('added[0][lot_no]', 'ZZL-ST2');
            $this->setDate($browser, '[name="added[0][expiry_date]"]', now()->addDays(120)->format('Y-m-d'));
            $browser->type('added[0][counted_quantity]', '2')
                ->press('保存する')
                ->waitForText('保存しました（入力済 2 / 全 3 行）。')
                ->assertSee('追加した行');

            $browser->visit('/stocktakes/'.$stocktake->id.'/review')
                ->assertSee('777')->assertSee('333')->assertSee('-7')->assertSee('+2')
                ->assertSee('未入力の行が 1 行あります')
                ->assertButtonDisabled('確定');

            $browser->visit('/stocktakes/'.$stocktake->id.'/count')
                ->type("rows[{$lotRow->id}][counted_quantity]", '333')
                ->press('保存する')->waitForText('保存しました（入力済 3 / 全 3 行）。');
            $browser->visit('/stocktakes/'.$stocktake->id.'/review')
                ->press('確定')->acceptDialog()
                ->waitForText('棚卸を確定しました。差のあった 2 行を在庫に反映しました。')
                ->assertSee('確定済')
                ->assertSee('777');

            $browser->visit('/inventories/'.$this->inventoryId('ZZW404', 'ZZP402'))
                ->assertSee('棚卸調整')->assertSee('-7.00')->assertSeeLink($stocktake->stocktake_no);
        });

        $this->assertSame('770.00', $this->stockOf('ZZW404', 'ZZP402'));
        $this->assertSame('2.00', $this->stockOf('ZZW404', 'ZZP401', 'ZZL-ST2'));
        $this->assertSame(0, DB::table('inventory_transactions')
            ->where('inventory_id', $this->inventoryId('ZZW404', 'ZZP401', 'ZZL-ST1'))->where('transaction_type', 8)->count());
    }

    /** A-10: 棚卸を取りやめると在庫は動かず、倉庫の停止が解ける */
    public function test_a10_stocktake_cancel_releases_the_warehouse(): void
    {
        $this->prepareReceipt('ZZW404', [['ZZP402', '10']]);
        $stocktake = $this->prepareStocktake('ZZW404');
        app(StocktakeRecorder::class)->saveCounts($stocktake, ['rows' => [$stocktake->details->first()->id => ['counted_quantity' => '3']]], $this->adminId);

        $this->browse(function (Browser $browser) use ($stocktake) {
            $this->login($browser);

            $browser->visit('/stocktakes/'.$stocktake->id)->press('取りやめる')->acceptDialog()
                ->waitForText('棚卸を取りやめました。')->assertSee('取りやめ');
            $this->assertSame('10.00', $this->stockOf('ZZW404', 'ZZP402'));

            $this->registerReceiptOnScreen($browser, 'ZZW404', 'ZZP402', '1');
            $browser->waitForText('入庫を登録しました。');
        });

        $this->assertSame('11.00', $this->stockOf('ZZW404', 'ZZP402'));
        $this->assertSame(0, DB::table('inventory_transactions')->where('transaction_type', 8)
            ->where('inventory_id', $this->inventoryId('ZZW404', 'ZZP402'))->count());
    }

    // ───────────── 第2章 トランザクションと排他制御 ─────────────

    /** A-11: 棚卸中の倉庫では、実物が動く操作がすべて止まる */
    public function test_a11_movements_stop_while_stocktake_is_in_progress(): void
    {
        $receiptX = $this->prepareReceipt('ZZW404', [['ZZP402', '20']]);
        $this->prepareReceipt('ZZW401', [['ZZP402', '10']]);
        $transferY = $this->prepareTransfer('ZZW401', 'ZZW404', [['ZZP402', '2']]);
        $transferZ = $this->prepareTransfer('ZZW404', 'ZZW401', [['ZZP402', '1']]);
        $stocktake = $this->prepareStocktake('ZZW404');
        $message = 'この倉庫は棚卸中のため、在庫を動かせません。（棚卸番号 '.$stocktake->stocktake_no.'）';
        $before = [
            DB::table('inventory_receipts')->count(), DB::table('inventory_adjustments')->count(),
            DB::table('inventory_transactions')->count(), $this->stockOf('ZZW404', 'ZZP402'),
        ];

        $this->browse(function (Browser $browser) use ($receiptX, $transferY, $transferZ, $stocktake, $message) {
            $this->login($browser);

            // 1. 入庫の登録（入力値が保たれる）
            $this->registerReceiptOnScreen($browser, 'ZZW404', 'ZZP402', '1');
            $browser->waitForText($message.' 何も登録していません。')->assertInputValue('details[0][quantity]', '1');

            // 2. 入庫の取り消し
            $browser->visit('/inventory-receipts/'.$receiptX->id)->press('取り消す')->acceptDialog()->waitForText($message);

            // 3. 在庫調整の登録
            $browser->visit('/inventory-adjustments/create')
                ->select('warehouse_id', (string) $this->warehouses['ZZW404']->id)
                ->select('reason', (string) AdjustmentReason::Disposal->value);
            $this->chooseInCombobox($browser, 'details[0][product_id]', 'ZZP402');
            $browser->type('details[0][quantity]', '1')->press('登録する')->waitForText($message.' 何も登録していません。');

            // 4. 移動の出庫（移動元が棚卸中）
            $this->registerTransferOnScreen($browser, 'ZZW404', 'ZZW401', 'ZZP402', '1');
            $browser->waitForText($message.' 何も登録していません。');

            // 5. 着荷確定（移動先が棚卸中）
            $browser->visit('/inventory-transfers/'.$transferY->id.'/arrival')->press('着荷確定')
                ->waitForText($message.' 何も更新していません。');

            // 6. 移動の取り消し（移動元が棚卸中）
            $browser->visit('/inventory-transfers/'.$transferZ->id)->press('取り消す')->acceptDialog()->waitForText($message);

            // 7. 移動先が棚卸中でも出庫はできる
            $this->registerTransferOnScreen($browser, 'ZZW401', 'ZZW404', 'ZZP402', '1');
            $browser->waitForText('移動を登録しました。');

            // 8. 在庫詳細の帯
            $browser->visit('/inventories/'.$this->inventoryId('ZZW404', 'ZZP402'))
                ->assertSee('この倉庫は棚卸中です（'.$stocktake->stocktake_no.'）。在庫は動かせません。')
                ->assertSeeLink($stocktake->stocktake_no);

            // 9. 倉庫を無効にできない。ZZW404 には在庫があるため、残存在庫の拒否が先に出る（棚卸中の拒否は、在庫の無い倉庫で
            //    Feature テスト StocktakeTest が確かめる。棚卸を開始してよい検証用の倉庫は ZZW404 だけのため）。
            $browser->visit('/warehouses/'.$this->warehouses['ZZW404']->id.'/edit')->check('is_inactive')->press('保存する')
                ->waitForText('この倉庫には残存在庫があるため無効にできません。');
        });

        $this->assertSame($before, [
            DB::table('inventory_receipts')->count(), DB::table('inventory_adjustments')->count(),
            DB::table('inventory_transactions')->count() - 1, // 7 の出庫の移動出庫の1行だけ増える
            $this->stockOf('ZZW404', 'ZZP402'),
        ]);
        $this->assertSame(InventoryDocumentStatus::Registered, $receiptX->refresh()->status);
        $this->assertSame(InventoryTransferStatus::InTransit, $transferY->refresh()->status);
        $this->assertSame(InventoryTransferStatus::InTransit, $transferZ->refresh()->status);
    }

    /** A-12: 明細のうち1行でも在庫が足りないと、伝票も他の行も残らない */
    public function test_a12_insufficient_line_rolls_back_the_whole_document(): void
    {
        $this->prepareReceipt('ZZW401', [['ZZP402', '10'], ['ZZP401', '3', 'ZZL-A1', 90]]);
        $error = 'ZZ検証ロット商品（ZZL-A1）の在庫が足りません。有効在庫 3、必要 5 何も登録していません。';

        $this->browse(function (Browser $browser) use ($error) {
            $this->login($browser);

            $browser->visit('/inventory-adjustments/create')
                ->select('warehouse_id', (string) $this->warehouses['ZZW401']->id)
                ->select('reason', (string) AdjustmentReason::Disposal->value);
            $this->fillTwoRows($browser);
            $browser->press('登録する')->waitForText($error)
                ->assertSelected('details[1][lot_id]', (string) $this->lotId('ZZL-A1'))
                ->assertInputValue('details[0][quantity]', '2');

            $browser->visit('/inventory-transfers/create')
                ->select('from_warehouse_id', (string) $this->warehouses['ZZW401']->id)
                ->select('to_warehouse_id', (string) $this->warehouses['ZZW402']->id);
            $this->fillTwoRows($browser);
            $browser->press('出庫する')->waitForText($error);

            // 同じ商品の行が2つあると入力チェックで止まる（開発者向けのエラー画面にならない）。
            $browser->visit('/inventory-adjustments/create')
                ->select('warehouse_id', (string) $this->warehouses['ZZW401']->id)
                ->select('reason', (string) AdjustmentReason::Disposal->value);
            $this->chooseInCombobox($browser, 'details[0][product_id]', 'ZZP402');
            $browser->type('details[0][quantity]', '1')->press('行を追加')->pause(200);
            $this->chooseInCombobox($browser, 'details[1][product_id]', 'ZZP402');
            $browser->type('details[1][quantity]', '1')->press('登録する')->waitForText('同じ商品・ロットが複数の行にあります。');
        });

        $this->assertSame(0, InventoryAdjustment::query()->where('warehouse_id', $this->warehouses['ZZW401']->id)->count());
        $this->assertSame(0, InventoryTransfer::query()->where('from_warehouse_id', $this->warehouses['ZZW401']->id)->count());
        $this->assertSame('10.00', $this->stockOf('ZZW401', 'ZZP402'));
        $this->assertNull($this->stockOf('ZZW402', 'ZZP402'));
    }

    /** A-13: 2つの画面で同じ移動を操作すると、後から操作した側が競合で拒否される */
    public function test_a13_second_arrival_is_rejected_as_conflict(): void
    {
        $this->prepareReceipt('ZZW401', [['ZZP402', '10']]);
        $transfer = $this->prepareTransfer('ZZW401', 'ZZW402', [['ZZP402', '2']]);

        $this->browse(function (Browser $first, Browser $second) use ($transfer) {
            $this->login($first);
            $this->login($second);

            $first->visit('/inventory-transfers/'.$transfer->id.'/arrival')->waitForText('移動の着荷確定');
            $second->visit('/inventory-transfers/'.$transfer->id.'/arrival')->waitForText('移動の着荷確定');

            $first->press('着荷確定')->waitForText('着荷を確定しました。');
            $second->press('着荷確定')
                ->waitForText('他のユーザーがこの伝票を更新しました。最新の内容を確認してから操作し直してください。')
                ->assertPathIs('/inventory-transfers/'.$transfer->id);
        });

        $this->assertSame('2.00', $this->stockOf('ZZW402', 'ZZP402'));
    }

    /** A-14: 棚卸を確定した倉庫では、前の日付の伝票と、開始前に登録した伝票の取り消しができない */
    public function test_a14_confirmed_stocktake_sets_date_and_cancel_rules(): void
    {
        $receiptP = $this->prepareReceipt('ZZW404', [['ZZP402', '5']]);
        // 入庫P を棚卸の開始より前に登録したことにする（同じ秒だと前後が決まらないため）。
        sleep(1);
        $stocktake = $this->prepareStocktake('ZZW404');
        $this->confirmStocktakeAsBook($stocktake);
        $today = now()->format('Y-m-d');

        $this->browse(function (Browser $browser) use ($receiptP, $stocktake, $today) {
            $this->login($browser);

            $this->registerReceiptOnScreen($browser, 'ZZW404', 'ZZP402', '1', now()->subDay()->format('Y-m-d'));
            $browser->waitForText('ZZ検証棚卸倉庫は '.$today.' の棚卸を確定しているため、それより前の日付では登録できません。');

            $this->registerReceiptOnScreen($browser, 'ZZW404', 'ZZP402', '1', $today);
            $browser->waitForText('入庫を登録しました。');
            $afterUrl = $browser->driver->getCurrentURL();

            $browser->visit('/inventory-receipts/'.$receiptP->id)->press('取り消す')->acceptDialog()
                ->waitForText('この伝票は ZZ検証棚卸倉庫 の棚卸（'.$stocktake->stocktake_no.'）より前に登録したため取り消せません。数が違う場合は在庫調整で直してください。');

            $browser->visit($afterUrl)->press('取り消す')->acceptDialog()->waitForText('入庫を取り消しました。');
        });

        $this->assertSame(InventoryDocumentStatus::Registered, $receiptP->refresh()->status);
    }

    // ───────────── 第3章 ロット・期限・倉庫の区分 ─────────────

    /** A-15: 在庫一覧の期限のバッジ・絞り込み・在庫0を表示しない・倉庫の区分 */
    public function test_a15_inventory_index_filters(): void
    {
        $this->prepareExpiryLots();
        $this->prepareReceipt('ZZW401', [['ZZP402', '2']]);
        $this->prepareArrival($this->prepareTransfer('ZZW401', 'ZZW403', [['ZZP402', '1']]));
        $this->prepareAdjustment('ZZW401', AdjustmentReason::Disposal, [['ZZP402', 'decrease', '1']]);

        $this->browse(function (Browser $browser) {
            $this->login($browser);

            $browser->visit('/inventories?reset=1');
            $this->chooseInCombobox($browser, 'product_id', 'ZZP401');
            $browser->press('検索')->waitForText('ZZL-OK')
                ->assertSeeIn('table', '期限切れ')->assertSeeIn('table', '期限間近')
                ->assertSeeLink('ZZL-EXP');
            $source = $browser->driver->getPageSource();
            $this->assertTrue(strpos($source, 'ZZL-EXP') < strpos($source, 'ZZL-NEAR') && strpos($source, 'ZZL-NEAR') < strpos($source, 'ZZL-OK'), '賞味期限の昇順に並んでいない。');

            $browser->check('input[name="expiry[]"][value="1"]')->press('検索')->waitForText('ZZL-EXP')
                ->assertDontSee('ZZL-NEAR')->assertDontSee('ZZL-OK');
            $browser->check('input[name="expiry[]"][value="2"]')->press('検索')->waitForText('ZZL-NEAR')
                ->assertSee('ZZL-EXP')->assertDontSee('ZZL-OK');

            $browser->visit('/inventories?reset=1');
            $browser->visit('/inventories?product_id='.$this->products['ZZP402']->id)
                ->assertSeeIn('table', 'ZZ検証不良品倉庫')->assertDontSeeIn('table', 'ZZ検証倉庫A')
                ->uncheck('hide_zero')->press('検索')->waitForTextIn('table', 'ZZ検証倉庫A');

            $browser->visit('/inventories?reset=1');
            $browser->select('warehouse_type', '2')->press('検索')->waitForTextIn('table', 'ZZ検証不良品倉庫')
                ->assertSeeIn('table', '不良品')
                ->assertDontSeeIn('table', 'ZZ検証倉庫A');

            $browser->visit('/inventories?reset=1')->assertChecked('hide_zero')->assertSelected('warehouse_type', '');
        });
    }

    /** A-16: ロット一覧・ロット詳細・期限の訂正 */
    public function test_a16_lot_index_show_and_correction(): void
    {
        $this->prepareExpiryLots();
        $this->prepareTransfer('ZZW401', 'ZZW402', [['ZZP401', '1', 'ZZL-OK']]);

        $this->browse(function (Browser $browser) {
            $this->login($browser);

            $browser->visit('/lots?reset=1')->assertChecked('in_stock');
            $this->chooseInCombobox($browser, 'product_id', 'ZZP401');
            $browser->press('検索')->waitForText('ZZL-OK');
            $source = $browser->driver->getPageSource();
            $this->assertTrue(strpos($source, 'ZZL-EXP') < strpos($source, 'ZZL-NEAR') && strpos($source, 'ZZL-NEAR') < strpos($source, 'ZZL-OK'), '期限の近い順に並んでいない。');

            $browser->visit('/lots/'.$this->lotId('ZZL-OK'))
                ->assertSee('ZZ検証倉庫A')->assertSee('ZZ検証倉庫B')->assertSee('入出庫履歴')->assertSee('移動出庫');
            $historyBefore = DB::table('inventory_transactions')->count();

            $browser->clickLink('期限を訂正する')->waitForText('ロットの期限の訂正');
            $this->setDate($browser, '#expiry_date', '');
            $browser->press('保存する')->waitForText('この商品は賞味期限の入力が必要です。');
            $this->setDate($browser, '#expiry_date', now()->addDays(60)->format('Y-m-d'));
            $this->setDate($browser, '#manufactured_date', now()->addDay()->format('Y-m-d'));
            $browser->press('保存する')->waitForText('製造日は今日以前の日付にしてください。');
            $this->setDate($browser, '#expiry_date', now()->addDays(61)->format('Y-m-d'));
            $this->setDate($browser, '#manufactured_date', '');
            $browser->press('保存する')->waitForText('ロットの期限を訂正しました。')
                ->assertSee('訂正')->assertSee(now()->addDays(61)->format('Y-m-d'));

            $this->assertSame($historyBefore, DB::table('inventory_transactions')->count());
            $this->assertSame(1, DB::table('h_lots')->where('lot_id', $this->lotId('ZZL-OK'))->where('action', 2)->count());
        });
    }

    /** A-17: 商品マスタのロット管理の設定 */
    public function test_a17_product_lot_settings(): void
    {
        $this->prepareReceipt('ZZW401', [['ZZP402', '1']]);

        $this->browse(function (Browser $browser) {
            $this->login($browser);
            $productId = $this->products['ZZP406']->id;

            $browser->visit('/products/'.$productId.'/edit')
                ->assertDisabled('expiry_required')->assertDisabled('expiry_warning_days')
                ->check('is_lot_managed')->check('expiry_required')->type('expiry_warning_days', '1000')
                ->press('保存する')->waitForText('999');
            $browser->type('expiry_warning_days', '15')->press('保存する')->waitForText('商品を更新しました。')
                ->assertSee('15日')->assertSee('必須');
            $browser->visit('/products?reset=1');
            $browser->visit('/products?code=ZZP406')->assertSeeIn('table', 'ZZ検証商品_参照なし')->assertSeeIn('table', 'ロット');

            $browser->visit('/products/'.$productId.'/edit')->uncheck('is_lot_managed')->press('保存する')->waitForText('商品を更新しました。');
            $row = DB::table('products')->where('id', $productId)->first();
            $this->assertSame([0, 0, null], [(int) $row->is_lot_managed, (int) $row->expiry_required, $row->expiry_warning_days]);

            $paperId = $this->products['ZZP402']->id;
            $browser->visit('/products/'.$paperId.'/edit')
                ->assertDisabled('is_lot_managed_display')->assertSee('在庫の記録があるため変更できません。');
            $browser->script("const i = document.querySelector('input[type=hidden][name=is_lot_managed]'); i.value = '1'; i.form.submit();");
            $browser->waitForText('在庫の記録がある商品は、ロット管理の設定を変更できません。');
            $this->assertSame(0, (int) DB::table('products')->where('id', $paperId)->value('is_lot_managed'));
        });
    }

    /** A-18: 不良品の倉庫・倉庫の区分の切り替え・移動中の無効化 */
    public function test_a18_defective_warehouse_and_type_rules(): void
    {
        $this->prepareReceipt('ZZW401', [['ZZP402', '5']]);

        $this->browse(function (Browser $browser) {
            $this->login($browser);

            $browser->visit('/inventory-receipts/create')->assertDontSeeIn('select[name=warehouse_id]', 'ZZ検証不良品倉庫');
            $browser->visit('/inventory-adjustments/create')->assertSeeIn('select[name=warehouse_id]', 'ZZ検証不良品倉庫');
            $browser->visit('/inventory-transfers/create')
                ->assertSeeIn('select[name=from_warehouse_id]', 'ZZ検証不良品倉庫')
                ->assertSeeIn('select[name=to_warehouse_id]', 'ZZ検証不良品倉庫');

            $freeId = $this->warehouses['ZZW406']->id;
            $browser->visit('/warehouses/'.$freeId.'/edit')->radio('warehouse_type', '2')->press('保存する')
                ->waitForText('倉庫を更新しました。')->assertSee('不良品');
            $browser->visit('/warehouses?reset=1');
            $browser->visit('/warehouses?code=ZZW406')->assertSeeIn('table', 'ZZ検証倉庫_参照なし')->assertSeeIn('table', '不良品');
            $browser->visit('/warehouses/'.$freeId.'/edit')->radio('warehouse_type', '1')->press('保存する')->waitForText('倉庫を更新しました。');

            $usedId = $this->warehouses['ZZW401']->id;
            $browser->visit('/warehouses/'.$usedId.'/edit')
                ->assertSee('在庫の記録があるため変更できません。')
                ->assertDisabled('input[name=warehouse_type_display][value="2"]');
            $browser->script("const i = document.querySelector('input[type=hidden][name=warehouse_type]'); i.value = '2'; i.form.submit();");
            $browser->waitForText('在庫の記録がある倉庫は、区分を変更できません。');

            $this->prepareTransfer('ZZW401', 'ZZW402', [['ZZP402', '1']]);
            $browser->visit('/warehouses/'.$this->warehouses['ZZW402']->id.'/edit')->check('is_inactive')->press('保存する')
                ->waitForText('この倉庫には移動中の在庫（または実施中の棚卸）があるため無効にできません。');
        });

        $this->assertSame(1, (int) DB::table('warehouses')->where('id', $this->warehouses['ZZW401']->id)->value('warehouse_type'));
        $this->assertSame(1, (int) DB::table('warehouses')->where('id', $this->warehouses['ZZW402']->id)->value('is_active'));
    }

    // ───────────── 第4章 マスタとの関係 ─────────────

    /** A-19: 伝票から参照される倉庫・商品は削除できず、コードを変えられない */
    public function test_a19_documents_restrict_master_deletion_and_code_change(): void
    {
        $this->prepareReceipt('ZZW405', [['ZZP405', '1']]);

        $this->browse(function (Browser $browser) {
            $this->login($browser);

            $warehouseId = $this->warehouses['ZZW405']->id;
            $browser->visit('/warehouses/'.$warehouseId)->press('削除')->acceptDialog()
                ->waitForText('この倉庫には入庫が1件あるため削除できません。使わなくなった倉庫は削除ではなく「無効にする」を使ってください。');
            $browser->visit('/warehouses/'.$warehouseId.'/edit')->type('code', 'ZZW415')->press('保存する')
                ->waitForText('伝票（入庫・在庫調整・移動・棚卸・受注・出荷・返品）から参照されているため、倉庫コードは変更できません。');

            $productId = $this->products['ZZP405']->id;
            $browser->visit('/products/'.$productId)->press('削除')->acceptDialog()
                ->waitForText('この商品には入庫明細が1件あるため削除できません。販売を終了する場合は削除ではなく「無効にする」を使ってください。');
            $browser->visit('/products/'.$productId.'/edit')->type('code', 'ZZP415')->press('保存する')
                ->waitForText('伝票（見積・受注・入庫・在庫調整・移動・棚卸）から参照されているため、商品コードは変更できません。');

            // 参照が無ければ従来どおり変更・削除できる。
            $browser->visit('/warehouses/'.$this->warehouses['ZZW406']->id.'/edit')->type('code', 'ZZW416')->press('保存する')
                ->waitForText('倉庫を更新しました。')->press('削除')->acceptDialog()->waitForText('倉庫を削除しました。');
            $browser->visit('/products/'.$this->products['ZZP406']->id.'/edit')->type('code', 'ZZP416')->press('保存する')
                ->waitForText('商品を更新しました。')->press('削除')->acceptDialog()->waitForText('商品を削除しました。');
        });

        $this->assertNull(DB::table('warehouses')->where('id', $this->warehouses['ZZW405']->id)->value('deleted_at'));
        $this->assertSame('ZZW405', DB::table('warehouses')->where('id', $this->warehouses['ZZW405']->id)->value('code'));
    }

    // ───────────── 第5章 在庫の履歴 ─────────────

    /** A-20: 在庫詳細の入出庫履歴 */
    public function test_a20_inventory_history_paging_and_links(): void
    {
        $this->prepareReceipt('ZZW401', [['ZZP402', '5']]);
        for ($i = 0; $i < 18; $i++) {
            $this->prepareReceipt('ZZW402', [['ZZP402', '1']]);
        }
        $cancelled = $this->prepareReceipt('ZZW402', [['ZZP402', '2']]);
        app(\App\Services\Inventory\InventoryReceiptRecorder::class)->cancel($cancelled, 1, $this->adminId);
        $plus = $this->prepareAdjustment('ZZW402', AdjustmentReason::Recount, [['ZZP402', 'increase', '3']]);
        $this->prepareAdjustment('ZZW402', AdjustmentReason::Damage, [['ZZP402', 'decrease', '1']]);
        $transfer = $this->prepareTransfer('ZZW401', 'ZZW402', [['ZZP402', '4']]);
        $this->prepareArrival($transfer);
        $inventoryId = $this->inventoryId('ZZW402', 'ZZP402');
        $total = DB::table('inventory_transactions')->where('inventory_id', $inventoryId)->count();
        $this->assertGreaterThanOrEqual(21, $total);

        $this->browse(function (Browser $browser) use ($inventoryId, $total, $plus, $transfer, $cancelled) {
            $this->login($browser);
            $countRows = "return document.querySelectorAll('table tbody tr').length;";

            $browser->visit('/inventories/'.$inventoryId)
                ->assertSee('全'.$total.'件中 1〜20件を表示')
                ->assertSee('取消')->assertSee('取消済');
            $this->assertSame(20, $browser->script($countRows)[0]);

            $browser->visit('/inventories/'.$inventoryId.'?page=2')->assertSee('全'.$total.'件中 21〜'.$total.'件を表示');
            $this->assertSame($total - 20, $browser->script($countRows)[0]);

            $browser->visit('/inventories/'.$inventoryId)->clickLink($plus->adjustment_no)->waitForText('在庫調整詳細');
            $browser->visit('/inventories/'.$inventoryId)->clickLink($transfer->transfer_no)->waitForText('移動詳細');
            $browser->visit('/inventories/'.$inventoryId)->clickLink($cancelled->receipt_no)->waitForText('入庫詳細');
        });

        $sum = DB::table('inventory_transactions')->where('inventory_id', $inventoryId)->whereNotIn('transaction_type', [3, 4])->sum('quantity');
        $this->assertSame(bcadd((string) $sum, '0', 2), $this->stockOf('ZZW402', 'ZZP402'));
    }

    // ───────────── 第6章 画面の型 ─────────────

    /** A-21: 4つの伝票の一覧の検索・条件の保持・クリア */
    public function test_a21_document_lists(): void
    {
        $this->prepareReceipt('ZZW401', [['ZZP402', '10']]);
        $cancelled = $this->prepareReceipt('ZZW401', [['ZZP402', '1']]);
        app(\App\Services\Inventory\InventoryReceiptRecorder::class)->cancel($cancelled, 1, $this->adminId);
        $recount = $this->prepareAdjustment('ZZW401', AdjustmentReason::Recount, [['ZZP402', 'increase', '1']]);
        $shortage = $this->prepareTransfer('ZZW401', 'ZZW402', [['ZZP402', '3']]);
        $shortage->refresh();
        app(\App\Services\Inventory\InventoryTransferRecorder::class)->arrive($shortage, [
            'version' => 1, 'arrival_date' => now()->format('Y-m-d'),
            'details' => [$shortage->details->first()->id => ['arrived_quantity' => '2', 'shortage_reason' => AdjustmentReason::Damage->value]],
        ], $this->adminId);
        $inTransit = $this->prepareTransfer('ZZW401', 'ZZW402', [['ZZP402', '1']]);
        $stocktake = $this->prepareStocktake('ZZW404');

        $this->browse(function (Browser $browser) use ($cancelled, $recount, $shortage, $inTransit, $stocktake) {
            $this->login($browser);
            $zzw401 = (string) $this->warehouses['ZZW401']->id;

            // 入庫：状態の初期値は登録済（取消済は出ない）。取消済を含めると出る。
            $browser->visit('/inventory-receipts?reset=1')->select('warehouse_id', $zzw401)->press('検索')
                ->waitForText('ZZ検証倉庫A')->assertDontSee($cancelled->receipt_no)
                ->check('input[name="status[]"][value="2"]')->press('検索')->waitForText($cancelled->receipt_no);
            $browser->type('receipt_no', $cancelled->receipt_no)->press('検索')->waitForText($cancelled->receipt_no);
            $this->assertSame(1, $browser->script("return document.querySelectorAll('table tbody tr').length;")[0]);

            // 条件の保持：詳細の「一覧へ戻る」で戻ると条件が残り、サイドメニューから開くと初期に戻る。
            $browser->clickLink('詳細')->waitForText('入庫詳細')->clickLink('一覧へ戻る')->waitForText('入庫一覧')
                ->assertInputValue('receipt_no', $cancelled->receipt_no);
            $browser->clickLink('入庫')->waitForText('入庫一覧')->assertInputValue('receipt_no', '')->assertChecked('input[name="status[]"][value="1"]')
                ->assertNotChecked('input[name="status[]"][value="2"]');
            // クリアは画面の入力だけを初期値に戻す。
            $browser->type('receipt_no', 'RC')->check('input[name="status[]"][value="2"]')->press('クリア')
                ->assertInputValue('receipt_no', '')->assertNotChecked('input[name="status[]"][value="2"]');

            // 在庫調整：理由（複数）・移動差異だけ。
            $browser->visit('/inventory-adjustments?reset=1')->select('warehouse_id', $zzw401)
                ->check('input[name="reason[]"][value="6"]')->press('検索')->waitForText($recount->adjustment_no);
            $browser->visit('/inventory-adjustments?reset=1')->check('input[name="from_transfer"][value="1"]')->press('検索')
                ->waitForText('（移動 '.$shortage->transfer_no.' の差異）')->assertDontSee($recount->adjustment_no);

            // 移動：移動中が先。差異ありだけ。
            $browser->visit('/inventory-transfers?reset=1')->select('from_warehouse_id', $zzw401)->press('検索')->waitForText($inTransit->transfer_no);
            $source = $browser->driver->getPageSource();
            $this->assertTrue(strpos($source, $inTransit->transfer_no) < strpos($source, $shortage->transfer_no), '移動中が先に並んでいない。');
            $browser->check('input[name="has_shortage"][value="1"]')->press('検索')->waitForText($shortage->transfer_no)
                ->assertDontSee($inTransit->transfer_no);

            // 棚卸：倉庫・状態、進み具合の列。
            $browser->visit('/stocktakes?reset=1')->select('warehouse_id', (string) $this->warehouses['ZZW404']->id)->press('検索')
                ->waitForText($stocktake->stocktake_no)->assertSee('0 / 0')->assertSee('実施中');
        });
    }

    /** A-22: 在庫伝票の明細入力 */
    public function test_a22_stock_detail_rows(): void
    {
        $this->prepareReceipt('ZZW401', [['ZZP401', '5', 'ZZL-A1', 90]]);

        $this->browse(function (Browser $browser) {
            $this->login($browser);

            $browser->visit('/inventory-receipts/create')->select('warehouse_id', (string) $this->warehouses['ZZW401']->id);
            $this->chooseInCombobox($browser, 'details[0][product_id]', 'ZZP402');
            $browser->type('details[0][quantity]', '2')->press('行を追加')->pause(200);
            $this->chooseInCombobox($browser, 'details[1][product_id]', 'ZZP401');
            $browser->type('details[1][lot_no]', 'ZZL-D1');
            $this->setDate($browser, '[name="details[1][expiry_date]"]', now()->addDays(90)->format('Y-m-d'));
            $browser->type('details[1][quantity]', '1')->press('行を追加')->pause(200);
            $this->chooseInCombobox($browser, 'details[2][product_id]', 'ZZP403');
            $browser->type('details[2][quantity]', '0.5');

            // 3行目を先頭へ並べ替える。SortableJS のドラッグは WebDriver の操作で起こせないため、
            // ドラッグのあとと同じ状態（行の配列の順）を Alpine のデータで作る（画面の順で送られることを確かめる）。
            $browser->script("const d = Alpine.\$data(document.querySelector('form[x-data]')); d.rows.unshift(d.rows.splice(2, 1)[0]);");
            $browser->pause(300);
            // ZZP401（ZZL-D1）の行（並べ替えたあとの3行目）を削除する。
            $browser->script("Array.from(document.querySelectorAll('tbody tr')).filter(tr => tr.innerText.includes('行を削除'))[2].querySelector('button').click();");
            $browser->pause(300);

            $browser->type('details[0][quantity]', '')->type('details[1][quantity]', '1.5')
                ->press('登録する')->waitForText('入力内容を確認してください。')
                ->assertSee('量り売りでない商品の数は整数で入力してください。')
                ->assertEnabled('details[0][lot_no]')->assertDisabled('details[1][lot_no]');
            $this->assertStringContainsString('ZZP403', $browser->inputValue("input[name='details[0][product_id]'] + input"));
            $this->assertStringContainsString('ZZP402', $browser->inputValue("input[name='details[1][product_id]'] + input"));

            $browser->type('details[0][quantity]', '0.5')->type('details[1][quantity]', '2')
                ->press('登録する')->waitForText('入庫を登録しました。');
            $receipt = InventoryReceipt::query()->where('warehouse_id', $this->warehouses['ZZW401']->id)->latest('id')->firstOrFail();
            $this->assertSame(
                [[1, $this->products['ZZP403']->id], [2, $this->products['ZZP402']->id]],
                $receipt->details->map(fn ($detail) => [$detail->line_no, $detail->product_id])->all()
            );

            // 在庫調整：商品を選び直すとロットの選択が外れ、ロット管理しない商品ではロットの選択が無効になる。
            $browser->visit('/inventory-adjustments/create')->select('warehouse_id', (string) $this->warehouses['ZZW401']->id);
            $this->chooseInCombobox($browser, 'details[0][product_id]', 'ZZP401');
            $browser->select('details[0][lot_id]', (string) $this->lotId('ZZL-A1'));
            $this->chooseInCombobox($browser, 'details[0][product_id]', 'ZZP402');
            $browser->assertDisabled('details[0][lot_id]')->assertSelected('details[0][lot_id]', '');
            $this->chooseInCombobox($browser, 'details[0][product_id]', 'ZZP401');
            $browser->assertEnabled('details[0][lot_id]')->assertSelected('details[0][lot_id]', '')
                ->press('行を追加')->pause(200)->assertPresent('input[name="details[1][quantity]"]')
                ->press('行を削除')->pause(200)->assertMissing('input[name="details[1][quantity]"]');
        });
    }

    // ───────────── 第7章 権限 ─────────────

    /** A-23: 在庫の権限とサイドメニュー */
    public function test_a23_inventory_permissions_and_menu(): void
    {
        $this->createZzUser('営業担当', 'zz-sales@example.com');
        $this->createZzUser('倉庫担当', 'zz-warehouse@example.com');
        $receipt = $this->prepareReceipt('ZZW401', [['ZZP401', '1', 'ZZL-A1', 90]]);
        $lotId = $this->lotId('ZZL-A1');

        $this->browse(function (Browser $browser) use ($receipt, $lotId) {
            $this->loginWith($browser, 'zz-sales@example.com');
            $browser->assertSeeIn('aside', '在庫管理');
            foreach (['在庫一覧', 'ロット', '入庫', '在庫調整', '倉庫間移動', '棚卸'] as $label) {
                $browser->assertSeeLink($label);
            }
            $browser->visit('/inventory-receipts?reset=1')->assertDontSee('＋ 入庫を登録');
            $browser->visit('/inventory-adjustments?reset=1')->assertDontSee('＋ 在庫調整を登録');
            $browser->visit('/inventory-transfers?reset=1')->assertDontSee('＋ 移動を登録');
            $browser->visit('/stocktakes?reset=1')->assertDontSee('＋ 棚卸を開始');
            $browser->visit('/inventory-receipts/'.$receipt->id)->assertSee('入庫詳細')->assertDontSee('取り消す');
            $browser->visit('/lots/'.$lotId)->assertSee('ロット詳細')->assertDontSee('期限を訂正する');
            foreach (['/inventory-receipts/create', '/inventory-adjustments/create', '/inventory-transfers/create', '/stocktakes/create', '/lots/'.$lotId.'/edit'] as $url) {
                $browser->visit($url)->assertSee('アクセス権限がありません');
            }

            $this->loginWith($browser, 'zz-warehouse@example.com');
            $browser->visit('/inventory-receipts?reset=1')->assertSee('＋ 入庫を登録');
            $this->registerReceiptOnScreen($browser, 'ZZW401', 'ZZP402', '1');
            $browser->waitForText('入庫を登録しました。');
            $browser->visit('/inventories/create')->assertSee('ページが見つかりません');
            $browser->visit('/inventories/'.$this->inventoryId('ZZW401', 'ZZP402'))->assertDontSee('削除');

            $this->login($browser);
            $roleId = DB::table('roles')->whereNull('company_id')->where('name', '倉庫担当')->value('id');
            $browser->visit('/roles/'.$roleId.'/edit')->assertSee('編集（入庫・在庫調整・移動・棚卸）')
                ->assertDontSee('inventory.create')->assertDontSee('inventory.delete');
            $browser->visit('/permissions?reset=1')->assertSee('inventory.update')
                ->assertDontSee('inventory.create')->assertDontSee('inventory.delete');
        });
    }

    // ───────────── 補助 ─────────────

    private function loginWith(Browser $browser, string $email): void
    {
        $this->startFresh($browser)->visit('/login')->type('email', $email)->type('password', 'password')
            ->press('ログイン')->waitForText('ようこそ');
    }

    /**
     * ロット管理する商品 ZZP401 の期限の状態の確認用ロット（ZZW401 に各1）。期限間近は商品の日数（10日）以内。
     */
    private function prepareExpiryLots(): void
    {
        $this->prepareReceipt('ZZW401', [['ZZP401', '1', 'ZZL-EXP', -1], ['ZZP401', '1', 'ZZL-NEAR', 5], ['ZZP401', '1', 'ZZL-OK', 60]]);
    }

    private function registerReceiptOnScreen(Browser $browser, string $warehouseCode, string $productCode, string $quantity, ?string $date = null): void
    {
        $browser->visit('/inventory-receipts/create')->select('warehouse_id', (string) $this->warehouses[$warehouseCode]->id);
        if ($date !== null) {
            $this->setDate($browser, '#receipt-date', $date);
        }
        $this->chooseInCombobox($browser, 'details[0][product_id]', $productCode);
        $browser->type('details[0][quantity]', $quantity)->press('登録する');
    }

    private function registerTransferOnScreen(Browser $browser, string $from, string $to, string $productCode, string $quantity): void
    {
        $browser->visit('/inventory-transfers/create')
            ->select('from_warehouse_id', (string) $this->warehouses[$from]->id)
            ->select('to_warehouse_id', (string) $this->warehouses[$to]->id);
        $this->chooseInCombobox($browser, 'details[0][product_id]', $productCode);
        $browser->type('details[0][quantity]', $quantity)->press('出庫する');
    }

    /**
     * A-12 の2行（1行目 ZZP402 を2、2行目 ZZP401 の ZZL-A1 を5）。在庫調整は「減」が初期値。
     */
    private function fillTwoRows(Browser $browser): void
    {
        $this->chooseInCombobox($browser, 'details[0][product_id]', 'ZZP402');
        $browser->type('details[0][quantity]', '2')->press('行を追加')->pause(200);
        $this->chooseInCombobox($browser, 'details[1][product_id]', 'ZZP401');
        $browser->select('details[1][lot_id]', (string) $this->lotId('ZZL-A1'))->type('details[1][quantity]', '5');
    }
}
