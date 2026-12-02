<?php

namespace Tests\Browser;

use App\Models\Shipment;
use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use Tests\Browser\Concerns\FulfillmentVerificationData;
use Tests\DuskTestCase;

/**
 * 004b 出荷・在庫引当の Dusk 検証（A群 第4章 まとめて行う処理：A-15〜A-19）。
 *
 * テストケース: docs/spec/004b_shipment_allocation/changes/001_20261124/001_7_dusk_testcase_004b_shipment_allocation.md
 * 各メソッドは A-15〜A-19 と1対1で対応する。検証用データ（コードの帯 5xx）はテストの前後で物理削除する（FulfillmentVerificationData）。
 * 一括引当・まとめて確定・一括作成は会社の全部の受注・出荷が対象になりうるため、必ず検証用の倉庫・受注番号で絞る
 * （倉庫を空にした一括引当は Dusk では行わない：A-18 手順9 は手で確かめる）。
 */
class FulfillmentBulkTest extends DuskTestCase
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

    /** A-15: 出荷指示の一括作成 */
    public function test_a15_bulk_create_instructions(): void
    {
        $this->prepareReceipt('ZZW501', [['ZZP502', '30'], ['ZZP501', '5', 'ZZL5-NEAR', 5]]);
        $this->prepareReceipt('ZZW502', [['ZZP502', '10']]);
        [$w1, $w2] = [$this->ids['ZZW501'], $this->ids['ZZW502']];
        $this->insertOrder('ZZSO5A15-1', 'ZZC501', [1, 2], [['ZZP502', '3'], ['ZZP502', '2', $w2]], $w1, ['delivery_date' => now()->addDays(3)->toDateString()]);
        $this->insertOrder('ZZSO5A15-2', 'ZZC502', [1, 2], [['ZZP502', '4'], ['ZZP501', '2']], $w1, ['delivery_date' => now()->addDay()->toDateString()]);
        $third = $this->insertOrder('ZZSO5A15-3', 'ZZC501', [1, 2], [['ZZP501', '3']], $w1, ['delivery_date' => now()->addDays(10)->toDateString()]);
        $this->insertOrder('ZZSO5A15-4', 'ZZC501', [1, 2], [['ZZP502', '1']], $w1, ['delivery_date' => now()->addDays(20)->toDateString()]);
        $this->insertOrder('ZZSO5A15-5', 'ZZC501', [1], [['ZZP502', '1']], $w1);
        foreach (['ZZSO5A15-1', 'ZZSO5A15-2', 'ZZSO5A15-3', 'ZZSO5A15-4'] as $number) {
            $this->allocate($number);
        }
        $this->instruct('ZZSO5A15-4', 'ZZW501', [[1, null, '1']]);
        DB::table('lots')->where('id', $this->lotId('ZZL5-NEAR'))->update(['expiry_date' => now()->subDay()->toDateString()]);

        $this->browse(function (Browser $browser) use ($w1, $w2, $third) {
            $this->login($browser);

            // 手順1 サイドメニューから開く（倉庫を選ぶまで一覧は出ない）
            $browser->clickLink('出荷指示の一括作成')->waitForText('倉庫を選んでください。')->assertDontSee('対象の受注');

            // 手順2 倉庫 A（納期の早い順。丙・丁・戊は出ない）
            $browser->select('warehouse_id', (string) $w1)->press('検索')->waitForText('対象の受注');
            $this->assertSame([
                ['ZZSO5A15-2', 'ZZ検証得意先B', now()->addDay()->format('Y/m/d'), '得意先の住所', '1行（合計 4） 期限切れのロット 1 行は除く', true],
                ['ZZSO5A15-1', 'ZZ検証得意先A', now()->addDays(3)->format('Y/m/d'), 'ZZ検証納品先A', '1行（合計 3）', true],
            ], $this->bulkRows($browser));
            $this->assertTrue($browser->script("return [...document.querySelectorAll('span')].some((s) => s.textContent.includes('期限切れのロット 1 行は除く') && s.className.includes('text-[#b91c1c]'));")[0]);

            // 手順3 納期・得意先で絞る（空に戻すと2件）
            $this->setDate($browser, 'input[name="delivery_date_to"]', now()->addDays(2)->format('Y-m-d'));
            $browser->press('検索')->waitForText('対象の受注');
            $this->assertSame(['ZZSO5A15-2'], array_column($this->bulkRows($browser), 0));
            $this->setDate($browser, 'input[name="delivery_date_to"]', '');
            $this->chooseInCombobox($browser, 'customer_id', 'ZZC501');
            $browser->press('検索')->waitForText('対象の受注');
            $this->assertSame(['ZZSO5A15-1'], array_column($this->bulkRows($browser), 0));
            $browser->visit('/shipment-instructions/bulk?warehouse_id='.$w1)->waitForText('対象の受注');
            $this->assertSame(['ZZSO5A15-2', 'ZZSO5A15-1'], array_column($this->bulkRows($browser), 0));

            // 手順4 「すべて選ぶ」を外す・付ける。外したまま送ると何も作られない
            $all = 'input[type="checkbox"][x-model="all"]';
            $browser->uncheck($all)->pause(200);
            $this->assertSame([false, false], array_column($this->bulkRows($browser), 5));
            $browser->check($all)->pause(200);
            $this->assertSame([true, true], array_column($this->bulkRows($browser), 5));
            $browser->uncheck($all)->pause(200);
            $shipments = DB::table('shipments')->count();
            $browser->press('選んだ受注の出荷指示を作る')->acceptDialog()->waitForText('出荷指示を作る受注を選んでください。');
            $this->assertSame($shipments, DB::table('shipments')->count());

            // 手順5 作成（件数入りの確認の文）
            $browser->press('選んだ受注の出荷指示を作る')
                ->assertDialogOpened('選んだ 2 件の受注について、ZZ検証出荷倉庫A の出荷指示を作ります。よろしいですか？')
                ->acceptDialog()->waitForText('出荷指示を 2 件作りました（SH')->assertSee('出荷指示を作れる受注がありません。');
            $this->assertMatchesRegularExpression('/^出荷指示を 2 件作りました（SH\d{10} から SH\d{10}）。$/', $this->alertsOf($browser, 'status')[0]);

            // 手順6 出荷一覧（丁の分を含め3件）。乙の出荷は ZZP502 4 の1行だけ。倉庫 B では甲が出る
            $browser->visit('/shipments?reset=1')->type('order_no', 'ZZSO5A15')->press('検索')->waitForText('ZZSO5A15-1');
            $this->assertSame(3, Shipment::withoutGlobalScopes()->whereIn('order_id', DB::table('orders')->where('order_no', 'like', 'ZZSO5A15%')->pluck('id'))->count());
            $second = Shipment::withoutGlobalScopes()->where('order_id', $this->orderId('ZZSO5A15-2'))->firstOrFail();
            $this->assertSame([['ZZ検証商品', '4.00']], $second->details()->with('orderDetail')->get()->map(fn ($d) => [$d->orderDetail->product_name, (string) $d->instructed_quantity])->all());
            $browser->visit('/shipment-instructions/bulk?warehouse_id='.$w2)->waitForText('対象の受注');
            $this->assertSame([['ZZSO5A15-1', '1行（合計 2）']], array_map(fn (array $row) => [$row[0], $row[4]], $this->bulkRows($browser)));

            // 手順7 期限切れだけの受注・存在しない受注を直接送信
            $browser->visit('/shipment-instructions/bulk?warehouse_id='.$w1)->waitForText('出荷指示を作れる受注がありません。');
            $shipments = DB::table('shipments')->count();
            $this->submitDirectly($browser, '/shipment-instructions/bulk', 'POST', [
                'warehouse_id' => (string) $w1, 'planned_shipment_date' => now()->format('Y-m-d'),
                'order_ids[0]' => (string) $third, 'order_ids[1]' => '999999',
            ]);
            $browser->waitForText('作れなかった受注 2 件：');
            $error = implode(' ', $this->alertsOf($browser, 'error'));
            $this->assertStringContainsString('ZZSO5A15-3：指示していない引当がすべて期限切れのロットのため、出荷指示を作れません。', $error);
            $this->assertStringContainsString('ID 999999：受注が見つかりません（削除された可能性があります）。', $error);
            $this->assertSame($shipments, DB::table('shipments')->count());

            // 手順8 一覧へ戻ると条件が保たれ、サイドメニューから開くと初期に戻る
            $browser->visit('/shipments?reset=1')->type('order_no', 'ZZSO5A15-1')->press('検索')->waitForText('ZZSO5A15-1');
            $this->clickInListRow($browser, 'ZZSO5A15-1', '詳細')->waitForText('出荷番号')->visit('/shipment-instructions/bulk')->waitForText('出荷指示を作れる受注がありません。');
            $this->assertSame((string) $w1, $browser->value('select[name="warehouse_id"]'));
            $browser->clickLink('出荷指示の一括作成')->waitForText('倉庫を選んでください。');
        });
    }

    /** A-16: 出荷指示の一括作成の200件の上限 */
    public function test_a16_bulk_create_limit_of_200(): void
    {
        $this->prepareReceipt('ZZW502', [['ZZP502', '201']]);
        $w2 = $this->ids['ZZW502'];
        for ($i = 1; $i <= 201; $i++) {
            $number = sprintf('ZZSO5A16-%03d', $i);
            $this->insertOrder($number, $i === 201 ? 'ZZC501' : 'ZZC502', [1, 2], [['ZZP502', '1']], $w2,
                ['delivery_date' => now()->addDays($i === 201 ? 5 : 1)->toDateString()]);
            $this->allocate($number);
        }

        $this->browse(function (Browser $browser) use ($w2) {
            $this->login($browser);

            // 手順1 倉庫 B：200件を超える（先頭の200件・納期の最も遅い 201 は出ない）
            $browser->visit('/shipment-instructions/bulk?reset=1')->select('warehouse_id', (string) $w2)->press('検索')
                ->waitForText('対象が 200 件を超えています。条件を絞ってください（先頭の 200 件を出しています）。');
            $rows = $this->bulkRows($browser);
            $this->assertCount(200, $rows);
            $this->assertNotContains('ZZSO5A16-201', array_column($rows, 0));
            $browser->assertDontSee('次へ');

            // 手順2 得意先 B：ちょうど200件（上の文は出ない）
            $this->chooseInCombobox($browser, 'customer_id', 'ZZC502');
            $browser->press('検索')->waitForText('対象の受注')->assertDontSee('対象が 200 件を超えています。');
            $this->assertCount(200, $this->bulkRows($browser));
            $this->assertSame(0, Shipment::withoutGlobalScopes()->where('warehouse_id', $w2)->count());
        });
    }

    /** A-17: 出荷一覧のまとめて確定 */
    public function test_a17_bulk_confirm_from_shipment_list(): void
    {
        $this->prepareReceipt('ZZW501', [['ZZP502', '20'], ['ZZP501', '2', 'ZZL5-NEAR', 5]]);
        $this->prepareReceipt('ZZW504', [['ZZP502', '5']]);
        $plans = [
            ['ZZSO5A17-1', 'ZZW501', 'ZZP502', '3', '3'],
            ['ZZSO5A17-2', 'ZZW501', 'ZZP502', '5', '2'],
            ['ZZSO5A17-3', 'ZZW501', 'ZZP501', '2', '2'],
            ['ZZSO5A17-4', 'ZZW501', 'ZZP502', '1', '1'],
            ['ZZSO5A17-5', 'ZZW501', 'ZZP502', '1', '1'],
            ['ZZSO5A17-6', 'ZZW504', 'ZZP502', '1', '1'],
        ];
        $shipments = [];
        foreach ($plans as [$number, $warehouse, $product, $quantity, $instruct]) {
            $this->insertOrder($number, 'ZZC501', [1, 2], [[$product, $quantity]], $this->ids[$warehouse]);
            $this->allocate($number);
            $shipments[] = $this->instruct($number, $warehouse, [[1, $product === 'ZZP501' ? 'ZZL5-NEAR' : null, $instruct]]);
        }
        DB::table('lots')->where('id', $this->lotId('ZZL5-NEAR'))->update(['expiry_date' => now()->subDay()->toDateString()]);
        $stocktake = $this->prepareStocktake('ZZW504');

        $this->browse(function (Browser $first, Browser $second) use ($shipments, $stocktake) {
            [$s1, $s2, $s3, $s4, $s5, $s6] = $shipments;
            $this->login($first);
            $this->login($second);

            // 手順1 出荷一覧（予定日 → 出荷番号の順・出荷指示済の行だけにチェックボックス）
            $first->visit('/shipments?reset=1')->type('order_no', 'ZZSO5A17')->press('検索')->waitForText('ZZSO5A17-6')
                ->assertSee('数が指示と違う出荷は、まとめて確定に入れず、出荷詳細から1件ずつ確定してください。');
            $this->assertSame(array_map(fn (Shipment $s) => $s->shipment_no, $shipments), $this->shipmentNumbersOnList($first));
            $this->assertSame(6, count($first->script("return document.querySelectorAll('input[name=\"shipment_ids[]\"]');")[0]));
            $this->assertStringContainsString('期限切れ', implode(' ', $this->listRow($first, $s3->shipment_no)));

            // 手順2 別のタブで S4 を確定し、S5 を取り消す
            $second->visit('/shipments/'.$s4->id.'/confirmation')->waitFor('#shipment-date')->press('出荷確定')->acceptDialog()->waitForText('を確定しました。');
            $second->visit('/shipments/'.$s5->id)->press('出荷指示を取り消す')->acceptDialog()->waitForText('を取り消しました。');

            // 手順3 すべて選んでまとめて確定
            $first->check('thead input[type="checkbox"]')->pause(200)->press('選んだ出荷を指示どおりに確定')
                ->assertDialogOpened('選んだ 6 件の出荷を、指示どおりの数で確定します。在庫が減ります。よろしいですか？')
                ->acceptDialog()->waitForText('2 件を確定しました。完了した受注：ZZSO5A17-1。');
            $this->assertSame('ZZSO5A17', $first->value('input[name="order_no"]'));
            $error = implode(' ', $this->alertsOf($first, 'error'));
            $this->assertStringContainsString('確定できなかった出荷 4 件：', $error);
            $this->assertStringContainsString($s3->shipment_no.'：ZZ検証ロット商品のロット ZZL5-NEAR は期限切れのため出荷できません。', $error);
            $this->assertStringContainsString($s4->shipment_no.'：この出荷はすでに確定しています。', $error);
            $this->assertStringContainsString($s5->shipment_no.'：出荷指示が取り消されています。', $error);
            $this->assertStringContainsString($s6->shipment_no.'：この倉庫は棚卸中のため、在庫を動かせません。（棚卸番号 '.$stocktake->stocktake_no.'）', $error);
            $this->assertSame([2, 2, 1, 2, 1], array_map(fn (Shipment $s) => (int) DB::table('shipments')->where('id', $s->id)->value('status'), [$s1, $s2, $s3, $s4, $s6]));
            $this->assertSame(['3.00', '2.00'], [(string) DB::table('shipment_details')->where('shipment_id', $s1->id)->value('quantity'), (string) DB::table('shipment_details')->where('shipment_id', $s2->id)->value('quantity')]);
            $this->assertSame(2, (int) DB::table('orders')->where('order_no', 'ZZSO5A17-2')->value('shipment_status'));
            $this->assertNotContains($s1->shipment_no, $this->shipmentNumbersOnList($first));
            $this->assertSame(['2.00', '5.00'], [$this->stockOf('ZZW501', 'ZZP501', 'ZZL5-NEAR'), $this->stockOf('ZZW504', 'ZZP502')]);

            // 手順4 何も選ばない・出荷日が明日
            $first->press('選んだ出荷を指示どおりに確定')->acceptDialog()->waitForText('確定する出荷を選んでください。');
            $this->setDate($first, '#bulk-shipment-date', now()->addDay()->format('Y-m-d'));
            $first->check('shipment_ids[]', (string) $s3->id)->press('選んだ出荷を指示どおりに確定')->acceptDialog()
                ->waitForText('出荷日は今日以前の日付にしてください。');
            $this->assertSame(1, (int) DB::table('shipments')->where('id', $s3->id)->value('status'));

            // 手順5 存在しない出荷を直接送信
            $this->submitDirectly($first, '/shipments/bulk-confirmation', 'POST', ['shipment_date' => now()->format('Y-m-d'), 'shipment_ids[0]' => '999999']);
            $first->waitForText('ID 999999：出荷が見つかりません。');
        });
    }

    /** A-18: 一括引当（条件・件数を見る・納期の順・実行履歴と結果の詳細） */
    public function test_a18_allocation_batch_with_conditions(): void
    {
        $this->prepareReceipt('ZZW501', [['ZZP502', '10']]);
        $this->prepareReceipt('ZZW502', [['ZZP502', '10']]);
        [$w1, $w2] = [$this->ids['ZZW501'], $this->ids['ZZW502']];
        $this->insertOrder('ZZSO5A18-1', 'ZZC501', [1, 2], [['ZZP502', '6'], ['ZZP502', '3', $w2]], $w1, ['delivery_date' => now()->addDays(2)->toDateString()]);
        $this->insertOrder('ZZSO5A18-2', 'ZZC502', [1, 2], [['ZZP502', '6']], $w1, ['order_date' => now()->subDay()->toDateString(), 'delivery_date' => now()->addDays(2)->toDateString()]);
        $this->insertOrder('ZZSO5A18-3', 'ZZC501', [1, 2], [['ZZP502', '2']], $w1, ['delivery_date' => now()->addDay()->toDateString()]);
        $this->insertOrder('ZZSO5A18-4', 'ZZC501', [1, 2], [['ZZP502', '5']], $w1, ['delivery_date' => now()->addDays(30)->toDateString()]);
        $this->insertOrder('ZZSO5A18-5', 'ZZC501', [1], [['ZZP502', '1']], $w1);

        $this->browse(function (Browser $browser) use ($w1, $w2) {
            $this->loginAsRole($browser, '営業マネージャー');
            $limit = now()->addDays(10);

            // 手順1 サイドメニューから開く
            $browser->clickLink('一括引当')->waitForText('実行の条件')
                ->assertSee('受注確定で未引当の分が残っている受注を、納期の早い順')->assertSee('実行履歴');

            // 手順2 件数を見る（条件は画面に残る）
            $browser->select('warehouse_id', (string) $w1);
            $this->setDate($browser, '#delivery-date-to', $limit->format('Y-m-d'));
            $browser->press('件数を見る')->waitForText('今の条件の対象：受注 3 件・行 3 行');
            $this->assertSame([(string) $w1, $limit->format('Y-m-d')], [$browser->value('#warehouse-id'), $browser->value('#delivery-date-to')]);

            // 手順3 実行
            $browser->press('一括引当を実行')
                ->assertDialogOpened('条件に合う受注を、納期の早い順に引き当てます（受注 3 件）。よろしいですか？')
                ->acceptDialog()->waitForText('一括引当が終わりました：全部引当 2 件・一部引当 1 件・引き当てられなかった 0 件・エラー 0 件。');

            // 手順4 実行結果の詳細（処理した順：丙 → 乙 → 甲）
            $browser->assertSee('ZZ検証営業マネージャー')->assertSee($limit->format('Y-m-d'))->assertSee('ZZ検証出荷倉庫A')
                ->assertSee('3・3・0')->assertSee('全部引当 2・一部引当 1・引き当てられなかった 0')->assertSee('正常終了');
            $results = $this->rowsOf($browser, '受注ごとの結果');
            $this->assertSame([['ZZSO5A18-3', '全部引当'], ['ZZSO5A18-2', '全部引当'], ['ZZSO5A18-1', '一部引当']], array_map(fn (array $row) => [$row[0], $row[3]], $results));
            $this->assertSame('1 行を引き当てました。在庫が足りず、1 行に未引当が残っています（行 1：あと 4個）。', $results[2][6]);
            $browser->clickLink('ZZSO5A18-1')->waitForText('ステータス履歴');
            $this->assertSame('一部引当', $this->badgeUnder($browser, '引当状況')['text']);
            $this->assertSame('0', $this->rowsOf($browser, '明細')[1][6], '行2（倉庫 B）は引き当てていない');

            // 手順5 実行履歴の先頭
            $browser->visit('/allocation-batches')->waitForText('実行履歴');
            $latest = implode(' ', $this->rowsOf($browser, '実行履歴')[0]);
            $this->assertStringContainsString('全部引当 2・一部引当 1・引き当てられなかった 0', $latest);
            $this->assertStringContainsString('正常終了', $latest);

            // 手順6 受注の無い倉庫：対象 0 件。押すと「対象の受注がありません。」（実行履歴は増えない）
            $logs = DB::table('batch_execution_logs')->count();
            $browser->visit('/allocation-batches?reset=1')->select('warehouse_id', (string) $this->ids['ZZW506'])
                ->press('件数を見る')->waitForText('今の条件の対象：受注 0 件・行 0 行')
                ->press('一括引当を実行')->acceptDialog()->waitForText('対象の受注がありません。');
            $this->assertSame((string) $this->ids['ZZW506'], $browser->value('#warehouse-id'));
            $this->assertSame($logs, DB::table('batch_execution_logs')->count());

            // 手順7 倉庫 A・納期なし：甲（残り4）と丁（5）。在庫が無いため引き当てられない
            $browser->select('warehouse_id', (string) $w1);
            $this->setDate($browser, '#delivery-date-to', '');
            $browser->press('件数を見る')->waitForText('今の条件の対象：受注 2 件')
                ->press('一括引当を実行')->acceptDialog()
                ->waitForText('一括引当が終わりました：全部引当 0 件・一部引当 0 件・引き当てられなかった 2 件・エラー 0 件。');
            $results = $this->rowsOf($browser, '受注ごとの結果');
            $this->assertSame([['引き当てられなかった', '在庫が足りず、引き当てられませんでした。'], ['引き当てられなかった', '在庫が足りず、引き当てられませんでした。']],
                array_map(fn (array $row) => [$row[3], $row[6]], $results));

            // 手順8 倉庫 B・納期なし：甲の行2 だけ
            $browser->visit('/allocation-batches?reset=1')->select('warehouse_id', (string) $w2)
                ->press('件数を見る')->waitForText('今の条件の対象：受注 1 件・行 1 行')
                ->press('一括引当を実行')->acceptDialog()->waitForText('全部引当 1 件');
            $this->assertSame(['2.00', '3.00'], [$this->lineQuantities('ZZSO5A18-1', 1)['allocated'], $this->lineQuantities('ZZSO5A18-1', 2)['allocated']]);
        });
    }

    /** A-19: 一括引当の多重起動の防止 */
    public function test_a19_allocation_batch_prevents_double_run(): void
    {
        $this->prepareReceipt('ZZW501', [['ZZP502', '5']]);
        $w1 = $this->ids['ZZW501'];
        $this->insertOrder('ZZSO5A19-1', 'ZZC501', [1, 2], [['ZZP502', '2']], $w1);
        $started = now()->subMinutes(5)->startOfMinute();
        $l1 = DB::table('batch_execution_logs')->insertGetId([
            'company_id' => $this->companyId, 'batch_name' => 'allocation', 'executed_by' => $this->ids['zz-sa5-manager@example.com'],
            'conditions' => json_encode(['delivery_date_to' => null, 'warehouse_id' => $w1]), 'started_at' => $started,
            'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->browse(function (Browser $browser) use ($w1, $l1, $started) {
            $this->loginAsRole($browser, '営業マネージャー');
            $running = 'ZZ検証営業マネージャー が '.$started->format('Y/m/d H:i').' から実行中です。';

            // 手順1 実行中の帯・実行のボタンが出ない
            $browser->visit('/allocation-batches?reset=1')->waitForText($running)->assertSee('件数を見る')->assertDontSee('一括引当を実行');
            $this->assertSame([$running], $this->alertsOf($browser, 'warning'));
            $row = $this->listRow($browser, $started->format('Y/m/d H:i'));
            $this->assertSame(['—', '実行中'], [$row[2], $row[9]]);

            // 手順2 実行を直接送信 → 拒否
            $logs = DB::table('batch_execution_logs')->count();
            $this->submitDirectly($browser, '/allocation-batches', 'POST', ['warehouse_id' => (string) $w1]);
            $browser->waitForText($running.'終わってから実行してください。');
            $this->assertSame($logs, DB::table('batch_execution_logs')->count());
            $this->assertSame('0.00', $this->lineQuantities('ZZSO5A19-1', 1)['allocated']);

            // 手順3 61分前に書き換えると、帯が出ずボタンが出る
            DB::table('batch_execution_logs')->where('id', $l1)->update(['started_at' => now()->subMinutes(61)]);
            $browser->visit('/allocation-batches?reset=1')->waitForText('実行の条件')->assertSee('一括引当を実行')->assertDontSee('から実行中です。');

            // 手順4 実行できる。L1 は異常終了になる
            $browser->select('warehouse_id', (string) $w1)->press('一括引当を実行')->acceptDialog()->waitForText('全部引当 1 件');
            $this->assertSame([3, true], [(int) DB::table('batch_execution_logs')->where('id', $l1)->value('status'), DB::table('batch_execution_logs')->where('id', $l1)->value('finished_at') !== null]);

            // 手順5 L1 の詳細のエラーの内容
            $browser->visit('/allocation-batches/'.$l1)->waitForText('エラーの内容')->assertSee('終わらないまま60分を過ぎたため、異常終了にしました')->assertSee('異常終了');
        });
    }

    // ───────────── 補助 ─────────────

    /**
     * 一括作成の一覧の行：[受注番号, 得意先, 納期, 届け先, 指示する内容, チェックの有無]。
     *
     * @return array<int, array<int, string|bool>>
     */
    private function bulkRows(Browser $browser): array
    {
        return $browser->script(
            "return [...document.querySelectorAll('tbody tr')].filter((tr) => tr.querySelector('input[name=\"order_ids[]\"]')).map((tr) => {
                const cells = [...tr.querySelectorAll('td')].map((td) => td.innerText.replace(/\\s+/g, ' ').trim());
                return [cells[1], cells[2], cells[3], cells[4], cells[5], tr.querySelector('input[name=\"order_ids[]\"]').checked];
            });"
        )[0];
    }

    /**
     * 出荷一覧に出ている出荷番号（上から順）。
     *
     * @return array<int, string>
     */
    private function shipmentNumbersOnList(Browser $browser): array
    {
        return array_values(array_filter(array_map(
            fn (array $row) => collect($row)->first(fn (string $cell) => preg_match('/^SH\d{10}$/', $cell) === 1),
            $browser->script("return [...document.querySelectorAll('tbody tr')].map((tr) => [...tr.querySelectorAll('td')].map((td) => td.innerText.trim()));")[0]
        )));
    }
}
