<?php

namespace Tests\Browser;

use App\Models\ReturnSlip;
use App\Models\Shipment;
use App\Services\Fulfillment\ReturnRecorder;
use App\Services\Fulfillment\ShipmentInstructor;
use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use Tests\Browser\Concerns\FulfillmentVerificationData;
use Tests\DuskTestCase;

/**
 * 004b 出荷・在庫引当の Dusk 検証（A群 第10章 画面の型・第11章 権限：A-32〜A-37）。
 *
 * テストケース: docs/spec/004b_shipment_allocation/changes/001_20261124/001_7_dusk_testcase_004b_shipment_allocation.md
 * 各メソッドは A-32〜A-37 と1対1で対応する。検証用データ（コードの帯 5xx）はテストの前後で物理削除する（FulfillmentVerificationData）。
 * F2〜F4（2026-11-29）のあとの動きで書く：出荷指示の数の誤りは行の赤い文字（A-35）、受注一覧の引当状況・出荷状況の絞り込みは
 * バッジが出るステータスだけ（A-34）、受注詳細の案内文は order.update を持つ人だけ（A-36）。
 */
class FulfillmentScreenPermissionTest extends DuskTestCase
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

    // ───────────── 第10章 画面の型 ─────────────

    /** A-32: 出荷一覧の検索・並び・表示・条件の保持・クリア */
    public function test_a32_shipment_list_search_order_and_conditions(): void
    {
        $this->prepareReceipt('ZZW501', [['ZZP502', '10'], ['ZZP501', '2', 'ZZL5-NEAR', 5]]);
        $this->prepareReceipt('ZZW502', [['ZZP502', '5'], ['ZZP503', '5']]);
        [$w1, $w2] = [$this->ids['ZZW501'], $this->ids['ZZW502']];
        $this->insertOrder('ZZSO5A32-1', 'ZZC501', [1, 2], [['ZZP502', '1']], $w1);
        $this->insertOrder('ZZSO5A32-2', 'ZZC501', [1, 2], [['ZZP502', '1']], $w1);
        $this->insertOrder('ZZSO5A32-3', 'ZZC502', [1, 2], [['ZZP502', '1'], ['ZZP503', '1']], $w2);
        $this->insertOrder('ZZSO5A32-4', 'ZZC501', [1, 2], [['ZZP502', '1']], $w1);
        $this->insertOrder('ZZSO5A32-5', 'ZZC501', [1, 2], [['ZZP501', '1']], $w1);
        foreach (['ZZSO5A32-1', 'ZZSO5A32-2', 'ZZSO5A32-3', 'ZZSO5A32-4', 'ZZSO5A32-5'] as $number) {
            $this->allocate($number);
        }
        $s1 = $this->instruct('ZZSO5A32-1', 'ZZW501', [[1, null, '1']], now()->subDays(2)->format('Y-m-d'), $this->ids['addrA']);
        $s2 = $this->instruct('ZZSO5A32-2', 'ZZW501', [[1, null, '1']]);
        $this->confirmShipment($s2);
        $s3 = $this->instruct('ZZSO5A32-3', 'ZZW502', [[1, null, '1'], [2, null, '1']], now()->addDays(3)->format('Y-m-d'));
        $s4 = $this->instruct('ZZSO5A32-4', 'ZZW501', [[1, null, '1']]);
        app(ShipmentInstructor::class)->cancel($s4->refresh(), $s4->version, $this->adminId);
        $s5 = $this->instruct('ZZSO5A32-5', 'ZZW501', [[1, 'ZZL5-NEAR', '1']], now()->addDay()->format('Y-m-d'));
        DB::table('lots')->where('id', $this->lotId('ZZL5-NEAR'))->update(['expiry_date' => now()->subDay()->toDateString()]);

        $this->browse(function (Browser $browser) use ($w2, $s1, $s2, $s3, $s4, $s5) {
            $this->login($browser);
            $search = function (array $fields = []) use ($browser) {
                $browser->visit('/shipments?reset=1')->type('order_no', 'ZZSO5A32');
                foreach ($fields as $apply) {
                    $apply($browser);
                }
                $browser->press('検索')->waitForText('出荷一覧')->pause(200);

                return $this->numbersOnList($browser);
            };

            // 手順1 初期値は出荷指示済。予定日の昇順
            $browser->clickLink('出荷一覧')->waitForText('出荷一覧');
            $this->assertSame([true, false], [$this->isChecked($browser, 'status[]', '1'), $this->isChecked($browser, 'status[]', '2')]);
            $browser->type('order_no', 'ZZSO5A32')->press('検索')->waitForText($s1->shipment_no);
            $this->assertSame([$s1->shipment_no, $s5->shipment_no, $s3->shipment_no], $this->numbersOnList($browser));
            $row1 = $this->listRow($browser, $s1->shipment_no);
            $this->assertSame(['—', 'ZZ検証納品先A'], [$row1[5], $row1[9]]);
            $this->assertTrue($browser->script("return [...document.querySelectorAll('tbody tr')].find((tr) => tr.textContent.includes('{$s1->shipment_no}')).querySelectorAll('td')[4].className.includes('text-[#b45309]');")[0], '遅れは amber');
            $this->assertStringContainsString('期限切れ', $this->listRow($browser, $s5->shipment_no)[3]);
            $row3 = $this->listRow($browser, $s3->shipment_no);
            $this->assertSame(['得意先の住所', 'ZZ検証商品 ほか 1 件'], [$row3[9], $row3[10]]);
            $browser->assertSeeLink('ZZSO5A32-1');

            // 手順2 出荷済にもチェック／全部外す（状態で絞らない）
            $this->assertSame([$s2->shipment_no], array_values(array_diff($search([fn ($b) => $b->check('status[]', '2')]), [$s1->shipment_no, $s5->shipment_no, $s3->shipment_no])));
            $this->assertSame([now()->format('Y/m/d'), '出荷済'], [$this->listRow($browser, $s2->shipment_no)[5], $this->listRow($browser, $s2->shipment_no)[3]]);
            $all = $search([fn ($b) => $b->uncheck('status[]', '1')]);
            sort($all);
            $expected = [$s1->shipment_no, $s2->shipment_no, $s3->shipment_no, $s5->shipment_no];
            sort($expected);
            $this->assertSame($expected, $all);
            $this->assertNotContains($s4->shipment_no, $all);

            // 手順3 条件を1つずつ
            $this->assertSame([$s3->shipment_no], $search([fn ($b) => $b->type('shipment_no', $s3->shipment_no)]));
            $this->assertSame([$s3->shipment_no], $search([fn ($b) => $this->chooseInCombobox($b, 'customer_id', 'ZZC502')]));
            $this->assertSame([$s3->shipment_no], $search([fn ($b) => $b->select('warehouse_id', (string) $w2)]));
            $this->assertSame([$s5->shipment_no, $s3->shipment_no], $search([fn ($b) => $this->setDate($b, '#search-planned-date-from', now()->format('Y-m-d'))]));
            $this->assertSame([$s2->shipment_no], $search([fn ($b) => $b->check('status[]', '2'), fn ($b) => $this->setDate($b, '#search-shipment-date-from', now()->format('Y-m-d'))]));
            $this->assertSame([$s5->shipment_no], $search([fn ($b) => $this->chooseInCombobox($b, 'product_id', 'ZZP501')]));

            // 手順4 倉庫の選択肢（無効を含む通常の倉庫。不良品は出ない）
            $options = $this->optionTexts($browser, 'select[name="warehouse_id"]');
            $this->assertNotEmpty(array_filter($options, fn (string $o) => str_contains($o, 'ZZ検証倉庫_無効')));
            $this->assertEmpty(array_filter($options, fn (string $o) => str_contains($o, 'ZZ検証不良品倉庫')));

            // 手順5 詳細から戻ると保たれる・サイドメニューで初期・クリアは入力だけ
            $search([fn ($b) => $b->select('warehouse_id', (string) $w2)]);
            $this->clickInListRow($browser, $s3->shipment_no, '詳細')->waitForText('出荷番号')->clickLink('← 出荷一覧に戻る')->waitForText('出荷一覧');
            $this->assertSame(['ZZSO5A32', (string) $w2], [$browser->value('input[name="order_no"]'), $browser->value('select[name="warehouse_id"]')]);
            $this->assertSame([$s3->shipment_no], $this->numbersOnList($browser));
            $browser->clickLink('出荷一覧')->waitForText('出荷一覧');
            $this->assertSame(['', ''], [$browser->value('input[name="order_no"]'), $browser->value('select[name="warehouse_id"]')]);
            $this->assertSame([true, false], [$this->isChecked($browser, 'status[]', '1'), $this->isChecked($browser, 'status[]', '2')]);
            $search([fn ($b) => $b->select('warehouse_id', (string) $w2)]);
            $browser->press('クリア')->pause(200);
            $this->assertSame(['', ''], [$browser->value('input[name="order_no"]'), $browser->value('select[name="warehouse_id"]')]);
            $this->assertSame([$s3->shipment_no], $this->numbersOnList($browser), '結果は「検索」を押すまで変わらない');
        });
    }

    /** A-33: 返品一覧の検索と、一括引当の実行履歴・実行の条件の保持 */
    public function test_a33_return_list_and_batch_history_conditions(): void
    {
        $this->prepareReceipt('ZZW501', [['ZZP502', '10']], now()->subDays(3)->format('Y-m-d'));
        $w1 = $this->ids['ZZW501'];
        $this->insertOrder('ZZSO5A33-1', 'ZZC501', [1, 2], [['ZZP502', '2']], $w1);
        $this->insertOrder('ZZSO5A33-2', 'ZZC501', [1, 2], [['ZZP502', '3']], $w1);
        $this->allocate('ZZSO5A33-1');
        $this->allocate('ZZSO5A33-2');
        $first = $this->instruct('ZZSO5A33-1', 'ZZW501', [[1, null, '2']]);
        $this->confirmShipment($first, null, now()->subDays(2)->format('Y-m-d'));
        $second = $this->instruct('ZZSO5A33-2', 'ZZW501', [[1, null, '3']]);
        $this->confirmShipment($second, null, now()->subDays(2)->format('Y-m-d'));
        $r1 = $this->registerReturn($first->refresh(), [[1, '1', 'good', 'ZZW501']], 1, now()->subDay()->format('Y-m-d'));
        $r2 = $this->registerReturn($second->refresh(), [[1, '1', 'defective', 'ZZW503']], 2);
        $r3 = $this->registerReturn($second->refresh(), [[1, '1', 'good', 'ZZW501']], 1);
        $r3 = ReturnSlip::withoutGlobalScopes()->findOrFail($r3->id);
        app(ReturnRecorder::class)->cancel($r3, $r3->version, $this->adminId);
        $manager = $this->ids['zz-sa5-manager@example.com'];
        // 実行履歴の開始日時（確かめるときに計算し直すと、分をまたいだときにずれるため、ここで決めて使い回す）。
        [$l1Started, $l2Started] = [now()->subMinutes(30)->startOfMinute(), now()->subMinutes(20)->startOfMinute()];
        $l1 = DB::table('batch_execution_logs')->insertGetId([
            'company_id' => $this->companyId, 'batch_name' => 'allocation', 'executed_by' => $manager,
            'conditions' => json_encode(['delivery_date_to' => null, 'warehouse_id' => null]),
            'started_at' => $l1Started, 'finished_at' => $l1Started->copy()->addMinute(), 'total_count' => 1, 'success_count' => 0, 'error_count' => 1, 'status' => 2,
            'result_summary' => json_encode(['allocated' => 0, 'partial' => 0, 'none' => 0, 'orders' => [[
                'order_id' => $this->orderId('ZZSO5A33-1'), 'order_no' => 'ZZSO5A33-1', 'customer_name' => 'ZZ検証得意先A', 'delivery_date' => now()->toDateString(),
                'result' => 'error', 'lines' => 0, 'quantity' => '0.00', 'message' => 'ZZ検証のエラー',
            ]]]),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $l2 = DB::table('batch_execution_logs')->insertGetId([
            'company_id' => $this->companyId, 'batch_name' => 'allocation', 'executed_by' => $manager,
            'conditions' => json_encode(['delivery_date_to' => null, 'warehouse_id' => $w1]),
            'started_at' => $l2Started, 'finished_at' => $l2Started->copy()->addMinute(), 'total_count' => 0, 'success_count' => 0, 'error_count' => 0, 'status' => 2,
            'result_summary' => json_encode(['allocated' => 0, 'partial' => 0, 'none' => 0, 'orders' => []]),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->browse(function (Browser $browser) use ($first, $r1, $r2, $r3, $l1, $l2, $w1, $l1Started, $l2Started) {
            $this->login($browser);
            $search = function (array $fields) use ($browser) {
                $browser->visit('/returns?reset=1');
                $this->chooseInCombobox($browser, 'customer_id', 'ZZC501');
                foreach ($fields as $apply) {
                    $apply($browser);
                }
                $browser->press('検索')->waitForText('返品一覧')->pause(200);

                return $this->returnNumbersOnList($browser);
            };

            // 手順1 返品一覧（登録済だけ・返品日の降順）
            $browser->clickLink('返品一覧')->waitForText('返品は、出荷詳細の「＋ 返品」から登録します。')->assertDontSee('＋ 返品を登録');
            $this->assertSame([true, false], [$this->isChecked($browser, 'status[]', '1'), $this->isChecked($browser, 'status[]', '2')]);
            $this->assertSame([$r2->return_no, $r1->return_no], $search([]));
            $row2 = $this->listRow($browser, $r2->return_no);
            $this->assertStringContainsString('不良品あり', $row2[6]);
            $this->assertSame(['破損・不良', '登録済', 'システム管理者'], [$row2[5], $row2[7], $row2[8]]);
            $browser->assertSeeLink($first->shipment_no);

            // 手順2 取消済にもチェック・条件を1つずつ
            $this->assertContains($r3->return_no, $search([fn ($b) => $b->check('status[]', '2')]));
            $this->assertSame('取消済', $this->listRow($browser, $r3->return_no)[7]);
            $this->assertSame([$r1->return_no], $search([fn ($b) => $b->type('return_no', $r1->return_no)]));
            $this->assertSame([$r1->return_no], $search([fn ($b) => $b->type('shipment_no', $first->shipment_no)]));
            $this->assertSame([$r1->return_no], $search([fn ($b) => $this->setDate($b, '#search-return-date-to', now()->subDay()->format('Y-m-d'))]));
            $this->assertSame([$r2->return_no], $search([fn ($b) => $b->select('reason', '2')]));

            // 手順3 詳細から戻ると保たれる・サイドメニューで初期・クリアは入力だけ
            $this->clickInListRow($browser, $r2->return_no, '詳細')->waitForText('返品番号')->clickLink('← 返品一覧に戻る')->waitForText('返品一覧');
            $this->assertSame('2', $browser->value('select[name="reason"]'));
            $this->assertSame([$r2->return_no], $this->returnNumbersOnList($browser));
            $browser->clickLink('返品一覧')->waitForText('返品一覧');
            $this->assertSame('', $browser->value('select[name="reason"]'));
            $search([fn ($b) => $b->select('reason', '2')]);
            $browser->press('クリア')->pause(200);
            $this->assertSame('', $browser->value('select[name="reason"]'));
            $this->assertSame([$r2->return_no], $this->returnNumbersOnList($browser));

            // 手順4 一括引当の実行履歴（営業マネージャー）
            $this->loginAsRole($browser, '営業マネージャー');
            $browser->clickLink('一括引当')->waitForText('実行履歴');
            $history = $this->rowsOf($browser, '実行履歴');
            $this->assertSame([$l2Started->format('Y/m/d H:i'), $l1Started->format('Y/m/d H:i')], [$history[0][1], $history[1][1]]);
            $this->assertSame(['ZZ検証出荷倉庫A', '正常終了'], [$history[0][4], $history[0][9]]);
            $this->assertSame(['すべて', '1', '正常終了'], [$history[1][4], $history[1][7], $history[1][9]]);
            $this->assertTrue($browser->script("return document.querySelectorAll('tbody tr')[1].querySelectorAll('td')[7].className.includes('text-[#b91c1c]');")[0], 'エラー 1 は赤');
            $browser->visit('/allocation-batches/'.$l1)->waitForText('受注ごとの結果');
            $this->assertSame(['エラー', 'ZZ検証のエラー'], [$this->rowsOf($browser, '受注ごとの結果')[0][3], $this->rowsOf($browser, '受注ごとの結果')[0][6]]);
            // 赤い帯「エラーになった受注が…」は実行の直後だけ。実行履歴から開いたときは出ない。
            $browser->assertDontSee('エラーになった受注が');

            // 手順5 実行の条件の保持
            $date = now()->addDays(5)->format('Y-m-d');
            $browser->visit('/allocation-batches?reset=1')->select('warehouse_id', (string) $w1);
            $this->setDate($browser, '#delivery-date-to', $date);
            $browser->press('件数を見る')->waitForText('今の条件の対象');
            $this->clickInListRow($browser, $l2Started->format('Y/m/d H:i'), '詳細')->waitForText('受注ごとの結果')
                ->clickLink('← 一括引当に戻る')->waitForText('実行の条件');
            $this->assertSame([(string) $w1, $date], [$browser->value('#warehouse-id'), $browser->value('#delivery-date-to')]);
            $browser->clickLink('一括引当')->waitForText('実行の条件');
            $this->assertSame(['', ''], [$browser->value('#warehouse-id'), $browser->value('#delivery-date-to')]);
            $this->assertNotNull($l2);
        });
    }

    /** A-34: 受注一覧の引当状況・出荷状況・出荷倉庫の検索と列 */
    public function test_a34_order_list_progress_filters_and_columns(): void
    {
        [$w1, $w2] = [$this->ids['ZZW501'], $this->ids['ZZW502']];
        $this->prepareReceipt('ZZW501', [['ZZP502', '3']]);
        $this->prepareReceipt('ZZW502', [['ZZP502', '4']]);
        $this->insertOrder('ZZSO5A34-1', 'ZZC501', [1, 2], [['ZZP502', '1']], $w1);
        $this->insertOrder('ZZSO5A34-2', 'ZZC501', [1, 2], [['ZZP502', '4']], $w1);
        $this->insertOrder('ZZSO5A34-3', 'ZZC501', [1, 2], [['ZZP502', '4']], $w2);
        $this->insertOrder('ZZSO5A34-4', 'ZZC501', [1, 2], [['ZZP502', '1']], $w1);
        $this->insertOrder('ZZSO5A34-5', 'ZZC501', [1], [['ZZP502', '1']], $w1);
        $this->insertOrder('ZZSO5A34-6', 'ZZC501', [1, 6], [['ZZP502', '1']], $w1);
        $this->allocate('ZZSO5A34-4');
        $this->confirmShipment($this->instruct('ZZSO5A34-4', 'ZZW501', [[1, null, '1']]));
        $this->allocate('ZZSO5A34-2');
        $this->allocate('ZZSO5A34-3');
        $this->confirmShipment($this->instruct('ZZSO5A34-3', 'ZZW502', [[1, null, '2']]));

        $this->browse(function (Browser $browser) use ($w2) {
            $this->login($browser);
            $all = ['ZZSO5A34-1', 'ZZSO5A34-2', 'ZZSO5A34-3', 'ZZSO5A34-4', 'ZZSO5A34-5'];
            $search = function (array $checks) use ($browser) {
                $browser->visit('/orders?reset=1')->type('order_no', 'ZZSO5A34');
                foreach ($checks as $apply) {
                    $apply($browser);
                }
                $browser->press('検索')->waitForText('受注一覧')->pause(200);

                return $this->orderNumbersOnList($browser);
            };

            // 手順1 選択肢と初期値・列
            $browser->visit('/orders?reset=1')->waitForText('受注一覧');
            $this->assertSame(['作成中', '受注確定', '完了', 'キャンセル'], $this->checkboxLabels($browser, 'status[]'));
            $this->assertSame([true, true, true, false], array_map(fn ($v) => $this->isChecked($browser, 'status[]', $v), ['1', '2', '5', '6']));
            $this->assertSame(['未引当', '一部引当', '引当済'], $this->checkboxLabels($browser, 'allocation_status[]'));
            $this->assertSame(['未出荷', '一部出荷', '出荷済'], $this->checkboxLabels($browser, 'shipment_status[]'));
            $this->assertSame([false, false, false], array_map(fn ($v) => $this->isChecked($browser, 'allocation_status[]', $v), ['1', '2', '3']));
            $warehouses = $this->optionTexts($browser, 'select[name="warehouse_id"]');
            $this->assertNotEmpty(array_filter($warehouses, fn (string $o) => str_contains($o, 'ZZ検証不良品倉庫')));
            $this->assertNotEmpty(array_filter($warehouses, fn (string $o) => str_contains($o, 'ZZ検証倉庫_無効')));
            $this->assertSame($all, $search([]));
            $this->assertSame(
                [['未引当', '未出荷'], ['一部引当', '未出荷'], ['引当済', '一部出荷'], ['—', '出荷済'], ['—', '—']],
                array_map(fn (string $no) => array_slice($this->listRow($browser, $no), 7, 2), $all)
            );
            $this->assertTrue($browser->script("return [...document.querySelectorAll('tbody tr')].find((tr) => tr.textContent.includes('ZZSO5A34-4')).querySelectorAll('td')[6].querySelector('span').className.includes('text-[#0d9488]');")[0], '完了は teal');

            // 手順2 条件を1つずつ（F4：引当状況・出荷状況は列にバッジが出る受注だけに当てる）
            $this->assertSame(['ZZSO5A34-2'], $search([fn ($b) => $b->check('allocation_status[]', '2')]));
            $this->assertSame(['ZZSO5A34-1', 'ZZSO5A34-3'], $search([fn ($b) => $b->check('allocation_status[]', '1'), fn ($b) => $b->check('allocation_status[]', '3')]));
            $this->assertSame(['ZZSO5A34-3'], $search([fn ($b) => $b->check('shipment_status[]', '2')]));
            $this->assertSame(['ZZSO5A34-4'], $search([fn ($b) => $b->check('shipment_status[]', '3')]));
            $this->assertSame(['ZZSO5A34-3'], $search([fn ($b) => $b->select('warehouse_id', (string) $w2)]));

            // 手順3 今の値に無いステータス・引当状況
            $browser->visit('/orders?order_no=ZZSO5A34&status[]=3&status[]=4')->waitForText('受注一覧');
            $this->assertSame($all, $this->orderNumbersOnList($browser));
            $browser->visit('/orders?order_no=ZZSO5A34&status[]=3&status[]=6')->waitForText('受注一覧');
            $this->assertSame(['ZZSO5A34-6'], $this->orderNumbersOnList($browser));
            $browser->visit('/orders?order_no=ZZSO5A34&allocation_status[]=9')->waitForText('受注一覧');
            $this->assertSame($all, $this->orderNumbersOnList($browser));

            // 手順4 詳細から戻ると保たれる・サイドメニューで初期
            $search([fn ($b) => $b->check('allocation_status[]', '2')]);
            $this->clickInListRow($browser, 'ZZSO5A34-2', '詳細')->waitForText('ステータス履歴')->clickLink('← 受注一覧に戻る')->waitForText('受注一覧');
            $this->assertTrue($this->isChecked($browser, 'allocation_status[]', '2'));
            $this->assertSame(['ZZSO5A34-2'], $this->orderNumbersOnList($browser));
            $browser->clickLink('受注')->waitForText('受注一覧');
            $this->assertSame(['', false], [$browser->value('input[name="order_no"]'), $this->isChecked($browser, 'allocation_status[]', '2')]);
        });
    }

    /** A-35: 数・日付の入力エラーはブラウザの吹き出しで止まらず、保存のときにサーバーが赤い文字で返す */
    public function test_a35_number_and_date_errors_are_returned_by_server(): void
    {
        $this->prepareReceipt('ZZW501', [['ZZP502', '10'], ['ZZP503', '5']]);
        $orderId = $this->insertOrder('ZZSO5A35-1', 'ZZC501', [1, 2], [['ZZP502', '5'], ['ZZP503', '2']], $this->ids['ZZW501']);
        $this->allocate('ZZSO5A35-1');
        $shipped = $this->instruct('ZZSO5A35-1', 'ZZW501', [[1, null, '2']]);
        $this->confirmShipment($shipped);

        $this->browse(function (Browser $browser) use ($orderId, $shipped) {
            $this->login($browser);
            $line1 = "lines[{$this->allocationId('ZZSO5A35-1', 1)}][quantity]";
            $line2 = "lines[{$this->allocationId('ZZSO5A35-1', 2)}][quantity]";

            // 手順1 入力欄の属性（数は step="any" だけ。required・min が無い）
            foreach (['/orders/'.$orderId.'/shipments/create', '/orders/'.$orderId.'/closing', '/shipments/'.$shipped->id.'/returns/create'] as $url) {
                $browser->visit($url)->waitForText('明細');
                $this->assertNoBrowserValidation($browser, $url);
            }

            // 手順2 出荷指示の登録
            $browser->visit('/orders/'.$orderId.'/shipments/create')->waitForText('出荷指示の登録');
            foreach ([
                ['-1', '指示数は0以上で入力してください。'],
                ['.5', '指示数は0以上の数（小数2桁まで）で入力してください。'],
                ['1.234', '指示数は小数2桁までで入力してください。'],
                ['1.5', '量り売りでない商品は整数で入力してください。'],
            ] as [$value, $message]) {
                $browser->type($line1, $value)->press('登録する')->waitForText($message);
                $this->assertSame($value, $browser->value("input[name='{$line1}']"), $message);
                $this->assertSame(['入力内容を確認してください。'], $this->alertsOf($browser, 'error'), 'F2：上部の帯ではなく行の赤い文字');
            }
            $browser->type($line1, '1');
            $this->setDate($browser, '#planned-shipment-date', '');
            $browser->press('登録する')->waitForText('出荷予定日は必須項目です。');
            $this->assertSame(1, Shipment::withoutGlobalScopes()->where('order_id', $orderId)->count());
            $browser->type($line1, '0')->type($line2, '1.25');
            $this->setDate($browser, '#planned-shipment-date', now()->format('Y-m-d'));
            $browser->press('登録する')->waitForText('を登録しました。');
            $instructed = Shipment::withoutGlobalScopes()->where('order_id', $orderId)->where('status', 1)->firstOrFail();

            // 手順3 出荷確定
            $quantity = "lines[{$instructed->details()->value('id')}][quantity]";
            $browser->visit('/shipments/'.$instructed->id.'/confirmation')->waitFor('#shipment-date');
            $this->assertNoBrowserValidation($browser, 'confirmation');
            foreach ([
                ['-1', '確定数は0以上で入力してください。'],
                ['.5', '確定数は0以上の数（小数2桁まで）で入力してください。'],
                ['1.234', '確定数は小数2桁までで入力してください。'],
            ] as [$value, $message]) {
                $browser->type($quantity, $value)->press('出荷確定')->acceptDialog()->waitForText($message);
                $this->assertSame($value, $browser->value("input[name='{$quantity}']"));
            }
            $browser->type($quantity, '1.25');
            $this->setDate($browser, '#shipment-date', '');
            $browser->press('出荷確定')->acceptDialog()->waitForText('出荷日は必須項目です。');
            $this->assertSame(1, (int) DB::table('shipments')->where('id', $instructed->id)->value('status'));

            // 手順4 返品の登録
            $returnQuantity = "lines[{$shipped->details()->value('id')}][quantity]";
            $open = fn () => $browser->visit('/shipments/'.$shipped->id.'/returns/create')->waitFor('#return-date')->select('reason', '1');
            foreach ([
                ['-1', '返品する数は0以上で入力してください。'],
                ['.5', '返品する数は0以上の数（小数2桁まで）で入力してください。'],
                ['1.234', '返品する数は小数2桁までで入力してください。'],
                ['1e1', '返品する数は小数2桁までで入力してください。'],
                ['0.00', '返品する数を入れてください。'],
            ] as [$value, $message]) {
                $open();
                $browser->type($returnQuantity, $value)->press('登録する')->waitForText($message);
                $this->assertSame($value, $browser->value("input[name='{$returnQuantity}']"), $message);
            }
            $open();
            $browser->script("const i = document.querySelector(\"input[name='{$returnQuantity}']\"); i.type = 'text'; i.value = '+1'; i.dispatchEvent(new Event('input', { bubbles: true }));");
            $browser->press('登録する')->waitForText('返品する数は0以上の数（小数2桁まで）で入力してください。');
            $open();
            $browser->type($returnQuantity, '1');
            $this->setDate($browser, '#return-date', '');
            $browser->press('登録する')->waitForText('返品日は必須項目です。');
            $this->assertSame(0, ReturnSlip::withoutGlobalScopes()->where('shipment_id', $shipped->id)->count());
        });
    }

    // ───────────── 第11章 権限 ─────────────

    /** A-36: ロールごとのサイドメニューとボタン */
    public function test_a36_menus_and_buttons_by_role(): void
    {
        $data = $this->preparePermissionData();
        $guidance = '出荷が始まっているため、作成中へ戻す・キャンセルはできません。残りを出さない場合は打ち切りを使ってください。';
        $expected = [
            // ロール => [出荷メニュー, 引当, 出荷指示, 受注の操作, 一括作成, まとめて確定, 指示済の修正・取消, 出荷確定, 確定の取消・返品, 返品の取消]
            '営業担当' => [['出荷一覧', '出荷指示の一括作成', '返品一覧'], true, true, true, true, false, true, false, false, false],
            '営業マネージャー' => [['出荷一覧', '出荷指示の一括作成', '返品一覧', '一括引当'], true, true, true, true, false, true, false, false, false],
            '倉庫担当' => [['出荷一覧', '返品一覧', '一括引当'], true, false, false, false, true, false, true, true, true],
            '経理担当' => [['出荷一覧', '返品一覧'], false, false, false, false, false, false, false, false, false],
        ];

        $this->browse(function (Browser $browser) use ($data, $guidance, $expected) {
            foreach ($expected as $role => [$menu, $allocate, $instruct, $orderOps, $bulkCreate, $bulkConfirm, $instructOps, $confirm, $shippedOps, $returnCancel]) {
                $this->loginAsRole($browser, $role);

                // サイドメニュー（販売管理のあと、在庫管理の前）
                $groups = $browser->script("return [...document.querySelectorAll('[data-side-menu-group]')].map((g) => g.dataset.sideMenuGroup);")[0];
                $this->assertSame(array_search('販売管理', $groups) + 1, array_search('出荷', $groups), $role);
                $this->assertSame(array_search('出荷', $groups) + 1, array_search('在庫管理', $groups) === false ? array_search('出荷', $groups) + 1 : array_search('在庫管理', $groups), $role);
                $this->assertSame($menu, $browser->script("return [...document.querySelector('[data-side-menu-group=\"出荷\"]').querySelectorAll('a')].map((a) => a.textContent.trim());")[0], $role);

                // 受注詳細（出荷前の受注 O1・出荷が始まった受注 O2）
                $browser->visit('/orders/'.$data['o1'])->waitForText('ステータス履歴');
                $actions = $this->actionLabels($browser);
                $this->assertSame($allocate, in_array('在庫引当', $actions, true) && in_array('引当解除', $actions, true), $role.' 在庫引当・引当解除');
                $this->assertSame($allocate, in_array('解除', array_column($this->rowsOf($browser, '引当の内訳'), 8), true), $role.' 行の解除');
                $this->assertSame($instruct, in_array('＋ 出荷指示', $actions, true), $role.' ＋ 出荷指示');
                $this->assertSame($orderOps, in_array('作成中へ戻す', $actions, true) && in_array('キャンセル', $actions, true), $role.' 作成中へ戻す・キャンセル');
                $browser->visit('/orders/'.$data['o2'])->waitForText('ステータス履歴');
                $this->assertSame($orderOps, in_array('打ち切り', $this->actionLabels($browser), true), $role.' 打ち切り');
                // F3：案内文は受注の更新を持つ人だけ
                $this->assertSame($orderOps, str_contains($browser->driver->getPageSource(), $guidance), $role.' 案内文');

                // 出荷一覧
                $browser->visit('/shipments?reset=1')->waitForText('出荷一覧');
                $this->assertSame($bulkCreate, $this->linkExists($browser, '＋ 出荷指示の一括作成'), $role.' 一括作成');
                $this->assertSame($bulkConfirm, $this->buttonExists($browser, '選んだ出荷を指示どおりに確定'), $role.' まとめて確定');
                $this->assertSame($bulkConfirm, (bool) $browser->script("return document.querySelectorAll('input[name=\"shipment_ids[]\"]').length > 0;")[0], $role.' チェックボックス');

                // 出荷詳細（出荷指示済・出荷済）・返品詳細
                $browser->visit('/shipments/'.$data['instructed'])->waitForText('出荷番号');
                $actions = $this->actionLabels($browser);
                $this->assertSame($instructOps, in_array('修正', $actions, true) && in_array('出荷指示を取り消す', $actions, true), $role.' 修正・取り消し');
                $this->assertSame($confirm, in_array('出荷確定', $actions, true), $role.' 出荷確定');
                $browser->visit('/shipments/'.$data['shipped'])->waitForText('出荷番号');
                $actions = $this->actionLabels($browser);
                $this->assertSame($shippedOps, in_array('出荷確定を取り消す', $actions, true) && in_array('＋ 返品', $actions, true), $role.' 確定の取り消し・返品');
                $browser->visit('/returns/'.$data['return'])->waitForText('返品番号');
                $this->assertSame($returnCancel, in_array('取り消す', $this->actionLabels($browser), true), $role.' 返品の取り消し');

                // 一覧・詳細はどのロールでも開ける
                foreach (['/orders', '/orders/'.$data['o1'], '/shipments', '/shipments/'.$data['instructed'], '/returns', '/returns/'.$data['return']] as $url) {
                    $browser->visit($url)->assertDontSee('アクセス権限がありません');
                }
            }

            // 倉庫担当で在庫引当ができ、営業担当で出荷指示を登録できる
            $this->prepareReceipt('ZZW501', [['ZZP503', '1']]);
            $this->loginAsRole($browser, '倉庫担当');
            $browser->visit('/orders/'.$data['o1'])->press('在庫引当')->acceptDialog()->waitForText('すべての行を引き当てました。');
            $this->loginAsRole($browser, '営業担当');
            $browser->visit('/orders/'.$data['o1'])->clickLink('＋ 出荷指示')->waitForText('出荷指示の登録')->press('登録する')->waitForText('を登録しました。');
        });
    }

    /** A-37: 権限の無い操作の直接送信は 403。ロール編集画面・権限一覧に7つの権限が出る */
    public function test_a37_forbidden_operations_and_permission_screens(): void
    {
        $data = $this->preparePermissionData();

        $this->browse(function (Browser $browser) use ($data) {
            $snapshot = fn () => [
                DB::table('orders')->whereIn('id', [$data['o1'], $data['o2']])->orderBy('id')->get(['status', 'version'])->toArray(),
                DB::table('shipments')->whereIn('id', [$data['instructed'], $data['shipped']])->orderBy('id')->get(['status', 'deleted_at'])->toArray(),
                DB::table('returns')->where('id', $data['return'])->value('status'),
                DB::table('inventory_allocations')->sum('quantity'),
            ];
            $before = $snapshot();
            $forbidden = function (string $url, string $method = 'GET', array $fields = []) use ($browser) {
                if ($method === 'GET') {
                    $browser->visit($url);
                } else {
                    $browser->visit('/orders');
                    $this->submitDirectly($browser, $url, $method, $fields);
                }
                $browser->waitForText('アクセス権限がありません');
            };

            // 手順1 営業担当
            $this->loginAsRole($browser, '営業担当');
            $forbidden('/allocation-batches');
            $forbidden('/shipments/'.$data['instructed'].'/confirmation');
            $forbidden('/shipments/'.$data['shipped'].'/returns/create');
            $forbidden('/shipments/bulk-confirmation', 'POST', ['shipment_date' => now()->format('Y-m-d'), 'shipment_ids[0]' => (string) $data['instructed']]);
            $forbidden('/shipments/'.$data['shipped'].'/confirmation-cancellation', 'POST', ['version' => '1']);
            $forbidden('/returns/'.$data['return'].'/cancel', 'PATCH', ['version' => '1']);

            // 手順2 倉庫担当（出荷指示の取り消しは shipment.instruct）
            $this->loginAsRole($browser, '倉庫担当');
            $forbidden('/shipment-instructions/bulk');
            $forbidden('/orders/'.$data['o1'].'/shipments/create');
            $forbidden('/shipments/'.$data['instructed'].'/edit');
            $forbidden('/orders/'.$data['o2'].'/closing');
            $forbidden('/shipments/'.$data['instructed'], 'DELETE', ['version' => '1']);
            $forbidden('/orders/'.$data['o1'].'/status', 'PATCH', ['status' => '1', 'version' => '1']);

            // 手順3 経理担当
            $this->loginAsRole($browser, '経理担当');
            $forbidden('/orders/'.$data['o1'].'/allocation', 'POST', ['version' => '1']);
            $forbidden('/orders/'.$data['o1'].'/allocation-release', 'POST', ['version' => '1']);
            $forbidden('/allocation-batches');
            $this->assertEquals($before, $snapshot(), '何も変わらない');

            // 手順4 初期管理者：ロール編集画面と権限一覧
            $this->login($browser);
            $roleId = (int) DB::table('roles')->whereNull('company_id')->where('name', '営業担当')->value('id');
            $browser->visit('/roles/'.$roleId.'/edit')->waitForText('在庫引当')
                ->assertSee('引当・引当解除')->assertSee('一括引当')
                ->assertSee('出荷指示（登録・修正・取り消し・一括作成）')->assertSee('出荷確定（確定・まとめて確定・取り消し）')
                ->assertSee('返品')->assertSee('登録・取り消し');
            $browser->visit('/permissions')->waitForText('全49件');
            foreach (['在庫引当・引当解除（受注詳細）', '一括引当の実行・実行履歴の参照', '出荷の参照', '出荷指示の登録・修正・取り消し・一括作成',
                '出荷確定・まとめて確定・確定の取り消し', '返品の参照', '返品の登録・取り消し', '受注の更新・ステータス変更・打ち切り'] as $description) {
                $browser->assertSee($description);
            }
        });
    }

    // ───────────── 補助 ─────────────

    /**
     * A-36・A-37 のデータ：出荷前の受注 O1（引当あり・未引当あり）、出荷が始まった受注 O2（指示していない引当あり）、
     * 出荷指示済の出荷・出荷済の出荷（返品できる数あり）・登録済の返品。
     *
     * @return array{o1: int, o2: int, instructed: int, shipped: int, return: int}
     */
    private function preparePermissionData(): array
    {
        $this->prepareReceipt('ZZW501', [['ZZP502', '10']]);
        $w1 = $this->ids['ZZW501'];
        $o1 = $this->insertOrder('ZZSO5A36-1', 'ZZC501', [1, 2], [['ZZP502', '3'], ['ZZP503', '1']], $w1);
        $o2 = $this->insertOrder('ZZSO5A36-2', 'ZZC501', [1, 2], [['ZZP502', '5']], $w1);
        $this->allocate('ZZSO5A36-1');
        $this->allocate('ZZSO5A36-2');
        $instructed = $this->instruct('ZZSO5A36-2', 'ZZW501', [[1, null, '1']]);
        $shipped = $this->instruct('ZZSO5A36-2', 'ZZW501', [[1, null, '2']]);
        $this->confirmShipment($shipped);
        $return = $this->registerReturn($shipped->refresh(), [[1, '1', 'good', 'ZZW501']]);

        return ['o1' => $o1, 'o2' => $o2, 'instructed' => $instructed->id, 'shipped' => $shipped->id, 'return' => $return->id];
    }

    private function assertNoBrowserValidation(Browser $browser, string $label): void
    {
        $this->assertTrue($browser->script(
            "return [...document.querySelectorAll('input[type=number]')].every((i) => i.getAttribute('step') === 'any' && ! i.hasAttribute('required') && ! i.hasAttribute('min') && ! i.hasAttribute('max'))
                && [...document.querySelectorAll('input[type=date]')].every((i) => ! i.hasAttribute('required'));"
        )[0], $label);
    }

    private function isChecked(Browser $browser, string $name, string $value): bool
    {
        return (bool) $browser->script("return document.querySelector('input[name=\"{$name}\"][value=\"{$value}\"]').checked;")[0];
    }

    /**
     * @return array<int, string>
     */
    private function checkboxLabels(Browser $browser, string $name): array
    {
        return $browser->script("return [...document.querySelectorAll('input[type=\"checkbox\"][name=\"{$name}\"]')].map((i) => i.closest('label').textContent.trim());")[0];
    }

    private function linkExists(Browser $browser, string $text): bool
    {
        return (bool) $browser->script(sprintf("return [...document.querySelectorAll('a')].some((a) => a.textContent.trim() === %s);", json_encode($text)))[0];
    }

    private function buttonExists(Browser $browser, string $text): bool
    {
        return (bool) $browser->script(sprintf("return [...document.querySelectorAll('button')].some((b) => b.textContent.trim() === %s);", json_encode($text)))[0];
    }

    /**
     * 一覧の行の文字から、正規表現に合うセルを上から順に集める。
     *
     * @return array<int, string>
     */
    private function cellsMatching(Browser $browser, string $pattern): array
    {
        return array_values(array_filter(array_map(
            fn (array $row) => collect($row)->first(fn (string $cell) => preg_match($pattern, $cell) === 1),
            $browser->script("return [...document.querySelectorAll('tbody tr')].map((tr) => [...tr.querySelectorAll('td')].map((td) => td.innerText.trim()));")[0]
        )));
    }

    /** @return array<int, string> */
    private function numbersOnList(Browser $browser): array
    {
        return $this->cellsMatching($browser, '/^SH\d{10}$/');
    }

    /** @return array<int, string> */
    private function returnNumbersOnList(Browser $browser): array
    {
        return $this->cellsMatching($browser, '/^RT\d{10}$/');
    }

    /**
     * 受注一覧に出ている受注番号（一覧は新しい順のため、番号の順に並べ直して比べる）。
     *
     * @return array<int, string>
     */
    private function orderNumbersOnList(Browser $browser): array
    {
        $numbers = $this->cellsMatching($browser, '/^ZZSO5A34-\d$/');
        sort($numbers);

        return $numbers;
    }
}
