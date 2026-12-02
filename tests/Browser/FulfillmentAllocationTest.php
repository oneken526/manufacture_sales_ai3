<?php

namespace Tests\Browser;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use Tests\Browser\Concerns\FulfillmentVerificationData;
use Tests\DuskTestCase;

/**
 * 004b 出荷・在庫引当の Dusk 検証（A群 第1章 在庫引当・第2章 受注の入力と出荷倉庫：A-1〜A-7）。
 *
 * テストケース: docs/spec/004b_shipment_allocation/changes/001_20261124/001_7_dusk_testcase_004b_shipment_allocation.md
 * 各メソッドは A-1〜A-7 と1対1で対応する。検証用データ（コードの帯 5xx）はテストの前後で物理削除する（FulfillmentVerificationData）。
 */
class FulfillmentAllocationTest extends DuskTestCase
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

    // ───────────── 第1章 在庫引当 ─────────────

    /** A-1: 受注詳細の在庫引当で全部引き当てる（期限の近い順・ロットをまたぐ・期限切れと不良品の倉庫は引き当てない） */
    public function test_a1_allocate_all_by_expiry_skipping_expired_and_defective(): void
    {
        $this->prepareReceipt('ZZW501', [['ZZP501', '5', 'ZZL5-EXP', -1], ['ZZP501', '5', 'ZZL5-NEAR', 5], ['ZZP501', '10', 'ZZL5-MID', 30], ['ZZP502', '10']]);
        $this->prepareArrival($this->prepareTransfer('ZZW501', 'ZZW503', [['ZZP501', '2', 'ZZL5-NEAR']]));
        $this->prepareReceipt('ZZW502', [['ZZP502', '50']]);
        $orderId = $this->insertOrder('ZZSO5A1-1', 'ZZC501', [1, 2], [['ZZP501', '8'], ['ZZP502', '4']], $this->ids['ZZW501']);
        $this->insertExtraLine('order_details', 'order_id', $orderId, 2, 3, 'ZZ検証の備考');

        $this->browse(function (Browser $browser) use ($orderId) {
            $this->login($browser);

            // 手順1 受注一覧から受注詳細を開く
            $browser->visit('/orders?reset=1')->type('order_no', 'ZZSO5A1')->press('検索')->waitForText('ZZSO5A1-1')
;
            $this->clickInListRow($browser, 'ZZSO5A1-1', '詳細')->waitForText('ステータス履歴')->assertPathIs('/orders/'.$orderId);
            $this->assertSame('ZZ検証出荷倉庫A', $this->badgeUnder($browser, '出荷倉庫（既定）')['text']);
            $this->assertSame(['text' => '未引当', 'tone' => 'muted'], $this->badgeUnder($browser, '引当状況'));
            $this->assertSame(['text' => '未出荷', 'tone' => 'muted'], $this->badgeUnder($browser, '出荷状況'));
            $details = $this->rowsOf($browser, '明細');
            // 出荷倉庫・受注数・引当数・指示中・出荷済数・打切数・未引当
            $this->assertSame(['ZZ検証出荷倉庫A', '8', '0', '0', '0', '0', '8'], array_slice($details[0], 4, 7));
            $this->assertSame(['—', '', '—', '—', '—', '—', '—'], array_slice($details[1], 4, 7));
            $this->assertSame(['ZZ検証出荷倉庫A', '4', '0', '0', '0', '0', '4'], array_slice($details[2], 4, 7));
            $this->assertTrue($this->unallocatedIsAmber($browser, 0), '未引当が残る行は amber の文字');
            $actions = $this->actionLabels($browser);
            $this->assertContains('在庫引当', $actions);
            $this->assertEmpty(array_intersect(['引当解除', '＋ 出荷指示', '打ち切り'], $actions));
            $this->assertSame([], $this->rowsOf($browser, '引当の内訳'));

            // 手順2 在庫引当
            $browser->press('在庫引当')
                ->assertDialogOpened('この受注の未引当の分を、出荷倉庫の在庫から引き当てます。よろしいですか？')
                ->acceptDialog()->waitForText('すべての行を引き当てました。');
            $this->assertSame(['すべての行を引き当てました。'], $this->alertsOf($browser, 'status'));
            $this->assertSame(['text' => '引当済', 'tone' => 'accent'], $this->badgeUnder($browser, '引当状況'));
            $details = $this->rowsOf($browser, '明細');
            $this->assertSame(['8', '0'], [$details[0][6], $details[0][10]]);
            $this->assertSame(['4', '0'], [$details[2][6], $details[2][10]]);

            // 手順3 引当の内訳（NEAR 3 → MID 5、ロット無し 4。期限切れと不良品の倉庫の行は無い）
            $rows = $this->rowsOf($browser, '引当の内訳');
            $this->assertCount(3, $rows);
            $this->assertSame(['1', 'ZZ検証ロット商品', 'ZZ検証出荷倉庫A', 'ZZL5-NEAR'], array_slice($rows[0], 0, 4));
            $this->assertStringContainsString('期限間近', $rows[0][4]);
            $this->assertSame(['3', '0', '在庫詳細', '解除'], array_slice($rows[0], 5, 4));
            $this->assertSame(['1', 'ZZ検証ロット商品', 'ZZ検証出荷倉庫A', 'ZZL5-MID'], array_slice($rows[1], 0, 4));
            $this->assertSame(['5', '0', '在庫詳細', ''], array_slice($rows[1], 5, 4));
            $this->assertSame(['3', 'ZZ検証商品', 'ZZ検証出荷倉庫A', '—', '—', '4', '0', '在庫詳細', '解除'], $rows[2]);

            $browser->clickLink('ZZL5-NEAR')->waitForText('ZZL5-NEAR')->assertPathIs('/lots/'.$this->lotId('ZZL5-NEAR'))->back();
            $this->clickInRow($browser, '引当の内訳', 1, '在庫詳細')->waitForText('入出庫履歴');
            $midInventory = $this->inventoryId('ZZW501', 'ZZP501', 'ZZL5-MID');
            $browser->assertPathIs('/inventories/'.$midInventory);
            $this->assertStringContainsString('10.00', $this->badgeUnder($browser, '実在庫数')['text']);
            $this->assertStringContainsString('5.00', $this->badgeUnder($browser, '引当残数')['text']);
            $this->assertStringContainsString('5.00', $this->badgeUnder($browser, '有効在庫数')['text']);
            $history = $this->historyRows($browser);
            $allocationRows = array_values(array_filter($history, fn (string $row) => str_contains($row, '（引当）')));
            $this->assertCount(1, $allocationRows);
            $this->assertStringContainsString('|引当|+5.00袋（引当）|受注ZZSO5A1-1', $allocationRows[0]);
            $browser->assertSeeLink('ZZSO5A1-1');
            $this->assertCount(2, $history, '実在庫を動かす行（入庫）は増えない');

            // 手順4 期限切れ・不良品の倉庫・行の出荷倉庫でない倉庫は引き当てない
            $browser->visit('/inventories?reset=1');
            $this->chooseInCombobox($browser, 'product_id', 'ZZ検証ロット商品');
            $browser->press('検索')->waitForText('ZZL5-EXP');
            $this->assertSame('0.00', $this->allocatedOf('ZZW501', 'ZZP501', 'ZZL5-EXP'));
            $this->assertSame('0.00', $this->allocatedOf('ZZW503', 'ZZP501', 'ZZL5-NEAR'));
            $this->assertSame('0.00', $this->allocatedOf('ZZW502', 'ZZP502'));
            $this->assertSame(0, DB::table('inventory_transactions')->where('inventory_id', $this->inventoryId('ZZW502', 'ZZP502'))->where('transaction_type', 3)->count());
            $browser->visit('/inventories/'.$this->inventoryId('ZZW502', 'ZZP502'))->waitForText('入出庫履歴')->assertDontSee('（引当）');

            // 手順5 受注一覧の列
            $browser->visit('/orders?reset=1')->type('order_no', 'ZZSO5A1')->press('検索')->waitForText('ZZSO5A1-1');
            $row = implode(' | ', $this->listRow($browser, 'ZZSO5A1-1'));
            $this->assertStringContainsString('引当済', $row);
            $this->assertStringContainsString('未出荷', $row);
        });
    }

    /** A-2: 在庫が足りないと足りる分だけ引き当て、在庫が無いと何も変えない */
    public function test_a2_partial_allocation_and_nothing_changes_without_stock(): void
    {
        $this->prepareReceipt('ZZW502', [['ZZP502', '5']]);
        $this->insertOrder('ZZSO5A2-1', 'ZZC502', [1, 2], [['ZZP502', '4'], ['ZZP501', '2'], ['ZZP502', '4']], $this->ids['ZZW502']);
        $this->insertOrder('ZZSO5A2-2', 'ZZC502', [1, 2], [['ZZP501', '3']], $this->ids['ZZW502']);
        $draftId = $this->insertOrder('ZZSO5A2-3', 'ZZC502', [1], [['ZZP502', '1']], $this->ids['ZZW502']);

        $this->browse(function (Browser $first, Browser $second) use ($draftId) {
            $this->login($first);
            $this->login($second);
            $secondId = $this->orderId('ZZSO5A2-2');

            // 手順1・2 在庫が無い受注を2つのタブで引き当てる（version を進めないため、2つ目も競合にならない）
            $first->visit('/orders/'.$secondId)->waitForText('ステータス履歴');
            $second->visit('/orders/'.$secondId)->waitForText('ステータス履歴');
            $versionBefore = (int) DB::table('orders')->where('id', $secondId)->value('version');
            $first->press('在庫引当')->acceptDialog()->waitForText('在庫が足りず、引き当てられませんでした。');
            $this->assertSame(['在庫が足りず、引き当てられませんでした。'], $this->alertsOf($first, 'warning'));
            $this->assertSame([], $this->alertsOf($first, 'error'));
            $this->assertSame(['text' => '未引当', 'tone' => 'muted'], $this->badgeUnder($first, '引当状況'));
            $this->assertSame($versionBefore, (int) DB::table('orders')->where('id', $secondId)->value('version'));
            $second->press('在庫引当')->acceptDialog()->waitForText('在庫が足りず、引き当てられませんでした。');
            $this->assertSame([], $this->alertsOf($second, 'error'));
            $this->assertSame('0.00', $this->lineQuantities('ZZSO5A2-2', 1)['allocated']);

            // 手順3 足りる分だけ（同じ商品の2行は上の行から）
            $first->visit('/orders/'.$this->orderId('ZZSO5A2-1'))->waitForText('ステータス履歴')
                ->press('在庫引当')->acceptDialog()->waitForText('2 行を引き当てました。');
            $warning = $this->alertsOf($first, 'warning');
            $this->assertCount(1, $warning);
            $this->assertStringStartsWith('2 行を引き当てました。在庫が足りず、2 行に未引当が残っています（', $warning[0]);
            $this->assertStringContainsString('行 2：あと 2袋', $warning[0]);
            $this->assertStringContainsString('行 3：あと 3個', $warning[0]);
            // 並びは処理の順（出荷倉庫 → 商品 → 行番号）：ZZP501 の行2 が ZZP502 の行3 より先。
            $this->assertLessThan(strpos($warning[0], '行 3：'), strpos($warning[0], '行 2：'));
            $this->assertSame(['4.00', '0.00', '1.00'], [
                $this->lineQuantities('ZZSO5A2-1', 1)['allocated'], $this->lineQuantities('ZZSO5A2-1', 2)['allocated'], $this->lineQuantities('ZZSO5A2-1', 3)['allocated'],
            ]);
            $this->assertSame(['text' => '一部引当', 'tone' => 'warning'], $this->badgeUnder($first, '引当状況'));
            $details = $this->rowsOf($first, '明細');
            $this->assertSame(['2', '3'], [$details[1][10], $details[2][10]]);
            $this->assertTrue($this->unallocatedIsAmber($first, 1) && $this->unallocatedIsAmber($first, 2));

            // 手順4 入庫して、もう一度
            $this->prepareReceipt('ZZW502', [['ZZP502', '10']]);
            $first->refresh()->waitForText('ステータス履歴')->press('在庫引当')->acceptDialog()
                ->waitForText('1 行を引き当てました。在庫が足りず、1 行に未引当が残っています（行 2：あと 2袋）。');
            $this->assertSame('4.00', $this->lineQuantities('ZZSO5A2-1', 3)['allocated']);
            $line3 = array_values(array_filter($this->rowsOf($first, '引当の内訳'), fn (array $row) => $row[0] === '3'));
            $this->assertCount(1, $line3, '同じ在庫の行に足される');
            $this->assertSame('4', $line3[0][5]);
            $this->assertSame(['text' => '一部引当', 'tone' => 'warning'], $this->badgeUnder($first, '引当状況'));

            // 手順5 作成中の受注へ直接送信
            $first->visit('/orders/'.$draftId)->waitForText('ステータス履歴');
            $this->submitDirectly($first, '/orders/'.$draftId.'/allocation', 'POST', ['version' => (string) DB::table('orders')->where('id', $draftId)->value('version')]);
            $first->waitForText('「作成中」の受注は引き当てられません。 何も登録していません。');
            $this->assertSame(['「作成中」の受注は引き当てられません。 何も登録していません。'], $this->alertsOf($first, 'error'));
            $this->assertSame('0.00', $this->lineQuantities('ZZSO5A2-3', 1)['allocated']);
        });
    }

    /** A-3: 引当解除（ヘッダ・行ごと）。指示済みの分は外せない */
    public function test_a3_release_by_header_and_line_keeps_instructed(): void
    {
        $this->prepareReceipt('ZZW501', [['ZZP501', '3', 'ZZL5-NEAR', 5], ['ZZP501', '10', 'ZZL5-MID', 30], ['ZZP502', '10']]);
        $orderId = $this->insertOrder('ZZSO5A3-1', 'ZZC501', [1, 2], [['ZZP501', '6'], ['ZZP502', '4'], ['ZZP502', '2']], $this->ids['ZZW501']);
        $this->insertOrder('ZZSO5A3-2', 'ZZC501', [1, 2], [['ZZP502', '1']], $this->ids['ZZW501']);
        $this->allocate('ZZSO5A3-1');
        $this->instruct('ZZSO5A3-1', 'ZZW501', [[2, null, '2']]);

        $this->browse(function (Browser $browser) use ($orderId) {
            $this->login($browser);

            // 手順1 「解除」の出方（明細の最初の行だけ）
            $browser->visit('/orders/'.$orderId)->waitForText('引当の内訳');
            $rows = $this->rowsOf($browser, '引当の内訳');
            $this->assertSame([['1', 'ZZL5-NEAR', '解除'], ['1', 'ZZL5-MID', ''], ['2', '—', '解除'], ['3', '—', '解除']],
                array_map(fn (array $row) => [$row[0], $row[3], $row[8]], $rows));
            $this->assertSame(['4', '2'], [$rows[2][5], $rows[2][6]]);

            // 手順2 行1 の「解除」
            $this->clickInRow($browser, '引当の内訳', 0, '解除')
                ->assertDialogOpened('行 1（ZZ検証ロット商品）の引当を外します。よろしいですか？')
                ->acceptDialog()->waitForText('引当を外しました（1 行）。');
            $details = $this->rowsOf($browser, '明細');
            $this->assertSame(['0', '6'], [$details[0][6], $details[0][10]]);
            $this->assertTrue($this->unallocatedIsAmber($browser, 0));
            $this->assertSame(['2', '3'], array_map(fn (array $row) => $row[0], $this->rowsOf($browser, '引当の内訳')));
            $this->assertSame('0.00', $this->allocatedOf('ZZW501', 'ZZP501', 'ZZL5-NEAR'));
            foreach (['ZZL5-NEAR', 'ZZL5-MID'] as $lot) {
                $browser->visit('/inventories/'.$this->inventoryId('ZZW501', 'ZZP501', $lot))->waitForText('入出庫履歴');
                $release = array_values(array_filter($this->historyRows($browser), fn (string $row) => str_contains($row, '-3.00袋（引当）')));
                $this->assertCount(1, $release, $lot.' の引当解除の行');
                $this->assertStringContainsString('|引当解除|-3.00袋（引当）|受注ZZSO5A3-1', $release[0]);
            }

            // 手順3 ヘッダの「引当解除」（指示していない分だけ）
            $browser->visit('/orders/'.$orderId)->waitForText('引当の内訳')->press('引当解除')
                ->assertDialogOpened('この受注の引当（出荷指示を出していない分 2 行・合計 4）を外して在庫に戻します。よろしいですか？')
                ->acceptDialog()->waitForText('引当を外しました（2 行）。出荷指示を出している分（2）は外していません。');
            $details = $this->rowsOf($browser, '明細');
            $this->assertSame(['2', '2'], [$details[1][6], $details[1][7]]);
            $this->assertSame('0', $details[2][6]);
            $this->assertSame(['text' => '一部引当', 'tone' => 'warning'], $this->badgeUnder($browser, '引当状況'));

            // 手順4 外せる引当が無い
            $actions = $this->actionLabels($browser);
            $this->assertEmpty(array_intersect(['引当解除', '＋ 出荷指示'], $actions));
            $this->assertSame([''], array_map(fn (array $row) => $row[8], $this->rowsOf($browser, '引当の内訳')));
            $before = DB::table('inventory_allocations')->orderBy('id')->get(['id', 'quantity', 'instructed_quantity'])->toArray();
            $this->submitDirectly($browser, '/orders/'.$orderId.'/allocation-release', 'POST', ['version' => (string) DB::table('orders')->where('id', $orderId)->value('version')]);
            $browser->waitForText('外せる引当がありません。出荷指示を出している分は、出荷指示を取り消してから外してください。 何も登録していません。');
            $this->assertSame(['外せる引当がありません。出荷指示を出している分は、出荷指示を取り消してから外してください。 何も登録していません。'], $this->alertsOf($browser, 'error'));
            $this->assertEquals($before, DB::table('inventory_allocations')->orderBy('id')->get(['id', 'quantity', 'instructed_quantity'])->toArray());

            // 手順5 別の受注の明細を指定
            $this->submitDirectly($browser, '/orders/'.$orderId.'/allocation-release', 'POST', [
                'version' => (string) DB::table('orders')->where('id', $orderId)->value('version'),
                'order_detail_id' => (string) $this->orderDetailId('ZZSO5A3-2', 1),
            ]);
            $browser->waitForText('指定した明細はこの受注のものではありません。 何も登録していません。');
            $this->assertEquals($before, DB::table('inventory_allocations')->orderBy('id')->get(['id', 'quantity', 'instructed_quantity'])->toArray());
        });
    }

    // ───────────── 第2章 受注の入力と出荷倉庫 ─────────────

    /** A-4: 得意先マスタの既定の出荷倉庫 */
    public function test_a4_customer_default_shipping_warehouse(): void
    {
        $this->browse(function (Browser $browser) {
            $this->login($browser);
            $c503 = $this->ids['ZZC503'];

            // 手順1 選択肢（有効な通常の倉庫だけ。空を選べる）
            $browser->visit('/customers/'.$c503.'/edit')->waitFor('#default-warehouse-id');
            $options = $this->optionTexts($browser, '#default-warehouse-id');
            $this->assertContains('ZZW501 ZZ検証出荷倉庫A', $options);
            $this->assertContains('ZZW502 ZZ検証出荷倉庫B', $options);
            $this->assertNotContains('ZZW503 ZZ検証不良品倉庫', $options);
            $this->assertEmpty(array_filter($options, fn (string $o) => str_starts_with($o, 'ZZW507')));
            $this->assertSame('', $browser->script("return document.querySelector('#default-warehouse-id option').value;")[0], '空を選べる');

            // 手順2 選んで保存 → 空に戻して保存
            $browser->select('default_warehouse_id', (string) $this->ids['ZZW501'])->press('保存する')->waitForText('得意先を更新しました。');
            $this->assertStringContainsString('ZZ検証出荷倉庫A', $this->badgeUnder($browser, '既定の出荷倉庫')['text']);
            $browser->visit('/customers/'.$c503.'/edit')->waitFor('#default-warehouse-id');
            $this->setSelectValue($browser, '#default-warehouse-id', '');
            $browser->press('保存する')->waitForText('得意先を更新しました。');
            $this->assertSame('—', $this->badgeUnder($browser, '既定の出荷倉庫')['text']);

            // 手順3 保存済みの無効の倉庫は選択済みで残り、そのまま保存できる
            $browser->visit('/customers/'.$this->ids['ZZC504'].'/edit')->waitFor('#default-warehouse-id');
            $this->assertSame((string) $this->ids['ZZW507'], $browser->value('#default-warehouse-id'));
            $this->assertContains('ZZW507 ZZ検証倉庫_無効（無効）', $this->optionTexts($browser, '#default-warehouse-id'));
            $browser->press('保存する')->waitForText('得意先を更新しました。');
            $this->assertSame($this->ids['ZZW507'], (int) DB::table('customers')->where('id', $this->ids['ZZC504'])->value('default_warehouse_id'));

            // 手順4 不良品の倉庫を直接送信
            $browser->visit('/customers/'.$c503.'/edit')->waitFor('#default-warehouse-id');
            $this->forceSelectValue($browser, '#default-warehouse-id', (string) $this->ids['ZZW503']);
            $browser->press('保存する')->waitForText('選択された既定の出荷倉庫は無効です。');
            $this->assertNull(DB::table('customers')->where('id', $c503)->value('default_warehouse_id'));

            // 変更の履歴に、保存のたびに既定の出荷倉庫の値が残る
            $this->assertSame([$this->ids['ZZW501'], null], DB::table('h_customers')->where('customer_id', $c503)->orderBy('id')->pluck('default_warehouse_id')
                ->map(fn ($id) => $id === null ? null : (int) $id)->all());
            // 内容を変えずに保存したとき（手順3）は、変わった値が無いため履歴は増えない（002 からの動き。テストケースとの差として報告）。
            $this->assertSame(0, DB::table('h_customers')->where('customer_id', $this->ids['ZZC504'])->count());
        });
    }

    /** A-5: 受注の入力で出荷倉庫の初期値が入る */
    public function test_a5_order_form_fills_shipping_warehouse(): void
    {
        $this->browse(function (Browser $browser) {
            $this->login($browser);
            [$a, $b] = [(string) $this->ids['ZZW501'], (string) $this->ids['ZZW502']];
            $row = fn (int $index) => 'select[name="details['.$index.'][warehouse_id]"]';

            // 手順1 得意先を選ぶとヘッダに既定が入る
            $browser->visit('/orders?reset=1')->clickLink('＋ 新規作成')->waitFor('#delivery-date');
            $this->chooseInCombobox($browser, 'customer_id', 'ZZC501');
            $this->acceptDialogIfOpen($browser);
            $this->assertSame($a, $browser->value('#warehouse-id'));

            // 手順2 1行目（出荷倉庫が空だった商品行）に入っている
            $this->assertSame($a, $browser->value($row(0)));
            $this->chooseInCombobox($browser, 'details[0][product_id]', 'ZZP502');

            // 手順3 行を足すとヘッダの値。変えた値はそのまま
            $browser->press('行を追加')->pause(200);
            $this->assertSame($a, $browser->value($row(1)));
            $browser->select('details[1][warehouse_id]', $b)->pause(150);
            $this->assertSame($b, $browser->value($row(1)));

            // 手順4 ヘッダを変えても入っている行は変わらない。空の行にだけ入る
            $browser->select('warehouse_id', $b)->pause(150);
            $this->assertSame([$a, $b], [$browser->value($row(0)), $browser->value($row(1))]);
            $this->setSelectValue($browser, $row(0), '');
            $browser->select('warehouse_id', $a)->pause(150);
            $this->assertSame([$a, $b], [$browser->value($row(0)), $browser->value($row(1))]);

            // 手順5 値引きの行には出荷倉庫が無い。商品に戻すとヘッダの値
            $browser->press('行を追加')->pause(200)->select('details[2][detail_type]', '2')->pause(200);
            $this->assertFalse($browser->script("return document.querySelector('select[name=\"details[2][warehouse_id]\"]').offsetParent !== null;")[0], '値引きの行は欄が出ない');
            $this->assertSame('', $browser->value($row(2)));
            $browser->select('details[2][detail_type]', '1')->pause(200);
            $this->assertSame($a, $browser->value($row(2)));

            // 手順6 既定が無効の得意先はヘッダが空（行は変わらない）。得意先B でヘッダに B
            $this->chooseInCombobox($browser, 'customer_id', 'ZZC504');
            $this->acceptDialogIfOpen($browser);
            $this->assertSame('', $browser->value('#warehouse-id'));
            $this->assertSame([$a, $b, $a], [$browser->value($row(0)), $browser->value($row(1)), $browser->value($row(2))]);
            $this->chooseInCombobox($browser, 'customer_id', 'ZZC502');
            $this->acceptDialogIfOpen($browser);
            $this->assertSame($b, $browser->value('#warehouse-id'));

            // 保存しない
            $this->assertSame(0, DB::table('orders')->whereIn('customer_id', [$this->ids['ZZC501'], $this->ids['ZZC502'], $this->ids['ZZC504']])->count());
        });
    }

    /** A-6: 受注の出荷倉庫の選択肢と保存 */
    public function test_a6_order_shipping_warehouse_options_and_saving(): void
    {
        $this->browse(function (Browser $browser) {
            $this->login($browser);
            [$a, $b] = [(string) $this->ids['ZZW501'], (string) $this->ids['ZZW502']];

            // 手順1 選択肢（不良品・無効は出ない）
            $browser->visit('/orders/create')->waitFor('#delivery-date');
            foreach (['#warehouse-id', 'select[name="details[0][warehouse_id]"]'] as $selector) {
                $options = $this->optionTexts($browser, $selector);
                $this->assertContains('ZZW501 ZZ検証出荷倉庫A', $options, $selector);
                $this->assertContains('ZZW502 ZZ検証出荷倉庫B', $options, $selector);
                $this->assertEmpty(array_filter($options, fn (string $o) => str_starts_with($o, 'ZZW503') || str_starts_with($o, 'ZZW507')), $selector);
            }

            // 手順2 作成中は出荷倉庫が空の行があっても登録できる
            $this->setDate($browser, '#order-date', now()->format('Y-m-d'));
            $this->setDate($browser, '#delivery-date', now()->addDays(7)->format('Y-m-d'));
            $this->chooseInCombobox($browser, 'customer_id', 'ZZC501');
            $this->acceptDialogIfOpen($browser);
            $browser->select('staff_id', (string) $this->staffId);
            $this->chooseProductWithPrice($browser, 0, 'ZZP502', '2');
            $browser->press('行を追加')->pause(200);
            $this->chooseProductWithPrice($browser, 1, 'ZZP502', '1');
            $this->setSelectValue($browser, 'select[name="details[1][warehouse_id]"]', '');
            $this->saveDocument($browser, '受注を登録しました。');

            // 手順3 受注詳細
            $orderId = (int) DB::table('orders')->where('customer_id', $this->ids['ZZC501'])->value('id');
            $details = $this->rowsOf($browser, '明細');
            $this->assertSame(['ZZ検証出荷倉庫A', '—'], [$details[0][4], $details[1][4]]);
            $this->assertSame(['text' => '—', 'tone' => null], $this->badgeUnder($browser, '引当状況'));
            $this->assertSame(['text' => '—', 'tone' => null], $this->badgeUnder($browser, '出荷状況'));

            // 手順4 倉庫マスタで ZZW502 を無効にすると、持っていない受注・新しい受注の選択肢に出ない
            $browser->visit('/warehouses/'.$b.'/edit')->check('is_inactive')->press('保存する')->waitForText('倉庫を更新しました。');
            $browser->visit('/orders/'.$orderId.'/edit')->waitFor('#delivery-date');
            $this->assertEmpty(array_filter($this->optionTexts($browser, 'select[name="details[1][warehouse_id]"]'), fn (string $o) => str_starts_with($o, 'ZZW502')));
            $browser->visit('/orders/create')->waitFor('#delivery-date');
            $this->assertEmpty(array_filter($this->optionTexts($browser, '#warehouse-id'), fn (string $o) => str_starts_with($o, 'ZZW502')));

            // 手順5 有効に戻して B を入れて保存 → 無効にしてから開くと、B が選択済みで残り、そのまま保存できる
            DB::table('warehouses')->where('id', $b)->update(['is_active' => true]);
            $browser->visit('/orders/'.$orderId.'/edit')->waitFor('#delivery-date');
            $browser->select('details[1][warehouse_id]', $b);
            $this->saveDocument($browser, '受注を更新しました。');
            DB::table('warehouses')->where('id', $b)->update(['is_active' => false]);
            $browser->visit('/orders/'.$orderId.'/edit')->waitFor('#delivery-date')->pause(300);
            $this->assertSame($b, $browser->value('select[name="details[1][warehouse_id]"]'));
            $this->assertContains('ZZW502 ZZ検証出荷倉庫B（無効）', $this->optionTexts($browser, 'select[name="details[1][warehouse_id]"]'));
            $this->saveDocument($browser, '受注を更新しました。');
            $this->assertSame((int) $b, (int) DB::table('order_details')->where('order_id', $orderId)->where('line_no', 2)->value('warehouse_id'));

            // 不良品の倉庫を直接送信すると、その行に赤い文字が出て保存されない
            $browser->visit('/orders/'.$orderId.'/edit')->waitFor('#delivery-date')->pause(300);
            $this->forceSelectValue($browser, 'select[name="details[0][warehouse_id]"]', (string) $this->ids['ZZW503']);
            $browser->pause(500)->press('保存する')->waitForText('選択された出荷倉庫は無効です。');
            $this->assertSame((int) $a, (int) DB::table('order_details')->where('order_id', $orderId)->where('line_no', 1)->value('warehouse_id'));
            DB::table('warehouses')->where('id', $b)->update(['is_active' => true]);
        });
    }

    /** A-7: 受注確定のときの出荷倉庫の確認と、見積→受注の変換で出荷倉庫が入る */
    public function test_a7_confirmation_requires_warehouse_and_conversion_fills_it(): void
    {
        $q1 = $this->insertQuotation('ZZQ5A7-1', 'ZZC501', 2, [['ZZP501', '3'], ['ZZP502', '2']]);
        $this->insertExtraLine('quotation_details', 'quotation_id', $q1, 2, 2, 'ZZ検証値引き', '-100');
        $q2 = $this->insertQuotation('ZZQ5A7-2', 'ZZC503', 2, [['ZZP502', '1'], ['ZZP502', '2']]);
        $q3 = $this->insertQuotation('ZZQ5A7-3', 'ZZC504', 2, [['ZZP502', '1']]);

        $this->browse(function (Browser $browser) use ($q1, $q2, $q3) {
            $this->login($browser);
            $a = (string) $this->ids['ZZW501'];

            // 手順1 変換した受注に出荷倉庫が入る
            $first = $this->convert($browser, $q1);
            $this->assertSame('ZZ検証出荷倉庫A', $this->badgeUnder($browser, '出荷倉庫（既定）')['text']);
            $this->assertSame(['ZZ検証出荷倉庫A', '—', 'ZZ検証出荷倉庫A'], array_map(fn (array $row) => $row[4], $this->rowsOf($browser, '明細')));

            // 手順2 受注確定（進み具合を決め直す）
            $browser->press('受注確定')->acceptDialog()->waitForText('受注確定しました。');
            $this->assertSame(2, (int) DB::table('orders')->where('id', $first)->value('status'));
            $this->assertSame(['text' => '未引当', 'tone' => 'muted'], $this->badgeUnder($browser, '引当状況'));
            $this->assertSame(['text' => '未出荷', 'tone' => 'muted'], $this->badgeUnder($browser, '出荷状況'));

            // 手順3 既定の無い得意先：出荷倉庫が空で受注確定できない
            $second = $this->convert($browser, $q2);
            $this->assertSame(['—', '—'], array_map(fn (array $row) => $row[4], $this->rowsOf($browser, '明細')));
            $histories = DB::table('order_status_histories')->where('order_id', $second)->count();
            $browser->press('受注確定')->acceptDialog()
                ->waitForText('出荷倉庫が入っていない行があります（行 1・行 2）。受注を編集して出荷倉庫を選んでください。');
            $this->assertSame(1, (int) DB::table('orders')->where('id', $second)->value('status'));
            $this->assertSame($histories, DB::table('order_status_histories')->where('order_id', $second)->count());

            // 手順4 行1 にだけ入れる
            $browser->visit('/orders/'.$second.'/edit')->waitFor('#delivery-date')->pause(300);
            $browser->select('details[0][warehouse_id]', $a);
            $this->saveDocument($browser, '受注を更新しました。');
            $browser->press('受注確定')->acceptDialog()
                ->waitForText('出荷倉庫が入っていない行があります（行 2）。受注を編集して出荷倉庫を選んでください。');

            // 手順5 行2 にも入れると確定できる
            $browser->visit('/orders/'.$second.'/edit')->waitFor('#delivery-date')->pause(300);
            $browser->select('details[1][warehouse_id]', $a);
            $this->saveDocument($browser, '受注を更新しました。');
            $browser->press('受注確定')->acceptDialog()->waitForText('受注確定しました。');
            $this->assertSame(2, (int) DB::table('orders')->where('id', $second)->value('status'));

            // 手順6 既定の倉庫が無効の得意先：変換しても入らない
            $third = $this->convert($browser, $q3);
            $this->assertSame('—', $this->badgeUnder($browser, '出荷倉庫（既定）')['text']);
            $this->assertNull(DB::table('order_details')->where('order_id', $third)->value('warehouse_id'));
        });
    }

    // ───────────── 補助 ─────────────

    /**
     * 見積詳細から受注へ変換し（納期は本日＋14日）、変換後の受注詳細を開いた状態で受注の ID を返す。
     */
    private function convert(Browser $browser, int $quotationId): int
    {
        $browser->visit('/quotations/'.$quotationId)->clickLink('受注へ変換')->waitFor('#delivery-date');
        $this->setDate($browser, '#delivery-date', now()->addDays(14)->format('Y-m-d'));
        $browser->press('受注を作成する')->acceptDialog()->waitForText('見積から受注を作成しました。');

        return (int) DB::table('orders')->where('quotation_id', $quotationId)->value('id');
    }

    /**
     * 受注詳細の明細の $row 番目の行の「未引当」の数が amber の文字か。
     */
    private function unallocatedIsAmber(Browser $browser, int $row): bool
    {
        return (bool) $browser->script(sprintf(
            "const p = [...document.querySelectorAll('p')].find((el) => el.textContent.trim() === '明細');
             const card = p.closest('div.overflow-hidden');
             return card.querySelectorAll('tbody tr')[%d].querySelectorAll('td')[10].className.includes('text-[#b45309]');",
            $row
        ))[0];
    }
}
