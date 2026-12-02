<?php

namespace Tests\Browser;

use App\Models\ReturnSlip;
use App\Models\Shipment;
use App\Services\Fulfillment\ReturnRecorder;
use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use Tests\Browser\Concerns\FulfillmentVerificationData;
use Tests\DuskTestCase;

/**
 * 004b 出荷・在庫引当の Dusk 検証（A群 第3章 出荷：A-8〜A-14）。
 *
 * テストケース: docs/spec/004b_shipment_allocation/changes/001_20261124/001_7_dusk_testcase_004b_shipment_allocation.md
 * 各メソッドは A-8〜A-14 と1対1で対応する。検証用データ（コードの帯 5xx）はテストの前後で物理削除する（FulfillmentVerificationData）。
 * 出荷指示の登録・修正の数の誤り（指示できる数の超過・期限切れのロット）は、F2（2026-11-29）のあとの動き＝その行の赤い文字で確かめる。
 */
class FulfillmentShipmentTest extends DuskTestCase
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

    /** A-8: 受注詳細の「＋ 出荷指示」（倉庫ごと）→ 出荷指示の登録 */
    public function test_a8_instruct_shipment_from_order_per_warehouse(): void
    {
        $orderId = $this->prepareTwoWarehouseOrder();
        $draftId = $this->insertOrder('ZZSO5A8-2', 'ZZC501', [1], [['ZZP502', '1']], $this->ids['ZZW501']);
        $unallocatedId = $this->insertOrder('ZZSO5A8-3', 'ZZC501', [1, 2], [['ZZP502', '1']], $this->ids['ZZW501']);

        $this->browse(function (Browser $browser) use ($orderId, $draftId, $unallocatedId) {
            $this->login($browser);
            $delivery = now()->addDays(14);

            // 手順1 倉庫ごとのボタン（オレンジ）
            $browser->visit('/orders/'.$orderId)->waitForText('引当の内訳');
            $actions = $this->actionLabels($browser);
            $this->assertContains('＋ 出荷指示（ZZ検証出荷倉庫A）', $actions);
            $this->assertContains('＋ 出荷指示（ZZ検証出荷倉庫B）', $actions);
            $this->assertTrue($browser->script("return [...document.querySelectorAll('a')].filter((a) => a.textContent.includes('＋ 出荷指示')).every((a) => a.className.includes('bg-[#ea580c]'));")[0]);

            // 手順2 登録の画面の初期値
            $browser->clickLink('＋ 出荷指示（ZZ検証出荷倉庫A）')->waitForText('出荷指示の登録')
                ->assertSee('ZZSO5A8-1')->assertSee('ZZ検証得意先A')->assertSee($delivery->format('Y/m/d'))->assertSee('ZZW501：ZZ検証出荷倉庫A');
            $this->assertSame($delivery->format('Y-m-d'), $browser->value('#planned-shipment-date'));
            $this->assertSame((string) $this->ids['addrA'], $browser->value('#delivery-address-id'));
            $rows = $this->rowsOf($browser, '明細');
            $this->assertCount(2, $rows, '倉庫 B の行は出ない');
            $this->assertSame(['1', 'ZZP501 ZZ検証ロット商品', 'ZZL5-NEAR'], array_slice($rows[0], 0, 3));
            $this->assertStringContainsString('期限間近', $rows[0][3]);
            $this->assertSame(['3', '3'], array_slice($rows[0], 4, 2));
            $this->assertSame(['ZZL5-MID', '5', '5'], [$rows[1][2], $rows[1][4], $rows[1][5]]);
            $near = $this->allocationId('ZZSO5A8-1', 1, 'ZZL5-NEAR');
            $mid = $this->allocationId('ZZSO5A8-1', 1, 'ZZL5-MID');
            $this->assertSame(['3', '5'], [$browser->value("input[name='lines[{$near}][quantity]']"), $browser->value("input[name='lines[{$mid}][quantity]']")]);

            // 手順3 登録
            $browser->type("lines[{$mid}][quantity]", '2')->type('note', 'ZZ検証出荷')->press('登録する')->waitForText('を登録しました。');
            $shipment = Shipment::withoutGlobalScopes()->where('order_id', $orderId)->firstOrFail();
            $this->assertMatchesRegularExpression('/^SH'.$delivery->format('Ym').'\d{4}$/', $shipment->shipment_no);
            $browser->assertPathIs('/shipments/'.$shipment->id)->assertSee('出荷指示 '.$shipment->shipment_no.' を登録しました。')
                ->assertSee('出荷指示済')->assertSee('ZZ検証出荷')->assertSee('システム管理者（');
            $this->assertSame([['3', '—'], ['2', '—']], array_map(fn (array $row) => [$row[5], $row[6]], $this->rowsOf($browser, '明細')));
            $actions = $this->actionLabels($browser);
            $this->assertSame([], array_values(array_diff(['出荷確定', '修正', '出荷指示を取り消す'], $actions)));
            $this->assertEmpty(array_intersect(['＋ 返品', '出荷確定を取り消す'], $actions));

            // 手順4 受注詳細・在庫は動かない
            $browser->visit('/orders/'.$orderId)->waitForText('引当の内訳');
            $this->assertSame(['8', '5'], array_slice($this->rowsOf($browser, '明細')[0], 6, 2));
            $allocations = $this->rowsOf($browser, '引当の内訳');
            $this->assertSame(['3', '2'], [$allocations[0][6], $allocations[1][6]]);
            $this->assertSame([$shipment->shipment_no, '出荷指示済', 'ZZ検証出荷倉庫A', $delivery->format('Y/m/d'), '—', '2 行'], $this->rowsOf($browser, '出荷')[0]);
            $actions = $this->actionLabels($browser);
            $this->assertContains('＋ 出荷指示（ZZ検証出荷倉庫A）', $actions);
            $this->assertContains('＋ 出荷指示（ZZ検証出荷倉庫B）', $actions);
            $this->assertSame('未出荷', $this->badgeUnder($browser, '出荷状況')['text']);
            $this->assertSame(['10.00', '5.00'], [$this->stockOf('ZZW501', 'ZZP501', 'ZZL5-MID'), $this->allocatedOf('ZZW501', 'ZZP501', 'ZZL5-MID')]);
            $this->assertSame(2, DB::table('inventory_transactions')->where('inventory_id', $this->inventoryId('ZZW501', 'ZZP501', 'ZZL5-MID'))->count());

            // 手順5 開けないとき
            $browser->visit('/orders/'.$orderId.'/shipments/create')->waitForText('出荷指示を出す倉庫を選んでください（倉庫ごとの「＋ 出荷指示」から開きます）。')
                ->assertPathIs('/orders/'.$orderId);
            $browser->visit('/orders/'.$draftId.'/shipments/create')->waitForText('「作成中」の受注には出荷指示を出せません。');
            $browser->visit('/orders/'.$unallocatedId.'/shipments/create')->waitForText('出荷指示を出せる引当がありません（指示していない引当がありません）。');
            $this->assertSame(['出荷指示を出せる引当がありません（指示していない引当がありません）。'], $this->alertsOf($browser, 'error'));
        });
    }

    /** A-9: 出荷指示の修正・取り消し */
    public function test_a9_update_and_cancel_instruction(): void
    {
        $orderId = $this->prepareTwoWarehouseOrder();
        $shipment = $this->instruct('ZZSO5A8-1', 'ZZW501', [[1, 'ZZL5-NEAR', '3'], [1, 'ZZL5-MID', '2']], now()->addDays(14)->format('Y-m-d'));

        $this->browse(function (Browser $browser) use ($orderId, $shipment) {
            $this->login($browser);
            $near = $this->allocationId('ZZSO5A8-1', 1, 'ZZL5-NEAR');
            $mid = $this->allocationId('ZZSO5A8-1', 1, 'ZZL5-MID');

            // 手順1 修正の画面（指示できる数＝指示していない分＋この出荷の指示数）
            $browser->visit('/shipments/'.$shipment->id)->clickLink('修正')->waitForText('出荷指示の修正');
            $rows = $this->rowsOf($browser, '明細');
            $this->assertSame([['ZZL5-NEAR', '3'], ['ZZL5-MID', '5']], array_map(fn (array $row) => [$row[2], $row[5]], $rows));
            $this->assertSame(['3', '2'], [$browser->value("input[name='lines[{$near}][quantity]']"), $browser->value("input[name='lines[{$mid}][quantity]']")]);

            // 手順2 指示できる数を超える → その行の赤い文字（F2）。入力は保たれ、何も変わらない
            $before = DB::table('shipment_details')->where('shipment_id', $shipment->id)->orderBy('id')->pluck('instructed_quantity')->all();
            $browser->type("lines[{$mid}][quantity]", '6')->press('保存する')->waitForText('指示数が、指示できる数（5）を超えています。')
                ->assertPathIs('/shipments/'.$shipment->id.'/edit');
            $this->assertSame(['入力内容を確認してください。'], $this->alertsOf($browser, 'error'));
            $this->assertSame('6', $browser->value("input[name='lines[{$mid}][quantity]']"));
            $this->assertSame($before, DB::table('shipment_details')->where('shipment_id', $shipment->id)->orderBy('id')->pluck('instructed_quantity')->all());

            // 手順3 NEAR 0・MID 5・本日・届け先 B
            $browser->type("lines[{$near}][quantity]", '0')->type("lines[{$mid}][quantity]", '5');
            $this->setDate($browser, '#planned-shipment-date', now()->format('Y-m-d'));
            $browser->select('delivery_address_id', (string) $this->ids['addrB'])->press('保存する')->waitForText('出荷指示を更新しました。')
                ->assertSee(now()->format('Y/m/d'))->assertSee('ZZ検証納品先B');
            $rows = $this->rowsOf($browser, '明細');
            $this->assertCount(1, $rows);
            $this->assertSame(['1', 'ZZL5-MID', '5'], [$rows[0][0], $rows[0][3], $rows[0][5]]);

            // 手順4 受注詳細の引当の内訳
            $browser->visit('/orders/'.$orderId)->waitForText('引当の内訳');
            $allocations = $this->rowsOf($browser, '引当の内訳');
            $this->assertSame(['0', '5'], [$allocations[0][6], $allocations[1][6]]);
            $this->assertSame('5', $this->rowsOf($browser, '明細')[0][7]);

            // 手順5 取り消し（引当は受注に残る・在庫は動かない）
            $transactions = DB::table('inventory_transactions')->count();
            $browser->visit('/shipments/'.$shipment->id)->press('出荷指示を取り消す')
                ->assertDialogOpened('この出荷指示を取り消します。引当は受注に残ります。よろしいですか？')
                ->acceptDialog()->waitForText('出荷指示 '.$shipment->shipment_no.' を取り消しました。')->assertPathIs('/orders/'.$orderId);
            $this->assertSame([], $this->rowsOf($browser, '出荷'));
            $this->assertSame(['8', '0'], array_slice($this->rowsOf($browser, '明細')[0], 6, 2));
            $this->assertSame($transactions, DB::table('inventory_transactions')->count());

            // 手順6 取り消した出荷は見つからない
            $browser->visit('/shipments/'.$shipment->id)->assertSee('ページが見つかりません');
            $browser->visit('/shipments?reset=1')->assertDontSee($shipment->shipment_no);
        });
    }

    /** A-10: 出荷確定（全部）で在庫が減り、受注が完了になる */
    public function test_a10_confirm_all_reduces_stock_and_completes_order(): void
    {
        $this->prepareReceipt('ZZW501', [['ZZP501', '3', 'ZZL5-NEAR', 5], ['ZZP501', '10', 'ZZL5-MID', 30], ['ZZP502', '10']]);
        $orderId = $this->insertOrder('ZZSO5A10-1', 'ZZC501', [1, 2], [['ZZP501', '5'], ['ZZP502', '4']], $this->ids['ZZW501']);
        $this->allocate('ZZSO5A10-1');
        $shipment = $this->instruct('ZZSO5A10-1', 'ZZW501', [[1, 'ZZL5-NEAR', '3'], [1, 'ZZL5-MID', '2'], [2, null, '4']]);

        $this->browse(function (Browser $browser) use ($orderId, $shipment) {
            $this->login($browser);
            $no = $shipment->shipment_no;

            // 手順1 確定の画面の初期値
            $browser->visit('/shipments/'.$shipment->id)->clickLink('出荷確定')->waitFor('#shipment-date');
            $this->assertSame(now()->format('Y-m-d'), $browser->value('#shipment-date'));
            $this->assertSame(['3', '2', '4'], $this->confirmInputs($browser, $shipment));
            $browser->assertDontSee('は引当のまま受注に残ります');

            // 手順2 確定
            $browser->press('出荷確定')
                ->assertDialogOpened('出荷を確定します。在庫が減ります。指示より少ない行の残りは引当のまま受注に残ります。よろしいですか？')
                ->acceptDialog()->waitForText('出荷 '.$no.' を確定しました。受注 ZZSO5A10-1 が完了しました。');

            // 手順3 出荷詳細・受注詳細
            $browser->assertSee('出荷済')->assertSee(now()->format('Y/m/d'));
            $this->assertSame([['3', '3', '0'], ['2', '2', '0'], ['4', '4', '0']], array_map(fn (array $row) => [$row[5], $row[6], $row[7]], $this->rowsOf($browser, '明細')));
            $actions = $this->actionLabels($browser);
            $this->assertSame([], array_values(array_diff(['＋ 返品', '出荷確定を取り消す'], $actions)));
            $this->assertEmpty(array_intersect(['出荷確定', '修正', '出荷指示を取り消す'], $actions));

            $browser->visit('/orders/'.$orderId)->waitForText('ステータス履歴');
            $this->assertSame('teal', $this->badgeUnder($browser, '受注番号')['tone']);
            $this->assertStringContainsString('完了', $this->badgeUnder($browser, '受注番号')['text']);
            $this->assertSame(['text' => '—', 'tone' => null], $this->badgeUnder($browser, '引当状況'));
            $this->assertSame(['text' => '出荷済', 'tone' => 'teal'], $this->badgeUnder($browser, '出荷状況'));
            $details = $this->rowsOf($browser, '明細');
            $this->assertSame([['0', '5', '0'], ['0', '4', '0']], [[$details[0][6], $details[0][8], $details[0][10]], [$details[1][6], $details[1][8], $details[1][10]]]);
            $this->assertSame([], $this->rowsOf($browser, '引当の内訳'));
            $histories = $this->rowsOf($browser, 'ステータス履歴');
            // ステータス履歴は新しい順。
            $this->assertSame(['受注確定', '完了', 'システム管理者'], array_slice($histories[0], 1, 3));
            $this->assertSame(['一覧に戻る'], $this->actionLabels($browser));

            // 手順4 在庫詳細・在庫一覧
            $browser->visit('/inventories/'.$this->inventoryId('ZZW501', 'ZZP501', 'ZZL5-NEAR'))->waitForText('入出庫履歴');
            $this->assertSame(['0.00', '0.00'], [$this->stockOf('ZZW501', 'ZZP501', 'ZZL5-NEAR'), $this->allocatedOf('ZZW501', 'ZZP501', 'ZZL5-NEAR')]);
            $history = implode("\n", $this->historyRows($browser));
            $this->assertStringContainsString('|出庫|-3.00袋|出荷'.$no, $history);
            $this->assertStringContainsString('|出荷による引当の消し込み|-3.00袋（引当）|出荷'.$no, $history);
            $browser->visit('/inventories/'.$this->inventoryId('ZZW501', 'ZZP502'))->waitForText('入出庫履歴');
            $this->assertStringContainsString('6.00', $this->badgeUnder($browser, '実在庫数')['text']);
            $this->assertStringContainsString('0.00', $this->badgeUnder($browser, '引当残数')['text']);
            $this->assertStringContainsString('6.00', $this->badgeUnder($browser, '有効在庫数')['text']);
            $browser->visit('/inventories?reset=1');
            $this->chooseInCombobox($browser, 'product_id', 'ZZ検証ロット商品');
            $browser->press('検索')->waitForText('ZZL5-MID')->assertDontSee('ZZL5-NEAR');
        });
    }

    /** A-11: 確定数が指示より少ない行・確定数0の行・確定数の入力チェック */
    public function test_a11_partial_and_zero_confirmation_and_validation(): void
    {
        $this->prepareReceipt('ZZW501', [['ZZP502', '10'], ['ZZP503', '5'], ['ZZP501', '3', 'ZZL5-NEAR', 5]]);
        $orderId = $this->insertOrder('ZZSO5A11-1', 'ZZC501', [1, 2], [['ZZP502', '10'], ['ZZP503', '2.5'], ['ZZP501', '3']], $this->ids['ZZW501']);
        $this->allocate('ZZSO5A11-1');
        $shipment = $this->instruct('ZZSO5A11-1', 'ZZW501', [[1, null, '10'], [2, null, '2.5'], [3, 'ZZL5-NEAR', '3']]);

        $this->browse(function (Browser $browser) use ($orderId, $shipment) {
            $this->login($browser);
            [$l1, $l2, $l3] = $shipment->details()->orderBy('line_no')->pluck('id')->map(fn ($id) => "lines[{$id}][quantity]")->all();
            $rest = fn (int $row) => $this->rowsOf($browser, '明細')[$row];

            // 手順1 残りの表示（入力に合わせて出る・消える）
            $browser->visit('/shipments/'.$shipment->id.'/confirmation')->waitFor('#shipment-date');
            $browser->type($l1, '7')->pause(200);
            $this->assertStringContainsString('残り 3 は引当のまま受注に残ります', implode(' ', $rest(0)));
            $browser->type($l1, '10')->pause(200);
            $this->assertStringNotContainsString('残り', implode(' ', $rest(0)));
            $browser->type($l2, '2.25')->type($l3, '0')->pause(200);
            $this->assertStringContainsString('残り 0.25 は引当のまま受注に残ります', implode(' ', $rest(1)));
            $this->assertStringContainsString('残り 3 は引当のまま受注に残ります', implode(' ', $rest(2)));

            // 手順2 全行0
            $browser->type($l1, '0')->type($l2, '0')->type($l3, '0')->press('出荷確定')->acceptDialog()
                ->waitForText('確定数が全行0です。出せない場合は出荷指示を取り消してください。');

            // 手順3 入力チェック（入力値は保たれ、在庫・状態は変わらない）
            $browser->type($l1, '11')->type($l2, '2.5')->type($l3, '3')->press('出荷確定')->acceptDialog()->waitForText('指示数より多くは確定できません。');
            $this->assertSame('11', $browser->value("input[name='{$l1}']"));
            $browser->type($l1, '7.5')->press('出荷確定')->acceptDialog()->waitForText('量り売りでない商品は整数で入力してください。');
            $browser->type($l1, '7');
            $this->setDate($browser, '#shipment-date', now()->addDay()->format('Y-m-d'));
            $browser->press('出荷確定')->acceptDialog()->waitForText('出荷日は今日以前の日付にしてください。');
            $this->assertSame(1, (int) DB::table('shipments')->where('id', $shipment->id)->value('status'));
            $this->assertSame('10.00', $this->stockOf('ZZW501', 'ZZP502'));

            // 手順4 7・2.25・0 で確定（完了の文は付かない）
            $browser->type($l1, '7')->type($l2, '2.25')->type($l3, '0');
            $this->setDate($browser, '#shipment-date', now()->format('Y-m-d'));
            $browser->press('出荷確定')->acceptDialog()->waitForText('出荷 '.$shipment->shipment_no.' を確定しました。')->assertDontSee('が完了しました。');
            $this->assertSame(['7', '2.25', '0'], array_map(fn (array $row) => $row[6], $this->rowsOf($browser, '明細')));

            // 手順5 受注詳細・次の出荷指示の画面
            $browser->visit('/orders/'.$orderId)->waitForText('ステータス履歴');
            $details = $this->rowsOf($browser, '明細');
            $this->assertSame([['3', '0', '7'], ['0.25', '0', '2.25'], ['3', '0', '0']], array_map(fn (array $row) => [$row[6], $row[7], $row[8]], $details));
            $this->assertStringContainsString('受注確定', $this->badgeUnder($browser, '受注番号')['text']);
            $this->assertSame('引当済', $this->badgeUnder($browser, '引当状況')['text']);
            $this->assertSame(['text' => '一部出荷', 'tone' => 'warning'], $this->badgeUnder($browser, '出荷状況'));
            $browser->clickLink('＋ 出荷指示')->waitForText('出荷指示の登録');
            $this->assertSame(['3', '0.25', '3'], array_map(fn (array $row) => $row[5], $this->rowsOf($browser, '明細')));
            $this->assertSame(0, DB::table('inventory_transactions')->where('inventory_id', $this->inventoryId('ZZW501', 'ZZP501', 'ZZL5-NEAR'))->where('transaction_type', 2)->count());
        });
    }

    /** A-12: 受注の進み具合（引当状況・出荷状況）が設計書の例どおりに変わる */
    public function test_a12_progress_follows_design_example(): void
    {
        $this->prepareReceipt('ZZW502', [['ZZP502', '6']]);
        $orderId = $this->insertOrder('ZZSO5A12-1', 'ZZC502', [1, 2], [['ZZP502', '10']], $this->ids['ZZW502']);
        $this->insertOrder('ZZSO5A12-2', 'ZZC502', [1], [['ZZP502', '1']], $this->ids['ZZW502']);
        $cancelId = $this->insertOrder('ZZSO5A12-3', 'ZZC502', [1], [['ZZP502', '1']], $this->ids['ZZW502']);

        $this->browse(function (Browser $browser) use ($orderId, $cancelId) {
            $this->login($browser);

            // キャンセルは画面で行う
            $browser->visit('/orders/'.$cancelId)->press('キャンセル')->acceptDialog()->waitForText('受注をキャンセルしました。');

            // 手順1 在庫引当（6 のうち 6）
            $browser->visit('/orders/'.$orderId)->press('在庫引当')->acceptDialog()->waitForText('引き当て');
            $this->assertProgress($browser, $orderId, ['受注確定', null], ['一部引当', 'warning'], ['未出荷', 'muted'], ['6', '0', '4']);

            // 手順2 出荷指示（6）→ 出荷確定
            $this->confirmShipment($this->instruct('ZZSO5A12-1', 'ZZW502', [[1, null, '6']]));
            $this->assertProgress($browser, $orderId, ['受注確定', null], ['未引当', 'muted'], ['一部出荷', 'warning'], ['0', '6', '4']);

            // 手順3 入庫して在庫引当
            $this->prepareReceipt('ZZW502', [['ZZP502', '4']]);
            $browser->visit('/orders/'.$orderId)->press('在庫引当')->acceptDialog()->waitForText('すべての行を引き当てました。');
            $this->assertProgress($browser, $orderId, ['受注確定', null], ['引当済', 'accent'], ['一部出荷', 'warning'], ['4', '6', '0']);

            // 手順4 出荷指示（4）→ 出荷確定
            $this->confirmShipment($this->instruct('ZZSO5A12-1', 'ZZW502', [[1, null, '4']]));
            $this->assertProgress($browser, $orderId, ['完了', 'teal'], ['—', null], ['出荷済', 'teal'], ['0', '10', '0']);

            // 作成中・キャンセルは「—」
            foreach (['ZZSO5A12-2', 'ZZSO5A12-3'] as $number) {
                $row = $this->listRow($browser, $number);
                $this->assertSame(['—', '—'], [$row[7], $row[8]], $number);
                $browser->visit('/orders/'.$this->orderId($number))->waitForText('ステータス履歴');
                $this->assertSame(['—', '—'], [$this->badgeUnder($browser, '引当状況')['text'], $this->badgeUnder($browser, '出荷状況')['text']]);
                $this->searchProgressList($browser);
            }
        });
    }

    /** A-13: 出荷確定の取り消し（完了→受注確定）。返品があると取り消せない */
    public function test_a13_cancel_confirmation_and_blocked_by_return(): void
    {
        $this->prepareReceipt('ZZW501', [['ZZP502', '10'], ['ZZP501', '10', 'ZZL5-MID', 30]]);
        $orderId = $this->insertOrder('ZZSO5A13-1', 'ZZC501', [1, 2], [['ZZP502', '5'], ['ZZP501', '3']], $this->ids['ZZW501']);
        $this->allocate('ZZSO5A13-1');
        $s1 = $this->instruct('ZZSO5A13-1', 'ZZW501', [[1, null, '5'], [2, 'ZZL5-MID', '3']]);
        $this->confirmShipment($s1, [1 => '5', 2 => '0']);
        $s2 = $this->instruct('ZZSO5A13-1', 'ZZW501', [[2, 'ZZL5-MID', '3']]);
        $this->confirmShipment($s2);
        $r2 = $this->registerReturn($s2->refresh(), [[1, '1', 'good', 'ZZW501']]);

        $this->browse(function (Browser $browser) use ($orderId, $s1, $s2, $r2) {
            $this->login($browser);
            $this->assertSame(5, (int) DB::table('orders')->where('id', $orderId)->value('status'));

            // 手順1 S1 の確定を取り消す
            $browser->visit('/shipments/'.$s1->id)->press('出荷確定を取り消す')
                ->assertDialogOpened('この出荷の確定を取り消します。在庫は出荷前の数に戻り、出荷した数は引当に戻ります（出荷指示済に戻ります）。よろしいですか？')
                ->acceptDialog()->waitForText('出荷 '.$s1->shipment_no.' の確定を取り消しました。出荷指示済に戻っています。');

            // 手順2 S1・受注・在庫
            $browser->assertSee('出荷指示済');
            $rows = $this->rowsOf($browser, '明細');
            $this->assertCount(1, $rows, '確定数0だった行は消える');
            $this->assertSame(['1', '5', '—'], [$rows[0][0], $rows[0][5], $rows[0][6]]);
            $this->assertNull(DB::table('shipments')->where('id', $s1->id)->value('confirmed_by'));
            $browser->visit('/orders/'.$orderId)->waitForText('ステータス履歴');
            $this->assertStringContainsString('受注確定', $this->badgeUnder($browser, '受注番号')['text']);
            $histories = $this->rowsOf($browser, 'ステータス履歴');
            $this->assertSame(['完了', '受注確定'], array_slice($histories[0], 1, 2));
            $this->assertSame('一部出荷', $this->badgeUnder($browser, '出荷状況')['text']);
            $this->assertSame(['5', '5', '0'], array_slice($this->rowsOf($browser, '明細')[0], 6, 3));
            $browser->visit('/inventories/'.$this->inventoryId('ZZW501', 'ZZP502'))->waitForText('入出庫履歴');
            $this->assertSame(['10.00', '5.00'], [$this->stockOf('ZZW501', 'ZZP502'), $this->allocatedOf('ZZW501', 'ZZP502')]);
            $history = $this->historyRows($browser);
            $this->assertCount(1, array_filter($history, fn (string $row) => str_contains($row, '|出庫|+5.00個|') && str_contains($row, '取消')));
            $this->assertCount(1, array_filter($history, fn (string $row) => str_contains($row, '|出荷による引当の消し込み|+5.00個（引当）|') && str_contains($row, '取消')));
            $this->assertCount(2, array_filter($history, fn (string $row) => str_contains($row, '-5.00個') && str_contains($row, '取消済')));

            // 手順3 もう一度確定 → 完了
            $browser->visit('/shipments/'.$s1->id.'/confirmation')->waitFor('#shipment-date')->press('出荷確定')->acceptDialog()
                ->waitForText('受注 ZZSO5A13-1 が完了しました。');
            $this->assertSame(5, (int) DB::table('orders')->where('id', $orderId)->value('status'));

            // 手順4 返品のある S2 は取り消せない
            $browser->visit('/shipments/'.$s2->id)->press('出荷確定を取り消す')->acceptDialog()
                ->waitForText('この出荷には取り消していない返品があるため、確定を取り消せません。先に返品を取り消してください。')
                ->assertSee('出荷済');
            $this->assertContains('出荷確定を取り消す', $this->actionLabels($browser));

            // 手順5 返品を取り消すと取り消せる
            $r2 = ReturnSlip::withoutGlobalScopes()->findOrFail($r2->id);
            app(ReturnRecorder::class)->cancel($r2, $r2->version, $this->adminId);
            $browser->visit('/shipments/'.$s2->id)->press('出荷確定を取り消す')->acceptDialog()
                ->waitForText('出荷 '.$s2->shipment_no.' の確定を取り消しました。出荷指示済に戻っています。');
        });
    }

    /** A-14: 引当のあとに期限が切れたロットは、出荷指示・出荷確定で止まる */
    public function test_a14_expired_lot_stops_instruction_and_confirmation(): void
    {
        $this->prepareReceipt('ZZW501', [['ZZP501', '6', 'ZZL5-NEAR', 5], ['ZZP501', '10', 'ZZL5-MID', 30]]);
        $orderId = $this->insertOrder('ZZSO5A14-1', 'ZZC501', [1, 2], [['ZZP501', '4']], $this->ids['ZZW501']);
        $this->allocate('ZZSO5A14-1');
        $s1 = $this->instruct('ZZSO5A14-1', 'ZZW501', [[1, 'ZZL5-NEAR', '2']]);
        $this->insertOrder('ZZSO5A14-2', 'ZZC501', [1, 2], [['ZZP501', '1']], $this->ids['ZZW501']);
        $this->allocate('ZZSO5A14-2');
        $s0 = $this->instruct('ZZSO5A14-2', 'ZZW501', [[1, 'ZZL5-NEAR', '1']]);
        $this->confirmShipment($s0);

        $this->browse(function (Browser $browser) use ($orderId, $s1, $s0) {
            $this->login($browser);
            $expired = 'ZZ検証ロット商品のロット ZZL5-NEAR は期限切れのため出荷できません。出荷指示を取り消し、引当を解除して引き当て直してください。';
            $near = $this->allocationId('ZZSO5A14-1', 1, 'ZZL5-NEAR');

            // 手順1 ロットの期限を訂正する
            $browser->visit('/lots/'.$this->lotId('ZZL5-NEAR'))->clickLink('期限を訂正する')->waitForText('ロットの期限の訂正');
            $this->setDate($browser, '#expiry_date', now()->subDay()->format('Y-m-d'));
            $browser->press('保存する')->waitForText('ロットの期限を訂正しました。');

            // 手順2 期限切れのバッジ。登録するとその行の赤い文字（F2）。入力は保たれ、出荷は増えない
            $browser->visit('/orders/'.$orderId)->waitForText('引当の内訳');
            $this->assertStringContainsString('期限切れ', $this->rowsOf($browser, '引当の内訳')[0][4]);
            $browser->clickLink('＋ 出荷指示')->waitForText('出荷指示の登録');
            $this->assertStringContainsString('期限切れ', $this->rowsOf($browser, '明細')[0][3]);
            $shipments = DB::table('shipments')->count();
            $browser->press('登録する')->waitForText($expired);
            $this->assertSame(['入力内容を確認してください。'], $this->alertsOf($browser, 'error'));
            $this->assertStringContainsString($expired, implode(' ', $this->rowsOf($browser, '明細')[0]));
            $this->assertSame('2', $browser->value("input[name='lines[{$near}][quantity]']"));
            $this->assertSame($shipments, DB::table('shipments')->count());

            // 手順3 指示数0
            $browser->type("lines[{$near}][quantity]", '0')->press('登録する')->waitForText('指示数を1行以上入れてください。');

            // 手順4 出荷一覧の「期限切れ」・出荷確定は上部の帯で止まる
            $browser->visit('/shipments?reset=1')->waitForText($s1->shipment_no);
            $this->assertStringContainsString('期限切れ', implode(' ', $this->listRow($browser, $s1->shipment_no)));
            $browser->visit('/shipments/'.$s1->id.'/confirmation')->waitFor('#shipment-date');
            $this->assertStringContainsString('期限切れ', implode(' ', $this->rowsOf($browser, '明細')[0]));
            $browser->press('出荷確定')->acceptDialog()->waitForText($expired.' 何も登録していません。');
            $this->assertSame([$expired.' 何も登録していません。'], $this->alertsOf($browser, 'error'));
            $this->assertSame(['2'], $this->confirmInputs($browser, $s1));
            $this->assertSame('5.00', $this->stockOf('ZZW501', 'ZZP501', 'ZZL5-NEAR'));

            // 手順5 出荷指示を取り消し、引当解除 → 在庫引当（期限切れの NEAR は飛ばして MID）→ 出荷指示
            $this->assertSame('ZZL5-NEAR', $this->rowsOfOrder($browser, $orderId)[0][3], '引当は自動では付け替わらない');
            $browser->visit('/shipments/'.$s1->id)->press('出荷指示を取り消す')->acceptDialog()->waitForText('を取り消しました。');
            $browser->press('引当解除')->acceptDialog()->waitForText('引当を外しました');
            $browser->press('在庫引当')->acceptDialog()->waitForText('すべての行を引き当てました。');
            $allocations = $this->rowsOf($browser, '引当の内訳');
            $this->assertSame([['ZZL5-MID', '4']], array_map(fn (array $row) => [$row[3], $row[5]], $allocations));
            $browser->clickLink('＋ 出荷指示')->waitForText('出荷指示の登録')->press('登録する')->waitForText('を登録しました。');

            // 手順6 期限切れのロットでも返品できる
            $browser->visit('/shipments/'.$s0->id)->clickLink('＋ 返品')->waitFor('#return-date');
            $detailId = $s0->details()->value('id');
            $browser->select('reason', '1')->type("lines[{$detailId}][quantity]", '1')->press('登録する')->waitForText('を登録しました。');
            $this->assertMatchesRegularExpression('/返品 RT\d{10} を登録しました。/', implode(' ', $this->alertsOf($browser, 'status')));
            $this->assertSame('6.00', $this->stockOf('ZZW501', 'ZZP501', 'ZZL5-NEAR'));
        });
    }

    // ───────────── 補助 ─────────────

    /**
     * A-8・A-9 の受注：行1 ZZP501 8（ZZW501。NEAR 3＋MID 5 を引当）・行2 ZZP502 5（ZZW502）。
     */
    private function prepareTwoWarehouseOrder(): int
    {
        $this->prepareReceipt('ZZW501', [['ZZP501', '3', 'ZZL5-NEAR', 5], ['ZZP501', '10', 'ZZL5-MID', 30]]);
        $this->prepareReceipt('ZZW502', [['ZZP502', '20']]);
        $orderId = $this->insertOrder('ZZSO5A8-1', 'ZZC501', [1, 2], [['ZZP501', '8'], ['ZZP502', '5', $this->ids['ZZW502']]], $this->ids['ZZW501']);
        $this->allocate('ZZSO5A8-1');

        return $orderId;
    }

    /**
     * 出荷確定の画面の確定数の入力値（出荷明細の行番号の順）。
     *
     * @return array<int, string>
     */
    private function confirmInputs(Browser $browser, Shipment $shipment): array
    {
        return $shipment->details()->orderBy('line_no')->pluck('id')
            ->map(fn ($id) => (string) $browser->value("input[name='lines[{$id}][quantity]']"))->all();
    }

    /**
     * 受注詳細を開いて、引当の内訳の行を返す。
     *
     * @return array<int, array<int, string>>
     */
    private function rowsOfOrder(Browser $browser, int $orderId): array
    {
        $browser->visit('/orders/'.$orderId)->waitForText('ステータス履歴');

        return $this->rowsOf($browser, '引当の内訳');
    }

    /**
     * A-12：受注一覧（『受注番号』ZZSO5A12・キャンセルにもチェック）を検索した状態にする。
     */
    private function searchProgressList(Browser $browser): void
    {
        $browser->visit('/orders?reset=1')->type('order_no', 'ZZSO5A12')->check('status[]', '6')->press('検索')->waitForText('ZZSO5A12-1');
    }

    /**
     * A-12：受注詳細と受注一覧で、ステータス・引当状況・出荷状況・明細（引当数／出荷済数／未引当）を確かめる。
     *
     * @param  array{0: string, 1: string|null}  $status
     * @param  array{0: string, 1: string|null}  $allocation
     * @param  array{0: string, 1: string|null}  $shipment
     * @param  array<int, string>  $quantities
     */
    private function assertProgress(Browser $browser, int $orderId, array $status, array $allocation, array $shipment, array $quantities): void
    {
        $browser->visit('/orders/'.$orderId)->waitForText('ステータス履歴');
        $this->assertStringContainsString($status[0], $this->badgeUnder($browser, '受注番号')['text']);

        if ($status[1] !== null) {
            $this->assertSame($status[1], $this->badgeUnder($browser, '受注番号')['tone']);
        }

        $this->assertSame(['text' => $allocation[0], 'tone' => $allocation[1]], $this->badgeUnder($browser, '引当状況'));
        $this->assertSame(['text' => $shipment[0], 'tone' => $shipment[1]], $this->badgeUnder($browser, '出荷状況'));
        $detail = $this->rowsOf($browser, '明細')[0];
        $this->assertSame($quantities, [$detail[6], $detail[8], $detail[10]]);

        $this->searchProgressList($browser);
        $row = $this->listRow($browser, 'ZZSO5A12-1');
        $this->assertSame([$status[0], $allocation[0], $shipment[0]], [$row[6], $row[7], $row[8]]);
    }
}
