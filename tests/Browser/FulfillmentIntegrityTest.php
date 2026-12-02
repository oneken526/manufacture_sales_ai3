<?php

namespace Tests\Browser;

use App\Models\Order;
use App\Models\ReturnSlip;
use App\Models\Shipment;
use App\Models\Stocktake;
use App\Services\Fulfillment\OrderAllocator;
use App\Services\Fulfillment\ShipmentConfirmer;
use App\Services\Fulfillment\ShipmentInstructor;
use App\Services\Inventory\StocktakeRecorder;
use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use Tests\Browser\Concerns\FulfillmentVerificationData;
use Tests\DuskTestCase;

/**
 * 004b 出荷・在庫引当の Dusk 検証（A群 第7章 トランザクションと排他制御・第8章 在庫の画面・第9章 マスタとの関係：A-26〜A-31）。
 *
 * テストケース: docs/spec/004b_shipment_allocation/changes/001_20261124/001_7_dusk_testcase_004b_shipment_allocation.md
 * 各メソッドは A-26〜A-31 と1対1で対応する。検証用データ（コードの帯 5xx）はテストの前後で物理削除する（FulfillmentVerificationData）。
 * 棚卸は検証用の ZZW504 だけで開始する（開発データの倉庫では開始しない）。
 * 倉庫コードの変更を拒否する文は、F1（2026-11-29）のあとの文（受注・出荷・返品を含む）で確かめる。
 */
class FulfillmentIntegrityTest extends DuskTestCase
{
    use FulfillmentVerificationData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFulfillmentVerificationData();
    }

    protected function tearDown(): void
    {
        $this->purgeFulfillmentVerificationData();
        parent::tearDown();
    }

    // ───────────── 第7章 トランザクションと排他制御 ─────────────

    /** A-26: 2つの画面での競合 */
    public function test_a26_conflicts_between_two_tabs(): void
    {
        $this->prepareReceipt('ZZW501', [['ZZP502', '10']]);
        $orderId = $this->insertOrder('ZZSO5A26-1', 'ZZC501', [1, 2], [['ZZP502', '4']], $this->ids['ZZW501']);

        $this->browse(function (Browser $first, Browser $second) use ($orderId) {
            $this->login($first);
            $this->login($second);
            $conflict = Order::CONFLICT_MESSAGE;

            // 手順1 在庫引当
            $first->visit('/orders/'.$orderId)->waitForText('ステータス履歴');
            $second->visit('/orders/'.$orderId)->waitForText('ステータス履歴');
            $first->press('在庫引当')->acceptDialog()->waitForText('すべての行を引き当てました。');
            $second->press('在庫引当')->acceptDialog()->waitForText($conflict.' 何も登録していません。');
            $this->assertSame('4.00', $this->lineQuantities('ZZSO5A26-1', 1)['allocated']);

            // 手順2 出荷指示の登録
            $first->visit('/orders/'.$orderId)->clickLink('＋ 出荷指示')->waitForText('出荷指示の登録');
            $second->visit('/orders/'.$orderId)->clickLink('＋ 出荷指示')->waitForText('出荷指示の登録');
            $allocation = "lines[{$this->allocationId('ZZSO5A26-1', 1)}][quantity]";
            $first->type($allocation, '4')->press('登録する')->waitForText('を登録しました。');
            $second->type($allocation, '3')->press('登録する')->waitForText($conflict)->assertPathIs('/orders/'.$orderId);
            $this->assertCount(1, $this->rowsOf($second, '出荷'));
            $this->assertSame('4', $this->rowsOf($second, '明細')[0][7]);
            $shipment = Shipment::withoutGlobalScopes()->where('order_id', $orderId)->firstOrFail();

            // 手順3 出荷指示の修正
            $first->visit('/shipments/'.$shipment->id.'/edit')->waitForText('出荷指示の修正');
            $second->visit('/shipments/'.$shipment->id.'/edit')->waitForText('出荷指示の修正');
            $first->type($allocation, '3')->press('保存する')->waitForText('出荷指示を更新しました。');
            $second->type($allocation, '2')->press('保存する')->waitForText($conflict)->assertPathIs('/shipments/'.$shipment->id);
            $this->assertSame('3.00', (string) DB::table('shipment_details')->where('shipment_id', $shipment->id)->value('instructed_quantity'));

            // 手順4 出荷確定
            $first->visit('/shipments/'.$shipment->id.'/confirmation')->waitFor('#shipment-date');
            $second->visit('/shipments/'.$shipment->id.'/confirmation')->waitFor('#shipment-date');
            $first->press('出荷確定')->acceptDialog()->waitForText('を確定しました。');
            $second->press('出荷確定')->acceptDialog()->waitForText($conflict)->assertPathIs('/shipments/'.$shipment->id);
            $this->assertSame('7.00', $this->stockOf('ZZW501', 'ZZP502'));

            // 手順5 返品（version を見ず、出荷をロックしたあとの数で止める）
            $detailId = $shipment->details()->value('id');
            $first->visit('/shipments/'.$shipment->id.'/returns/create')->waitFor('#return-date');
            $second->visit('/shipments/'.$shipment->id.'/returns/create')->waitFor('#return-date');
            $first->select('reason', '1')->type("lines[{$detailId}][quantity]", '3')->press('登録する')->waitForText('を登録しました。');
            // 実際は、返品できる数が残っていないため出荷詳細へ戻る（テストケースは「返品の登録の画面に戻り、行に赤い文字」。差として報告）。
            $second->select('reason', '1')->type("lines[{$detailId}][quantity]", '1')->press('登録する')
                ->waitForText('この出荷には返品できる数が残っていません。')->assertPathIs('/shipments/'.$shipment->id);
            $this->assertSame(1, ReturnSlip::withoutGlobalScopes()->where('shipment_id', $shipment->id)->count());
        });
    }

    /** A-27: 棚卸中の倉庫では、出荷確定・確定の取り消し・返品が止まり、引当は止まらない */
    public function test_a27_stocktake_blocks_stock_moves_but_not_allocation(): void
    {
        $this->prepareReceipt('ZZW504', [['ZZP502', '20']]);
        $this->prepareReceipt('ZZW501', [['ZZP502', '5']]);
        $w4 = $this->ids['ZZW504'];
        foreach ([['ZZSO5A27-1', '3'], ['ZZSO5A27-2', '2'], ['ZZSO5A27-3', '4'], ['ZZSO5A27-4', '2'], ['ZZSO5A27-5', '1']] as [$number, $quantity]) {
            $this->insertOrder($number, 'ZZC501', [1, 2], [['ZZP502', $quantity]], $w4);
        }
        foreach (['ZZSO5A27-1', 'ZZSO5A27-2', 'ZZSO5A27-3'] as $number) {
            $this->allocate($number);
        }
        $s1 = $this->instruct('ZZSO5A27-1', 'ZZW504', [[1, null, '3']]);
        $s2 = $this->instruct('ZZSO5A27-2', 'ZZW504', [[1, null, '2']]);
        $this->confirmShipment($s2);
        $s3 = $this->instruct('ZZSO5A27-3', 'ZZW504', [[1, null, '4']]);
        $this->confirmShipment($s3);
        $r3 = $this->registerReturn($s3->refresh(), [[1, '1', 'good', 'ZZW504']]);
        $stocktake = $this->prepareStocktake('ZZW504');
        $moving = 'この倉庫は棚卸中のため、在庫を動かせません。（棚卸番号 '.$stocktake->stocktake_no.'）';

        $this->browse(function (Browser $browser, Browser $manager) use ($w4, $s1, $s2, $r3, $stocktake, $moving) {
            $this->login($browser);
            $fourth = $this->orderId('ZZSO5A27-4');

            // 手順1 在庫引当 → 引当解除 → 在庫引当（止まらない）
            $browser->visit('/orders/'.$fourth)->press('在庫引当')->acceptDialog()->waitForText('すべての行を引き当てました。')
                ->press('引当解除')->acceptDialog()->waitForText('引当を外しました（1 行）。')
                ->press('在庫引当')->acceptDialog()->waitForText('すべての行を引き当てました。');

            // 手順2 出荷指示（止まらない）
            $browser->clickLink('＋ 出荷指示')->waitForText('出荷指示の登録')->press('登録する')->waitForText('を登録しました。');

            // 手順3 一括引当（止まらない）
            $this->loginAsRole($manager, '営業マネージャー');
            $manager->visit('/allocation-batches?reset=1')->select('warehouse_id', (string) $w4)->press('一括引当を実行')->acceptDialog()
                ->waitForText('全部引当 1 件')->assertSee('正常終了');
            $this->assertSame('1.00', $this->lineQuantities('ZZSO5A27-5', 1)['allocated']);

            // 手順4 出荷確定は止まる（画面の帯と、押したときの文）
            $transactions = DB::table('inventory_transactions')->count();
            $browser->visit('/shipments/'.$s1->id.'/confirmation')->waitFor('#shipment-date')
                ->assertSee('この倉庫は棚卸中のため、出荷確定できません（棚卸番号 '.$stocktake->stocktake_no.'）。')
                ->press('出荷確定')->acceptDialog()->waitForText($moving.' 何も登録していません。')
                ->assertPathIs('/shipments/'.$s1->id.'/confirmation');
            $this->assertSame([1, $transactions], [(int) DB::table('shipments')->where('id', $s1->id)->value('status'), DB::table('inventory_transactions')->count()]);

            // 手順5 確定の取り消しは止まる
            $browser->visit('/shipments/'.$s2->id)->press('出荷確定を取り消す')->acceptDialog()->waitForText($moving);
            $this->assertSame(2, (int) DB::table('shipments')->where('id', $s2->id)->value('status'));

            // 手順6 棚卸中の倉庫へは返品できない。棚卸中でない倉庫へはできる
            $detailId = $s2->details()->value('id');
            $browser->clickLink('＋ 返品')->waitFor('#return-date')->select('reason', '1')->type("lines[{$detailId}][quantity]", '1')
                ->press('登録する')->waitForText('棚卸中のため、在庫を動かせません。');
            $this->assertStringContainsString('何も登録していません。', implode(' ', $this->alertsOf($browser, 'error')));
            $this->assertSame('1', $browser->value("input[name='lines[{$detailId}][quantity]']"));
            $browser->select("lines[{$detailId}][warehouse_id]", (string) $this->ids['ZZW501'])->press('登録する')->waitForText('を登録しました。');

            // 手順7 返品の取り消しは止まる
            $browser->visit('/returns/'.$r3->id)->press('取り消す')->acceptDialog()->waitForText($moving);
            $this->assertSame(1, (int) DB::table('returns')->where('id', $r3->id)->value('status'));

            // 手順8 在庫詳細の帯（004a のとおり）
            $browser->visit('/inventories/'.$this->inventoryId('ZZW504', 'ZZP502'))->waitForText('この倉庫は棚卸中です（'.$stocktake->stocktake_no.'）。在庫は動かせません。');
        });
    }

    /** A-28: 棚卸で実在庫が引当を下回った在庫を含む出荷は、確定しても何も登録されない */
    public function test_a28_confirmation_over_actual_stock_rolls_back(): void
    {
        $this->prepareReceipt('ZZW504', [['ZZP502', '10'], ['ZZP501', '5', 'ZZL5-FAR', 90]]);
        $this->insertOrder('ZZSO5A28-1', 'ZZC501', [1, 2], [['ZZP501', '3'], ['ZZP502', '8']], $this->ids['ZZW504']);
        $this->allocate('ZZSO5A28-1');
        $shipment = $this->instruct('ZZSO5A28-1', 'ZZW504', [[1, 'ZZL5-FAR', '3'], [2, null, '8']]);

        $this->browse(function (Browser $browser) use ($shipment) {
            $this->login($browser);

            // 手順1 棚卸（ZZP502 を 5・FAR を 5 と数える）。差の確認に警告が出るが、確定は止めない
            $browser->visit('/stocktakes?reset=1')->clickLink('＋ 棚卸を開始')->waitForText('棚卸の開始')
                ->select('warehouse_id', (string) $this->ids['ZZW504'])->press('開始する')->acceptDialog()->waitForText('棚卸を開始しました。');
            $stocktake = Stocktake::withoutGlobalScopes()->where('warehouse_id', $this->ids['ZZW504'])->firstOrFail()->load('details');
            $browser->visit('/stocktakes/'.$stocktake->id.'/count')->waitForText('保存する');
            foreach ($stocktake->details as $detail) {
                $browser->type("rows[{$detail->id}][counted_quantity]", '5');
            }
            $browser->press('保存する')->waitForText('保存しました（入力済 2 / 全 2 行）。')
                ->visit('/stocktakes/'.$stocktake->id)->clickLink('差の確認へ')->waitForText('引当 8 を下回ります')
                ->press('確定')->acceptDialog()->waitForText('棚卸を確定しました。差のあった 1 行を在庫に反映しました。');
            $this->assertSame(['5.00', '8.00'], [$this->stockOf('ZZW504', 'ZZP502'), $this->allocatedOf('ZZW504', 'ZZP502')]);

            // 手順2 確定数 3・8 → 何も登録されない（行1 の FAR も出荷されない）
            $browser->visit('/shipments/'.$shipment->id.'/confirmation')->waitFor('#shipment-date')->press('出荷確定')->acceptDialog()
                ->waitForText('ZZ検証商品の実在庫が足りません。');
            $error = implode(' ', $this->alertsOf($browser, 'error'));
            $this->assertStringContainsString('実在庫 5、出荷 8', $error);
            $this->assertStringContainsString('何も登録していません。', $error);
            $this->assertSame(['3', '8'], $shipment->details()->orderBy('line_no')->pluck('id')->map(fn ($id) => (string) $browser->value("input[name='lines[{$id}][quantity]']"))->all());
            $this->assertSame(1, (int) DB::table('shipments')->where('id', $shipment->id)->value('status'));
            $this->assertSame('5.00', $this->stockOf('ZZW504', 'ZZP501', 'ZZL5-FAR'));
            $this->assertSame(0, DB::table('inventory_transactions')->where('inventory_id', $this->inventoryId('ZZW504', 'ZZP501', 'ZZL5-FAR'))->where('transaction_type', 2)->count());
            $this->assertSame('0.00', $this->lineQuantities('ZZSO5A28-1', 1)['shipped']);

            // 手順3 出荷日を棚卸の日より前にする（004a の文）
            $this->setDate($browser, '#shipment-date', now()->subDay()->format('Y-m-d'));
            $browser->press('出荷確定')->acceptDialog()->waitForText('の棚卸を確定しているため、それより前の日付では登録できません。');
            $browser->assertSee('ZZ検証棚卸倉庫は');

            // 手順4 行2 を 5 にすると確定できる（残りは引当のまま）
            $line2 = $shipment->details()->where('line_no', 2)->value('id');
            $browser->type("lines[{$line2}][quantity]", '5');
            $this->setDate($browser, '#shipment-date', now()->format('Y-m-d'));
            $browser->press('出荷確定')->acceptDialog()->waitForText('出荷 '.$shipment->shipment_no.' を確定しました。');
            $this->assertSame(['5.00', '3.00'], [$this->lineQuantities('ZZSO5A28-1', 2)['shipped'], $this->lineQuantities('ZZSO5A28-1', 2)['allocated']]);
        });
    }

    // ───────────── 第8章 在庫の画面 ─────────────

    /** A-29: 有効在庫がマイナスの在庫を探して、受注の引当を外す */
    public function test_a29_find_negative_available_stock_and_release(): void
    {
        $this->prepareReceipt('ZZW504', [['ZZP502', '10']]);
        $w4 = $this->ids['ZZW504'];
        $this->insertOrder('ZZSO5A29-1', 'ZZC501', [1, 2], [['ZZP502', '6']], $w4, ['delivery_date' => now()->addDays(3)->toDateString()]);
        $this->insertOrder('ZZSO5A29-2', 'ZZC502', [1, 2], [['ZZP502', '2']], $w4, ['delivery_date' => now()->addDays(7)->toDateString()]);
        $this->allocate('ZZSO5A29-1');
        $this->allocate('ZZSO5A29-2');
        $this->instruct('ZZSO5A29-2', 'ZZW504', [[1, null, '2']]);
        $this->confirmStocktakeWithCounts('ZZW504', '5');

        $this->browse(function (Browser $browser) use ($w4) {
            $this->login($browser);
            $inventoryId = $this->inventoryId('ZZW504', 'ZZP502');

            // 手順1 在庫一覧の「マイナス」
            $browser->visit('/inventories?reset=1');
            $this->assertSame(['すべて', 'あり', 'なし', 'マイナス'], $this->optionTexts($browser, 'select[name="stock"]'));
            $browser->select('stock', 'negative')->select('warehouse_id', (string) $w4)->press('検索')->waitForText('ZZ検証商品');
            $this->assertStringContainsString('-3.00', implode(' ', $this->listRow($browser, 'ZZ検証商品')));
            $this->assertTrue($browser->script("return [...document.querySelectorAll('tbody td')].some((td) => td.textContent.trim().startsWith('-3.00') && td.className.includes('text-[#b91c1c]'));")[0], '有効在庫 -3.00 は赤い文字');

            // 手順2 在庫詳細の帯と引当中の受注（納期の早い順）
            $browser->visit('/inventories/'.$inventoryId)->waitForText('引当中の受注');
            $browser->assertSee('引当が実在庫を 3.00 個 超えています。引当中の受注から、外す受注を選んで引当を解除してください。');
            $this->assertTrue($browser->script("return [...document.querySelectorAll('div.border-l-2')].some((d) => d.textContent.includes('引当が実在庫を') && d.className.includes('text-[#b45309]'));")[0], 'amber の帯');
            $rows = $this->rowsOf($browser, '引当中の受注');
            $this->assertSame(['ZZSO5A29-1', 'ZZ検証得意先A', now()->addDays(3)->format('Y/m/d'), '1', '6.00 個', '0.00 個'], $rows[0]);
            $this->assertSame(['ZZSO5A29-2', 'ZZ検証得意先B', now()->addDays(7)->format('Y/m/d'), '1', '2.00 個', '2.00 個'], $rows[1]);

            // 手順3 受注詳細へ移って行の「解除」
            $browser->clickLink('ZZSO5A29-1')->waitForText('引当の内訳');
            $this->clickInRow($browser, '引当の内訳', 0, '解除')->acceptDialog()->waitForText('引当を外しました（1 行）。');

            // 手順4 帯が消え、有効在庫 3.00。「マイナス」では出ない
            $browser->visit('/inventories/'.$inventoryId)->waitForText('引当中の受注');
            $browser->assertDontSee('引当が実在庫を');
            $this->assertStringContainsString('3.00', $this->badgeUnder($browser, '有効在庫数')['text']);
            $this->assertSame(['ZZSO5A29-2'], array_map(fn (array $row) => $row[0], $this->rowsOf($browser, '引当中の受注')));
            $browser->visit('/inventories?reset=1')->select('stock', 'negative')->select('warehouse_id', (string) $w4)->press('検索')
                ->waitForText('在庫一覧')->assertDontSee('ZZ検証商品');
        });
    }

    /** A-30: 入出庫履歴の関連伝票と「出荷による引当の消し込み」・ロット詳細の出荷先 */
    public function test_a30_inventory_history_references_and_lot_shipments(): void
    {
        $this->prepareReceipt('ZZW501', [['ZZP501', '10', 'ZZL5-MID', 30], ['ZZP501', '5', 'ZZL5-FAR', 90]]);
        $w1 = $this->ids['ZZW501'];
        $first = $this->insertOrder('ZZSO5A30-1', 'ZZC501', [1, 2], [['ZZP501', '4']], $w1);
        $this->allocate('ZZSO5A30-1');
        app(OrderAllocator::class)->release($first, null, $this->orderDetailId('ZZSO5A30-1', 1));
        $this->allocate('ZZSO5A30-1');
        $s1 = $this->instruct('ZZSO5A30-1', 'ZZW501', [[1, 'ZZL5-MID', '4']]);
        $this->confirmShipment($s1);
        $r1 = $this->registerReturn($s1->refresh(), [[1, '1', 'good', 'ZZW501']]);
        $this->insertOrder('ZZSO5A30-2', 'ZZC501', [1, 2], [['ZZP501', '1']], $w1);
        $this->allocate('ZZSO5A30-2');
        $s2 = $this->instruct('ZZSO5A30-2', 'ZZW501', [[1, 'ZZL5-MID', '1']]);
        $this->confirmShipment($s2);
        app(ShipmentConfirmer::class)->cancelConfirmation($s2->refresh(), $s2->version);

        $this->browse(function (Browser $browser) use ($first, $s1, $s2, $r1) {
            $this->login($browser);
            $inventoryId = $this->inventoryId('ZZW501', 'ZZP501', 'ZZL5-MID');

            // 手順1 入出庫履歴の区分と関連伝票
            $browser->visit('/inventories/'.$inventoryId)->waitForText('入出庫履歴');
            $history = implode("\n", $this->historyRows($browser));
            foreach ([
                '|入庫|+10.00袋|',
                '|引当|+4.00袋（引当）|受注ZZSO5A30-1',
                '|引当解除|-4.00袋（引当）|受注ZZSO5A30-1',
                '|出庫|-4.00袋|出荷'.$s1->shipment_no,
                '|出荷による引当の消し込み|-4.00袋（引当）|出荷'.$s1->shipment_no,
                '|返品入庫|+1.00袋|返品'.$r1->return_no,
                '|出庫|-1.00袋|出荷'.$s2->shipment_no,
                '|出庫|+1.00袋|出荷'.$s2->shipment_no,
                '|出荷による引当の消し込み|-1.00袋（引当）|出荷'.$s2->shipment_no,
                '|出荷による引当の消し込み|+1.00袋（引当）|出荷'.$s2->shipment_no,
            ] as $expected) {
                $this->assertStringContainsString($expected, $history);
            }
            $this->assertSame(2, substr_count($history, '取消済'));
            $this->assertSame('7.00', $this->stockOf('ZZW501', 'ZZP501', 'ZZL5-MID'));
            $this->assertSame('1.00', $this->allocatedOf('ZZW501', 'ZZP501', 'ZZL5-MID'));

            // 手順2 関連伝票のリンク
            $browser->clickLink('ZZSO5A30-1')->waitForText('ステータス履歴')->assertPathIs('/orders/'.$first)->back()->waitForText('入出庫履歴');
            $browser->clickLink($s1->shipment_no)->waitForText('出荷番号')->assertPathIs('/shipments/'.$s1->id)->back()->waitForText('入出庫履歴');
            $browser->clickLink($r1->return_no)->waitForText('返品番号')->assertPathIs('/returns/'.$r1->id);

            // 手順3 ロット詳細の出荷先（出荷済だけ）と入出庫履歴（倉庫の列付き）
            $browser->visit('/lots/'.$this->lotId('ZZL5-MID'))->waitForText('出荷先');
            $shipments = $this->rowsOf($browser, '出荷先');
            $this->assertCount(1, $shipments, '出荷指示済に戻った S2 は出ない');
            $this->assertSame([now()->format('Y/m/d'), $s1->shipment_no, 'ZZ検証得意先A'], array_slice($shipments[0], 0, 3));
            $this->assertSame(['4.00 袋', '1.00 袋'], array_slice($shipments[0], 4, 2));
            $browser->assertSeeLink($s1->shipment_no);
            $this->assertStringContainsString('ZZ検証出荷倉庫A', implode(' ', $this->rowsOf($browser, '入出庫履歴')[0]));
            $browser->visit('/lots/'.$this->lotId('ZZL5-FAR'))->waitForText('まだ出荷していません。');
        });
    }

    // ───────────── 第9章 マスタとの関係 ─────────────

    /** A-31: 出荷・返品・受注から参照される倉庫は削除できない */
    public function test_a31_warehouses_referenced_by_fulfillment_cannot_be_deleted(): void
    {
        [$w1, $w5, $w6] = [$this->ids['ZZW501'], $this->ids['ZZW505'], $this->ids['ZZW506']];
        $this->insertOrder('ZZSO5A31-1', 'ZZC501', [1], [['ZZP502', '1']], $w5);
        $this->prepareReceipt('ZZW501', [['ZZP502', '5']]);
        $this->insertOrder('ZZSO5A31-2', 'ZZC501', [1, 2], [['ZZP502', '2']], $w1);
        $this->insertOrder('ZZSO5A31-3', 'ZZC501', [1, 2], [['ZZP502', '1']], $w1);
        $this->allocate('ZZSO5A31-2');
        $this->allocate('ZZSO5A31-3');
        $shipment = $this->instruct('ZZSO5A31-2', 'ZZW501', [[1, null, '2']]);
        $this->confirmShipment($shipment);
        $this->registerReturn($shipment->refresh(), [[1, '1', 'good', 'ZZW502']]);
        $cancelled = $this->instruct('ZZSO5A31-3', 'ZZW501', [[1, null, '1']]);
        app(ShipmentInstructor::class)->cancel($cancelled->refresh(), $cancelled->version, $this->adminId);
        DB::table('customers')->where('id', $this->ids['ZZC503'])->update(['default_warehouse_id' => $w6]);
        $guidance = '使わなくなった倉庫は削除ではなく「無効にする」を使ってください。';

        $this->browse(function (Browser $browser) use ($w1, $w5, $w6, $guidance) {
            $this->login($browser);

            // 手順1 受注だけから参照される倉庫：削除もコードの変更もできない
            $browser->visit('/warehouses/'.$w5)->press('削除')->acceptDialog()
                ->waitForText('この倉庫には受注明細の出荷倉庫1件・受注の既定の出荷倉庫1件が紐づいているため削除できません。'.$guidance);
            $browser->visit('/warehouses/'.$w5.'/edit')->type('code', 'ZZW595')->press('保存する')
                ->waitForText('伝票（入庫・在庫調整・移動・棚卸・受注・出荷・返品）から参照されているため、倉庫コードは変更できません。');
            $this->assertSame('ZZW505', DB::table('warehouses')->where('id', $w5)->value('code'));

            // 手順2 返品の明細だけ・入庫と出荷（論理削除を含む）と受注
            $browser->visit('/warehouses/'.$this->ids['ZZW502'])->press('削除')->acceptDialog()
                ->waitForText('この倉庫には返品の明細が1件あるため削除できません。'.$guidance);
            $browser->visit('/warehouses/'.$w1)->press('削除')->acceptDialog()
                ->waitForText('この倉庫には入庫1件・出荷2件・受注明細の出荷倉庫2件・受注の既定の出荷倉庫2件が紐づいているため削除できません。'.$guidance);

            // 手順3 参照の無い倉庫は削除でき、得意先の既定が空になる
            $browser->visit('/warehouses/'.$w6)->press('削除')->acceptDialog()->waitForText('倉庫を削除しました。');
            $browser->visit('/customers/'.$this->ids['ZZC503'])->waitForText('既定の出荷倉庫');
            $this->assertSame('—', $this->badgeUnder($browser, '既定の出荷倉庫')['text']);
            $this->assertSame([null], DB::table('h_customers')->where('customer_id', $this->ids['ZZC503'])->pluck('default_warehouse_id')->all());
        });
    }

    // ───────────── 補助 ─────────────

    /**
     * 倉庫の棚卸を開始し、全行を $counted と数えて確定する（使用データの準備）。
     */
    private function confirmStocktakeWithCounts(string $warehouseCode, string $counted): void
    {
        $recorder = app(StocktakeRecorder::class);
        $stocktake = $this->prepareStocktake($warehouseCode);
        $recorder->saveCounts($stocktake, ['rows' => $stocktake->details->mapWithKeys(fn ($detail) => [
            $detail->id => ['counted_quantity' => $counted],
        ])->all()], $this->adminId);
        $recorder->confirm($stocktake->refresh(), $stocktake->version, $this->adminId);
    }
}
