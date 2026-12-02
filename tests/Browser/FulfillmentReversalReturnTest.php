<?php

namespace Tests\Browser;

use App\Models\Order;
use App\Models\ReturnSlip;
use App\Models\Shipment;
use App\Services\Fulfillment\ShipmentInstructor;
use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use Tests\Browser\Concerns\FulfillmentVerificationData;
use Tests\DuskTestCase;

/**
 * 004b 出荷・在庫引当の Dusk 検証（A群 第5章 戻し方・第6章 返品：A-20〜A-25）。
 *
 * テストケース: docs/spec/004b_shipment_allocation/changes/001_20261124/001_7_dusk_testcase_004b_shipment_allocation.md
 * 各メソッドは A-20〜A-25 と1対1で対応する。検証用データ（コードの帯 5xx）はテストの前後で物理削除する（FulfillmentVerificationData）。
 */
class FulfillmentReversalReturnTest extends DuskTestCase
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

    // ───────────── 第5章 戻し方 ─────────────

    /** A-20: 作成中へ戻す・キャンセルで引当が外れる */
    public function test_a20_revert_and_cancel_release_allocations(): void
    {
        $this->prepareReceipt('ZZW501', [['ZZP501', '3', 'ZZL5-NEAR', 5], ['ZZP501', '10', 'ZZL5-MID', 30], ['ZZP502', '10']]);
        $w1 = $this->ids['ZZW501'];
        $first = $this->insertOrder('ZZSO5A20-1', 'ZZC501', [1, 2], [['ZZP501', '5'], ['ZZP502', '4']], $w1);
        $second = $this->insertOrder('ZZSO5A20-2', 'ZZC501', [1, 2], [['ZZP502', '2']], $w1);
        $draft = $this->insertOrder('ZZSO5A20-3', 'ZZC501', [1], [['ZZP502', '1']], $w1);
        $plain = $this->insertOrder('ZZSO5A20-4', 'ZZC501', [1, 2], [['ZZP502', '1']], $w1);
        $this->allocate('ZZSO5A20-1');
        $this->allocate('ZZSO5A20-2');

        $this->browse(function (Browser $browser) use ($first, $second, $draft, $plain) {
            $this->login($browser);

            // 手順1 作成中へ戻す（引当の文つき）
            $browser->visit('/orders/'.$first)->press('作成中へ戻す')
                ->assertDialogOpened('この受注を作成中へ戻します。引当 2 行（合計 9）を外して在庫に戻します。よろしいですか？')
                ->acceptDialog()->waitForText('作成中へ戻しました。引当 2 行（合計 9）を外して在庫に戻しました。');

            // 手順2 受注詳細・在庫詳細。出荷倉庫を変えて受注確定できる
            $this->assertStringContainsString('作成中', $this->badgeUnder($browser, '受注番号')['text']);
            $this->assertSame('—', $this->badgeUnder($browser, '引当状況')['text']);
            $this->assertSame(['0', '0'], array_map(fn (array $row) => $row[6], $this->rowsOf($browser, '明細')));
            $this->assertSame([], $this->rowsOf($browser, '引当の内訳'));
            $this->assertSame(['受注確定', '作成中'], array_slice($this->rowsOf($browser, 'ステータス履歴')[0], 1, 2));
            $this->assertSame('0.00', $this->allocatedOf('ZZW501', 'ZZP501', 'ZZL5-NEAR'));
            $this->assertSame('2.00', $this->allocatedOf('ZZW501', 'ZZP502'), 'ZZSO5A20-2 の引当（2）は残る');
            foreach ([$this->inventoryId('ZZW501', 'ZZP501', 'ZZL5-NEAR'), $this->inventoryId('ZZW501', 'ZZP502')] as $inventoryId) {
                $browser->visit('/inventories/'.$inventoryId)->waitForText('入出庫履歴');
                $this->assertNotEmpty(array_filter($this->historyRows($browser), fn (string $row) => str_contains($row, '|引当解除|') && str_contains($row, '受注ZZSO5A20-1')));
            }
            $browser->visit('/orders/'.$first.'/edit')->waitFor('#delivery-date')->pause(300);
            $browser->select('details[0][warehouse_id]', (string) $this->ids['ZZW502']);
            $this->saveDocument($browser, '受注を更新しました。');
            $browser->press('受注確定')->acceptDialog()->waitForText('受注確定しました。');

            // 手順3 キャンセル（引当の文つき）
            $browser->visit('/orders/'.$second)->press('キャンセル')
                ->assertDialogOpened('この受注をキャンセルします。引当 1 行（合計 2）を外して在庫に戻します。キャンセルは元に戻せません。よろしいですか？')
                ->acceptDialog()->waitForText('受注をキャンセルしました。引当 1 行（合計 2）を外して在庫に戻しました。');
            $this->assertSame('0.00', $this->allocatedOf('ZZW501', 'ZZP502'));

            // 手順4 引当の無い受注は引当の文が付かない
            $browser->visit('/orders/'.$draft)->press('キャンセル')
                ->assertDialogOpened('この受注をキャンセルします。キャンセルは元に戻せません。よろしいですか？')
                ->acceptDialog()->waitForText('受注をキャンセルしました。');
            $this->assertSame(['受注をキャンセルしました。'], $this->alertsOf($browser, 'status'));
            $browser->visit('/orders/'.$plain)->press('作成中へ戻す')
                ->assertDialogOpened('この受注を作成中へ戻します。よろしいですか？')
                ->acceptDialog()->waitForText('作成中へ戻しました。');
            $this->assertSame(['作成中へ戻しました。'], $this->alertsOf($browser, 'status'));
        });
    }

    /** A-21: 出荷が始まったら作成中へ戻す・キャンセルはできない。完了の受注は画面から戻せない */
    public function test_a21_shipment_started_and_completed_orders_cannot_be_reverted(): void
    {
        $this->prepareReceipt('ZZW501', [['ZZP502', '20']]);
        $w1 = $this->ids['ZZW501'];
        $started = $this->insertOrder('ZZSO5A21-1', 'ZZC501', [1, 2], [['ZZP502', '5']], $w1);
        $open = $this->insertOrder('ZZSO5A21-2', 'ZZC501', [1, 2], [['ZZP502', '3']], $w1);
        $completed = $this->insertOrder('ZZSO5A21-3', 'ZZC501', [1, 2], [['ZZP502', '1']], $w1);
        foreach (['ZZSO5A21-1', 'ZZSO5A21-2', 'ZZSO5A21-3'] as $number) {
            $this->allocate($number);
        }
        $s1 = $this->instruct('ZZSO5A21-1', 'ZZW501', [[1, null, '2']]);
        $this->confirmShipment($this->instruct('ZZSO5A21-3', 'ZZW501', [[1, null, '1']]));
        $guidance = '出荷が始まっているため、作成中へ戻す・キャンセルはできません。残りを出さない場合は打ち切りを使ってください。';

        $this->browse(function (Browser $first, Browser $second) use ($started, $open, $completed, $s1, $guidance) {
            $this->login($first);
            $this->login($second);

            // 手順1 出荷指示だけでも「出荷が始まった」
            $first->visit('/orders/'.$started)->waitForText('ステータス履歴')->assertSee($guidance);
            $actions = $this->actionLabels($first);
            $this->assertEmpty(array_intersect(['作成中へ戻す', 'キャンセル'], $actions));
            $this->assertContains('打ち切り', $actions);

            // 手順2 直接送信しても拒否
            foreach (['1', '6'] as $status) {
                $this->submitDirectly($first, '/orders/'.$started.'/status', 'PATCH', ['status' => $status, 'version' => (string) DB::table('orders')->where('id', $started)->value('version')]);
                $first->waitForText($guidance);
                $this->assertSame([$guidance], $this->alertsOf($first, 'error'));
            }
            $this->assertSame([2, '5.00'], [(int) DB::table('orders')->where('id', $started)->value('status'), $this->lineQuantities('ZZSO5A21-1', 1)['allocated']]);

            // 手順3 開いたまま、別のタブで出荷指示を登録 → 最初のタブの「作成中へ戻す」は競合
            $first->visit('/orders/'.$open)->waitForText('ステータス履歴');
            $second->visit('/orders/'.$open)->clickLink('＋ 出荷指示')->waitForText('出荷指示の登録')->press('登録する')->waitForText('を登録しました。');
            $first->press('作成中へ戻す')->acceptDialog()->waitForText(Order::CONFLICT_MESSAGE);
            $this->assertSame([2, '3.00'], [(int) DB::table('orders')->where('id', $open)->value('status'), $this->lineQuantities('ZZSO5A21-2', 1)['allocated']]);

            // 手順4 出荷指示を取り消すと戻せる
            $first->visit('/shipments/'.$s1->id)->press('出荷指示を取り消す')->acceptDialog()->waitForText('を取り消しました。');
            $actions = $this->actionLabels($first);
            $this->assertContains('作成中へ戻す', $actions);
            $this->assertContains('キャンセル', $actions);
            $this->assertNotContains('打ち切り', $actions);

            // 手順5 完了の受注：ボタンが出ない・受注確定への送信は拒否・編集は開けない
            $first->visit('/orders/'.$completed)->waitForText('ステータス履歴');
            $this->assertSame(['一覧に戻る'], $this->actionLabels($first));
            $histories = DB::table('order_status_histories')->where('order_id', $completed)->count();
            $this->submitDirectly($first, '/orders/'.$completed.'/status', 'PATCH', ['status' => '2', 'version' => (string) DB::table('orders')->where('id', $completed)->value('version')]);
            $first->waitForText('この受注は「完了」から「受注確定」へ変更できません。画面を開き直して最新の状態を確認してください。');
            $this->assertSame([5, $histories], [(int) DB::table('orders')->where('id', $completed)->value('status'), DB::table('order_status_histories')->where('order_id', $completed)->count()]);
            $first->visit('/orders/'.$completed.'/edit')->waitForText('「完了」の受注は編集できません。内容を変更するには作成中へ戻してください。')
                ->assertPathIs('/orders/'.$completed);
        });
    }

    /** A-22: 打ち切り */
    public function test_a22_close_remaining_quantities(): void
    {
        $this->prepareReceipt('ZZW501', [['ZZP501', '4', 'ZZL5-NEAR', 5], ['ZZP501', '10', 'ZZL5-FAR', 90], ['ZZP502', '10']]);
        $w1 = $this->ids['ZZW501'];
        $orderId = $this->insertOrder('ZZSO5A22-1', 'ZZC501', [1, 2], [['ZZP501', '10'], ['ZZP502', '6']], $w1);
        $notStarted = $this->insertOrder('ZZSO5A22-2', 'ZZC501', [1, 2], [['ZZP502', '2']], $w1);
        $this->allocate('ZZSO5A22-1');
        $this->allocate('ZZSO5A22-2');
        $this->confirmShipment($this->instruct('ZZSO5A22-1', 'ZZW501', [[2, null, '2']]));
        $s2 = $this->instruct('ZZSO5A22-1', 'ZZW501', [[1, 'ZZL5-NEAR', '1']]);
        $total = (string) DB::table('orders')->where('id', $orderId)->value('total_amount');

        $this->browse(function (Browser $browser) use ($orderId, $notStarted, $s2, $total) {
            $this->login($browser);
            [$d1, $d2] = [$this->orderDetailId('ZZSO5A22-1', 1), $this->orderDetailId('ZZSO5A22-1', 2)];
            $line1 = "lines[{$d1}][quantity]";

            // 手順1 出荷が始まっていない受注
            $browser->visit('/orders/'.$notStarted)->waitForText('ステータス履歴');
            $this->assertNotContains('打ち切り', $this->actionLabels($browser));
            $browser->visit('/orders/'.$notStarted.'/closing')->waitForText('まだ出荷が始まっていない受注は、打ち切りではなくキャンセルしてください。')
                ->assertPathIs('/orders/'.$notStarted);

            // 手順2 打ち切りの画面
            $browser->visit('/orders/'.$orderId)->clickLink('打ち切り')->waitFor('#reason')
                ->assertSee('もう出荷しない数を行ごとに入れます（空の行は打ち切りません）。')->assertSee('受注の金額は変わりません。');
            $this->assertSame([['1', '10', '0', '0', '1', '10', '9'], ['2', '6', '2', '0', '0', '4', '4']], array_map(
                fn (array $row) => [$row[0], $row[2], $row[3], $row[4], $row[5], $row[6], $row[7]], $this->tableRows($browser)));
            $this->assertStringContainsString('*', $browser->text('label[for="reason"]'));

            // 手順3 入力チェック（入力は保たれ、何も登録されない）
            foreach ([
                ['10', 'ZZ検証', '打ち切れる数より多くは入力できません。'],
                ['0', 'ZZ検証', '打ち切る数は0より大きい数で入力してください。'],
                ['.5', 'ZZ検証', '打ち切る数は0より大きい数（小数2桁まで）で入力してください。'],
                ['1.5', 'ZZ検証', '量り売りでない商品は整数で入力してください。'],
                ['', 'ZZ検証', '打ち切る数を入れてください。'],
                ['6', '', '理由は必須項目です。'],
            ] as [$quantity, $reason, $message]) {
                $browser->type($line1, $quantity)->type('reason', $reason)->press('打ち切る')->acceptDialog()->waitForText($message);
                $this->assertSame([$quantity, $reason], [$browser->value("input[name='{$line1}']"), $browser->value('#reason')], $message);
            }
            $this->assertSame(0, DB::table('order_detail_closings')->whereIn('order_detail_id', [$d1, $d2])->count());

            // 手順4 打ち切る
            $browser->type($line1, '6')->type('reason', 'ZZ検証 得意先の都合で残りは不要になった')->press('打ち切る')
                ->assertDialogOpened('入れた数を打ち切ります。打ち切った数は出荷しません（取り消せません）。引当がある場合は外して在庫に戻します。よろしいですか？')
                ->acceptDialog()->waitForText('1 行を打ち切りました。');

            // 手順5 受注詳細（期限の遠いロットから外す）・在庫詳細
            $this->assertSame(['10', '4', '6', '0'], [$this->rowsOf($browser, '明細')[0][5], $this->rowsOf($browser, '明細')[0][6], $this->rowsOf($browser, '明細')[0][9], $this->rowsOf($browser, '明細')[0][10]]);
            $line1Allocations = array_values(array_filter($this->rowsOf($browser, '引当の内訳'), fn (array $row) => $row[0] === '1'));
            $this->assertSame([['ZZL5-NEAR', '4', '1']], array_map(fn (array $row) => [$row[3], $row[5], $row[6]], $line1Allocations));
            $closings = $this->rowsOf($browser, '打ち切りの履歴');
            $this->assertSame(['1', 'ZZ検証ロット商品', '6', 'ZZ検証 得意先の都合で残りは不要になった', 'システム管理者'], array_slice($closings[0], 1, 5));
            $this->assertSame($total, (string) DB::table('orders')->where('id', $orderId)->value('total_amount'));
            $browser->visit('/inventories/'.$this->inventoryId('ZZW501', 'ZZP501', 'ZZL5-FAR'))->waitForText('入出庫履歴');
            $this->assertSame('0.00', $this->allocatedOf('ZZW501', 'ZZP501', 'ZZL5-FAR'));
            $this->assertNotEmpty(array_filter($this->historyRows($browser), fn (string $row) => str_contains($row, '|引当解除|-6.00袋（引当）|受注ZZSO5A22-1')));

            // 手順6 S2 を取り消して「残りすべて」で打ち切る → 完了
            $browser->visit('/shipments/'.$s2->id)->press('出荷指示を取り消す')->acceptDialog()->waitForText('を取り消しました。');
            $browser->visit('/orders/'.$orderId.'/closing')->waitFor('#reason');
            $this->assertSame(['4', '4'], array_map(fn (array $row) => $row[7], $this->tableRows($browser)));
            $browser->script("document.querySelectorAll('button').forEach((b) => { if (b.textContent.trim() === '残りすべて') { b.click(); } });");
            $browser->pause(200);
            $this->assertSame(['4', '4'], [$browser->value("input[name='{$line1}']"), $browser->value("input[name='lines[{$d2}][quantity]']")]);
            $browser->type('reason', 'ZZ検証 残りは不要')->press('打ち切る')->acceptDialog()->waitForText('2 行を打ち切りました。受注が完了しました。');

            // 手順7 完了・打ち切りの履歴3行・打ち切りの画面は開けない
            $this->assertStringContainsString('完了', $this->badgeUnder($browser, '受注番号')['text']);
            $this->assertSame('出荷済', $this->badgeUnder($browser, '出荷状況')['text']);
            $this->assertSame([], $this->rowsOf($browser, '引当の内訳'));
            $this->assertCount(3, $this->rowsOf($browser, '打ち切りの履歴'));
            $browser->visit('/orders/'.$orderId.'/closing')->waitForText('「完了」の受注は打ち切れません。');
        });
    }

    // ───────────── 第6章 返品 ─────────────

    /** A-23: 出荷詳細の「＋ 返品」→ 返品の登録 */
    public function test_a23_register_return_from_shipment(): void
    {
        $shipment = $this->shippedForReturn('ZZSO5A23-1');

        $this->browse(function (Browser $browser) use ($shipment) {
            $this->login($browser);
            [$d1, $d2] = $shipment->details()->orderBy('line_no')->pluck('id')->all();
            [$w1, $w3] = [(string) $this->ids['ZZW501'], (string) $this->ids['ZZW503']];
            $warehouse = fn (int $d) => "select[name='lines[{$d}][warehouse_id]']";

            // 手順1 登録の画面の表示と初期値
            $browser->visit('/shipments/'.$shipment->id)->clickLink('＋ 返品')->waitFor('#return-date')
                ->assertSee($shipment->shipment_no)->assertSee('出荷日 '.now()->format('Y/m/d'))->assertSee('ZZSO5A23-1')->assertSee('ZZ検証得意先A')->assertSee('ZZ検証納品先A');
            $this->assertSame([now()->format('Y-m-d'), ''], [$browser->value('#return-date'), $browser->value('#reason')]);
            $this->assertSame([['4', '0', '4'], ['5', '0', '5']], array_map(fn (array $row) => [$row[3], $row[4], $row[5]], $this->tableRows($browser)));
            $this->assertSame(['', ''], [$browser->value("input[name='lines[{$d1}][quantity]']"), $browser->value("input[name='lines[{$d2}][quantity]']")]);
            $this->assertSame([true, true], [$this->radioChecked($browser, $d1, '1'), $this->radioChecked($browser, $d2, '1')]);
            $this->assertSame([$w1, $w1], [$browser->value($warehouse($d1)), $browser->value($warehouse($d2))]);
            $this->assertNotContains('ZZW503 ZZ検証不良品倉庫', $this->optionTexts($browser, $warehouse($d2)));

            // 手順2 不良品にすると選択肢と値が入れ替わる
            $browser->radio("lines[{$d2}][condition]", '2')->pause(200);
            $this->assertContains('ZZW503 ZZ検証不良品倉庫', $this->optionTexts($browser, $warehouse($d2)));
            $this->assertNotContains('ZZW501 ZZ検証出荷倉庫A', $this->optionTexts($browser, $warehouse($d2)));
            $this->assertSame($w3, $browser->value($warehouse($d2)));
            $this->assertSame('ZZW503 ZZ検証不良品倉庫', $browser->script("const s = document.querySelector(\"{$warehouse($d2)}\"); return s.options[s.selectedIndex].textContent.trim();")[0], '見える倉庫と送る値が一致');
            $browser->radio("lines[{$d2}][condition]", '1')->pause(200);
            $this->assertSame($w1, $browser->value($warehouse($d2)));
            $browser->radio("lines[{$d2}][condition]", '2')->pause(200);
            $this->assertSame($w3, $browser->value($warehouse($d2)));

            // 手順3 「その他」のとき備考のラベルに「 *」
            $required = "return getComputedStyle(document.querySelector('label[for=\"note\"] span')).display !== 'none';";
            $browser->select('reason', '9')->pause(150);
            $this->assertTrue($browser->script($required)[0]);
            $browser->select('reason', '2')->pause(150);
            $this->assertFalse($browser->script($required)[0]);

            // 手順4 登録
            $browser->type("lines[{$d1}][quantity]", '1')->type("lines[{$d2}][quantity]", '2')->press('登録する')->waitForText('を登録しました。');
            $return = ReturnSlip::withoutGlobalScopes()->where('shipment_id', $shipment->id)->firstOrFail();
            $browser->assertPathIs('/returns/'.$return->id)->assertSee('返品 '.$return->return_no.' を登録しました。');

            // 手順5 返品詳細・在庫・ロット詳細
            $this->assertMatchesRegularExpression('/^RT'.now()->format('Ym').'\d{4}$/', $return->return_no);
            $browser->assertSee('登録済')->assertSeeLink($shipment->shipment_no)->assertSeeLink('ZZSO5A23-1')->assertSee('破損・不良')->assertSee('システム管理者（');
            $rows = $this->rowsOf($browser, '明細');
            $this->assertSame(['ZZL5-MID', '良品', 'ZZ検証出荷倉庫A', '1 袋'], [$rows[0][2], $rows[0][4], $rows[0][5], $rows[0][6]]);
            $this->assertSame(['—', '不良品', 'ZZ検証不良品倉庫', '2 個'], [$rows[1][2], $rows[1][4], $rows[1][5], $rows[1][6]]);
            $this->assertSame('7.00', $this->stockOf('ZZW501', 'ZZP501', 'ZZL5-MID'));
            $this->assertSame('2.00', $this->stockOf('ZZW503', 'ZZP502'));
            $browser->visit('/inventories/'.$this->inventoryId('ZZW501', 'ZZP501', 'ZZL5-MID'))->waitForText('入出庫履歴');
            $this->assertNotEmpty(array_filter($this->historyRows($browser), fn (string $row) => str_contains($row, '|返品入庫|+1.00袋|返品'.$return->return_no)));
            $browser->visit('/lots/'.$this->lotId('ZZL5-MID'))->waitForText('出荷先');
            $this->assertSame([now()->format('Y/m/d'), $shipment->shipment_no, 'ZZ検証得意先A', 'ZZ検証納品先A', '4.00 袋', '1.00 袋'], $this->rowsOf($browser, '出荷先')[0]);

            // 手順6 受注は変わらない。受注詳細・出荷詳細に返品のカード
            $orderId = $this->orderId('ZZSO5A23-1');
            $browser->visit('/orders/'.$orderId)->waitForText('ステータス履歴');
            $this->assertStringContainsString('完了', $this->badgeUnder($browser, '受注番号')['text']);
            $this->assertSame(['4', '5'], array_map(fn (array $row) => $row[8], $this->rowsOf($browser, '明細')));
            $this->assertSame([$return->return_no, now()->format('Y/m/d'), $shipment->shipment_no, '登録済', '破損・不良'], $this->rowsOf($browser, '返品')[0]);
            $browser->visit('/shipments/'.$shipment->id)->waitForText('返品');
            $this->assertSame(['1', '2'], array_map(fn (array $row) => $row[7], $this->rowsOf($browser, '明細')));
            $this->assertNotEmpty($this->rowsOf($browser, '返品'));

            // 手順7 残りを返品すると「＋ 返品」が出なくなり、画面も開けない
            $this->registerReturn($shipment, [[1, '3', 'good', 'ZZW501'], [2, '3', 'good', 'ZZW501']]);
            $browser->visit('/shipments/'.$shipment->id)->waitForText('出荷番号');
            $this->assertNotContains('＋ 返品', $this->actionLabels($browser));
            $browser->visit('/shipments/'.$shipment->id.'/returns/create')->waitForText('この出荷には返品できる数が残っていません。')
                ->assertPathIs('/shipments/'.$shipment->id);
        });
    }

    /** A-24: 返品の入力チェック */
    public function test_a24_return_validation(): void
    {
        $shipment = $this->shippedForReturn('ZZSO5A24-1', now()->subDays(2)->format('Y-m-d'));

        $this->browse(function (Browser $browser) use ($shipment) {
            $this->login($browser);
            [$d1, $d2] = $shipment->details()->orderBy('line_no')->pluck('id')->all();
            $q2 = "lines[{$d2}][quantity]";
            $open = function () use ($browser, $shipment) {
                $browser->visit('/shipments/'.$shipment->id.'/returns/create')->waitFor('#return-date')->select('reason', '1');
            };
            $stock = $this->stockOf('ZZW501', 'ZZP502');

            // 手順1 返品する数を入れない（0 は返品しない行として飛ばす）
            $open();
            $browser->press('登録する')->waitForText('返品する数を入れてください。');
            $browser->type("lines[{$d1}][quantity]", '0')->press('登録する')->waitForText('返品する数を入れてください。');

            // 手順2・3 上限・整数
            $open();
            $browser->type($q2, '6')->press('登録する')->waitForText('返品できる数（5）より多くは返品できません。');
            $this->assertSame('6', $browser->value("input[name='{$q2}']"));
            $browser->type($q2, '1.5')->press('登録する')->waitForText('量り売りでない商品は整数で入力してください。');

            // 手順4 良品と倉庫の種類・入れる倉庫が空・良品／不良品を送らない
            $open();
            $browser->type($q2, '2');
            $this->forceSelectValue($browser, "select[name='lines[{$d2}][warehouse_id]']", (string) $this->ids['ZZW503']);
            $browser->press('登録する')->waitForText('良品は通常の倉庫、不良品は不良品の倉庫を選んでください。');
            $open();
            $browser->type($q2, '2')->radio("lines[{$d2}][condition]", '2')->pause(200);
            $this->setSelectValue($browser, "select[name='lines[{$d2}][warehouse_id]']", '');
            $browser->press('登録する')->waitForText('入れる倉庫を選んでください。');
            $this->assertTrue($this->radioChecked($browser, $d2, '2'), '入力した良品／不良品は保たれる');
            $open();
            $browser->type($q2, '2');
            $browser->script("document.querySelectorAll('input[name=\"lines[{$d2}][condition]\"]').forEach((r) => { r.checked = false; r.disabled = true; });");
            $browser->press('登録する')->waitForText('良品か不良品かを選んでください。');

            // 手順5 理由
            $open();
            $browser->type($q2, '2')->select('reason', '')->press('登録する')->waitForText('理由は必須項目です。');
            $browser->select('reason', '9')->type('note', '')->press('登録する')->waitForText('理由が「その他」のときは備考を入れてください。');
            $this->assertSame('9', $browser->value('#reason'));

            // 手順6 返品日
            $open();
            $browser->type($q2, '2');
            $this->setDate($browser, '#return-date', now()->addDay()->format('Y-m-d'));
            $browser->press('登録する')->waitForText('返品日は今日以前の日付にしてください。');
            $this->setDate($browser, '#return-date', now()->subDays(3)->format('Y-m-d'));
            $browser->press('登録する')->waitForText('返品日は元の出荷日以降の日付にしてください。');

            $this->assertSame(0, ReturnSlip::withoutGlobalScopes()->where('shipment_id', $shipment->id)->count());
            $this->assertSame($stock, $this->stockOf('ZZW501', 'ZZP502'));
        });
    }

    /** A-25: 返品の取り消し */
    public function test_a25_cancel_return(): void
    {
        $this->prepareReceipt('ZZW501', [['ZZP502', '8']]);
        $w1 = $this->ids['ZZW501'];
        $this->insertOrder('ZZSO5A25-1', 'ZZC501', [1, 2], [['ZZP502', '5']], $w1);
        $this->allocate('ZZSO5A25-1');
        $shipment = $this->instruct('ZZSO5A25-1', 'ZZW501', [[1, null, '5']]);
        $this->confirmShipment($shipment);
        $r1 = $this->registerReturn($shipment->refresh(), [[1, '3', 'good', 'ZZW501']]);
        $other = $this->insertOrder('ZZSO5A25-2', 'ZZC501', [1, 2], [['ZZP502', '5']], $w1);
        $this->allocate('ZZSO5A25-2');

        $this->browse(function (Browser $browser) use ($shipment, $r1, $other) {
            $this->login($browser);
            $orderStatus = fn () => (int) DB::table('orders')->where('order_no', 'ZZSO5A25-1')->value('status');

            // 手順1 有効在庫がマイナスになるため取り消せない
            $browser->visit('/returns/'.$r1->id)->press('取り消す')
                ->assertDialogOpened('この返品を取り消します。入れた在庫は返品前の数に戻ります。よろしいですか？')
                ->acceptDialog()->waitForText('この返品を取り消すと、ZZ検証商品 の有効在庫がマイナスになるため取り消せません。');
            $this->assertSame(1, (int) DB::table('returns')->where('id', $r1->id)->value('status'));

            // 手順2 別の受注の引当を外すと取り消せる
            $browser->visit('/orders/'.$other)->press('引当解除')->acceptDialog()->waitForText('引当を外しました');
            $browser->visit('/returns/'.$r1->id)->press('取り消す')->acceptDialog()->waitForText('返品 '.$r1->return_no.' を取り消しました。');

            // 手順3 返品詳細・在庫詳細・出荷詳細
            $browser->assertSee('取消済')->assertSee('取り消し');
            $this->assertNotContains('取り消す', $this->actionLabels($browser));
            $this->assertSame('3.00', $this->stockOf('ZZW501', 'ZZP502'));
            $browser->visit('/inventories/'.$this->inventoryId('ZZW501', 'ZZP502'))->waitForText('入出庫履歴');
            $history = $this->historyRows($browser);
            $this->assertCount(1, array_filter($history, fn (string $row) => str_contains($row, '|返品入庫|+3.00個|') && str_contains($row, '取消済')));
            $this->assertCount(1, array_filter($history, fn (string $row) => str_contains($row, '|返品入庫|-3.00個|') && str_contains($row, '取消') && ! str_contains($row, '取消済')));
            $browser->visit('/shipments/'.$shipment->id)->waitForText('出荷番号');
            $this->assertSame(['0'], array_map(fn (array $row) => $row[7], $this->rowsOf($browser, '明細')));
            $this->assertContains('＋ 返品', $this->actionLabels($browser));
            $this->assertSame(5, $orderStatus(), '受注は返品の登録・取り消しで変わらない');

            // 手順4 取り消した返品へ直接送信
            $browser->visit('/returns/'.$r1->id)->waitForText('取消済');
            $this->submitDirectly($browser, '/returns/'.$r1->id.'/cancel', 'PATCH', ['version' => (string) DB::table('returns')->where('id', $r1->id)->value('version')]);
            $browser->waitForText('この返品はすでに取り消されています。');

            // 手順5 出荷確定を取り消せる
            $browser->visit('/shipments/'.$shipment->id)->press('出荷確定を取り消す')->acceptDialog()->waitForText('の確定を取り消しました。');
            $this->assertSame(2, $orderStatus());
        });
    }

    // ───────────── 補助 ─────────────

    /**
     * A-23・A-24 の出荷：ZZW501 に MID 10・ZZP502 10 を入庫し、受注（行1 ZZP501 4・行2 ZZP502 5）を引き当てて全部出荷する。
     */
    private function shippedForReturn(string $orderNo, ?string $shipmentDate = null): Shipment
    {
        $this->prepareReceipt('ZZW501', [['ZZP501', '10', 'ZZL5-MID', 30], ['ZZP502', '10']], $shipmentDate);
        DB::table('customer_delivery_addresses')->where('id', $this->ids['addrA'])->update(['is_default' => true]);
        $this->insertOrder($orderNo, 'ZZC501', [1, 2], [['ZZP501', '4'], ['ZZP502', '5']], $this->ids['ZZW501'], ['delivery_address_id' => $this->ids['addrA']]);
        $this->allocate($orderNo);
        $order = $this->order($orderNo);
        $shipment = app(ShipmentInstructor::class)->create($order, $this->ids['ZZW501'], [
            'planned_shipment_date' => $shipmentDate ?? now()->format('Y-m-d'), 'delivery_address_id' => $this->ids['addrA'], 'note' => null,
            'lines' => collect([[1, 'ZZL5-MID', '4'], [2, null, '5']])->mapWithKeys(fn ($l) => [$this->allocationId($orderNo, $l[0], $l[1]) => ['quantity' => $l[2]]])->all(),
        ], $order->version, $this->adminId);
        $this->confirmShipment($shipment, null, $shipmentDate);

        return $shipment->refresh();
    }

    /**
     * 画面の最初の表の行（見出しの無い入力の表など）。
     *
     * @return array<int, array<int, string>>
     */
    private function tableRows(Browser $browser): array
    {
        return $browser->script("return [...document.querySelector('table').querySelectorAll('tbody tr')].map((tr) => [...tr.querySelectorAll('td')].map((td) => td.innerText.replace(/\\s+/g, ' ').trim()));")[0];
    }

    private function radioChecked(Browser $browser, int $detailId, string $value): bool
    {
        return (bool) $browser->script("return document.querySelector('input[name=\"lines[{$detailId}][condition]\"][value=\"{$value}\"]').checked;")[0];
    }
}
