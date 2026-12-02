<?php

namespace Tests\Browser;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use Tests\Browser\Concerns\FulfillmentVerificationData;
use Tests\DuskTestCase;

/**
 * 004b 出荷・在庫引当の Dusk 検証（B群：修正前から動作が変わっていないことの確認。B-5〜B-10）。
 *
 * テストケース: docs/spec/004b_shipment_allocation/changes/001_20261124/001_7_dusk_testcase_004b_shipment_allocation.md
 * 各メソッドは B-5〜B-10 と1対1で対応する（B-1〜B-4 は QuotationOrderTest、B-11〜B-14 は既存の Dusk 一式）。
 * 検証用データ（コードの帯 5xx）はテストの前後で物理削除する（FulfillmentVerificationData）。B-8 は開発データを参照するだけ。
 */
class FulfillmentRegressionTest extends DuskTestCase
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

    /** B-5: 得意先マスタの登録・編集・削除が従来どおり動く（既定の出荷倉庫を空のまま） */
    public function test_b5_customer_master_unchanged(): void
    {
        $this->browse(function (Browser $browser) {
            $this->login($browser);

            // 登録（既定の出荷倉庫は空のまま）
            $browser->visit('/customers/create')->type('code', 'ZZC591')->type('name', 'ZZ検証得意先_回帰')
                ->select('rounding_method', '2')->type('credit_limit', '50000')->check('is_group_company')
                ->press('保存する')->waitForText('得意先を登録しました。')->assertSee('ZZC591');
            $this->assertSame('—', $this->badgeUnder($browser, '既定の出荷倉庫')['text']);
            $customerId = (int) DB::table('customers')->where('code', 'ZZC591')->value('id');
            $this->assertSame([2, '50000.00', 1, null], [
                (int) DB::table('customers')->where('id', $customerId)->value('rounding_method'), (string) DB::table('customers')->where('id', $customerId)->value('credit_limit'),
                (int) DB::table('customers')->where('id', $customerId)->value('is_group_company'), DB::table('customers')->where('id', $customerId)->value('default_warehouse_id'),
            ]);

            // 編集・無効化
            $browser->visit('/customers/'.$customerId.'/edit')->type('name', 'ZZ検証得意先_回帰2')->press('保存する')->waitForText('得意先を更新しました。')->assertSee('ZZ検証得意先_回帰2');
            $browser->visit('/customers/'.$customerId.'/edit')->check('is_inactive')->press('保存する')->waitForText('得意先を更新しました。');
            $this->assertSame(0, (int) DB::table('customers')->where('id', $customerId)->value('is_active'));

            // 削除（参照なし）
            $browser->press('削除')->acceptDialog()->waitForText('得意先を削除しました。');
            $this->assertNotNull(DB::table('customers')->where('id', $customerId)->value('deleted_at'));
            $this->assertGreaterThanOrEqual(3, DB::table('h_customers')->where('customer_id', $customerId)->count(), '変更の履歴が残る');
        });
    }

    /** B-6: 受注の入力・修正が従来どおり動き、見積の入力・保存は変わらない */
    public function test_b6_order_and_quotation_forms_unchanged(): void
    {
        $this->browse(function (Browser $browser) {
            $this->login($browser);

            // 受注の登録（得意先・納品先・担当者・受注日・納期・明細の追加・与信の表示）
            $browser->visit('/orders/create')->waitFor('#delivery-date');
            $this->setDate($browser, '#order-date', now()->format('Y-m-d'));
            $this->setDate($browser, '#delivery-date', now()->addDays(7)->format('Y-m-d'));
            $this->chooseInCombobox($browser, 'customer_id', 'ZZC501');
            $this->acceptDialogIfOpen($browser);
            $browser->select('delivery_address_id', (string) $this->ids['addrB'])->select('staff_id', (string) $this->staffId);
            $this->chooseProductWithPrice($browser, 0, 'ZZP502', '2');
            $browser->press('行を追加')->pause(200);
            $this->chooseProductWithPrice($browser, 1, 'ZZP501', '1');
            $browser->press('行を追加')->pause(200);
            $this->chooseProductWithPrice($browser, 2, 'ZZP502', '3');
            $this->saveDocument($browser, '受注を登録しました。');
            $orderId = (int) DB::table('orders')->where('customer_id', $this->ids['ZZC501'])->value('id');
            $order = DB::table('orders')->where('id', $orderId)->first();
            $this->assertSame([1, $this->ids['addrB'], '2000.00'], [(int) $order->status, (int) $order->delivery_address_id, (string) $order->subtotal_amount]);
            $this->assertSame(['—', '—'], [$this->badgeUnder($browser, '引当状況')['text'], $this->badgeUnder($browser, '出荷状況')['text']]);
            $ids = DB::table('order_details')->where('order_id', $orderId)->orderBy('line_no')->pluck('id')->all();

            // 修正：1行目を消し、残りを並べ替える（ドラッグの代わりに行の並びを入れ替える）と、行番号が振り直され、残した行の ID は変わらない
            $browser->visit('/orders/'.$orderId.'/edit')->waitFor('#delivery-date')->pause(300);
            $browser->script("document.querySelectorAll('button').forEach((b) => { if (b.textContent.trim() === '削除' && b.closest('tbody') && !window.__zzRemoved) { window.__zzRemoved = true; b.click(); } });");
            $browser->pause(300)->script("const d = Alpine.\$data(document.querySelector('form[x-data^=\"documentForm\"]')); const r = d.rows.splice(1, 1)[0]; d.rows.splice(0, 0, r);");
            $this->saveDocument($browser, '受注を更新しました。');
            $this->assertSame([[$ids[2], 1, 'ZZ検証商品'], [$ids[1], 2, 'ZZ検証ロット商品']], DB::table('order_details')->where('order_id', $orderId)->orderBy('line_no')->get()
                ->map(fn ($d) => [(int) $d->id, (int) $d->line_no, $d->product_name])->all());
            $this->assertSame('1400.00', (string) DB::table('orders')->where('id', $orderId)->value('subtotal_amount'));
            $this->assertSame('—', $this->badgeUnder($browser, '引当状況')['text']);

            // 見積の入力画面には出荷倉庫の欄・列が無く、保存できる
            $browser->visit('/quotations/create')->waitForText('見積新規作成');
            $this->assertSame(0, $browser->script("return document.querySelectorAll('#warehouse-id, select[name$=\"[warehouse_id]\"]').length;")[0]);
            $browser->assertDontSee('出荷倉庫');
            $this->setDate($browser, '#quotation-date', now()->format('Y-m-d'));
            $this->chooseInCombobox($browser, 'customer_id', 'ZZC501');
            $browser->select('staff_id', (string) $this->staffId);
            $this->chooseProductWithPrice($browser, 0, 'ZZP502', '1');
            $this->saveDocument($browser, '見積を登録しました。');
            $this->assertSame(1, DB::table('quotations')->where('customer_id', $this->ids['ZZC501'])->count());
        });
    }

    /** B-7: 見積→受注の変換が従来どおり動く */
    public function test_b7_quotation_conversion_unchanged(): void
    {
        $quotationId = $this->insertQuotation('ZZQ5B7-1', 'ZZC501', 2, [['ZZP502', '2'], ['ZZP501', '1']]);

        $this->browse(function (Browser $browser) use ($quotationId) {
            $this->login($browser);
            $browser->visit('/quotations/'.$quotationId)->clickLink('受注へ変換')->waitFor('#delivery-date');
            $this->setDate($browser, '#delivery-date', now()->addDays(14)->format('Y-m-d'));
            $browser->press('受注を作成する')->acceptDialog()->waitForText('見積から受注を作成しました。')->assertSeeLink('ZZQ5B7-1');

            $order = DB::table('orders')->where('quotation_id', $quotationId)->first();
            $this->assertSame(1, (int) $order->status);
            $quotation = DB::table('quotations')->where('id', $quotationId)->first();
            $this->assertSame([$quotation->subtotal_amount, $quotation->tax_amount, $quotation->total_amount], [$order->subtotal_amount, $order->tax_amount, $order->total_amount]);
            $columns = ['line_no', 'detail_type', 'product_id', 'product_name', 'unit', 'quantity', 'unit_price', 'discount_amount', 'amount', 'tax_category', 'tax_rate'];
            $this->assertEquals(
                DB::table('quotation_details')->where('quotation_id', $quotationId)->orderBy('line_no')->get($columns)->all(),
                DB::table('order_details')->where('order_id', $order->id)->orderBy('line_no')->get($columns)->all()
            );
            $this->assertSame(3, (int) $quotation->status, '見積は受注確定になる');
        });
    }

    /** B-8: 在庫一覧の従来の検索条件・入庫の倉庫の選択肢が従来どおり動く（参照のみ） */
    public function test_b8_inventory_list_and_receipt_options_unchanged(): void
    {
        $this->browse(function (Browser $browser) {
            $this->login($browser);
            $defective = DB::table('warehouses')->where('code', 'WH0004')->first();

            // 在庫一覧：倉庫の区分・有効在庫あり／なし・倉庫で絞れる（開発データ）
            $browser->visit('/inventories?reset=1')->select('warehouse_type', '2')->press('検索')->waitForText('在庫一覧');
            // 開発データの不良品の倉庫に在庫があれば、その倉庫の行だけが出る（在庫0を表示しない初期値のため、無ければ行は出ない）。
            $warehouses = array_values(array_unique(array_filter(array_map(fn (array $row) => $row[3] ?? '', $this->tableRows($browser)))));
            $this->assertSame([], array_values(array_diff($warehouses, [$defective->name])), '不良品の倉庫だけ');
            $browser->visit('/inventories?reset=1')->select('stock', 'in_stock')->press('検索')->waitForText('在庫一覧')->assertDontSee('ページが見つかりません');
            $browser->visit('/inventories?reset=1')->select('stock', 'out_of_stock')->press('検索')->waitForText('在庫一覧');
            $browser->visit('/inventories?reset=1')->waitForText('在庫一覧');
            $browser->script("document.querySelector('input[type=checkbox][name=\"expiry[]\"]').checked = true;");
            $browser->press('検索')->waitForText('在庫一覧')->assertDontSee('ページが見つかりません');

            // 入庫の登録の倉庫の選択肢：有効な通常の倉庫だけ（不良品・無効は出ない）。登録はしない
            $browser->visit('/inventory-receipts/create')->waitForText('入庫の登録');
            $options = $this->optionTexts($browser, 'select[name="warehouse_id"]');
            $name = fn (string $code) => (string) DB::table('warehouses')->where('code', $code)->value('name');
            $has = fn (string $text) => array_filter($options, fn (string $o) => str_contains($o, $text)) !== [];
            $this->assertTrue($has($name('WH0001')), '有効な通常の倉庫は出る');
            $this->assertFalse($has($name('WH0004')) || $has('ZZ検証不良品倉庫') || $has('ZZ検証倉庫_無効'), '不良品・無効の倉庫は出ない');
        });
    }

    /** B-9: 倉庫マスタの削除・無効化が従来どおり動く */
    public function test_b9_warehouse_delete_and_deactivate_unchanged(): void
    {
        $this->prepareReceipt('ZZW505', [['ZZP502', '3']]);
        $guidance = '使わなくなった倉庫は削除ではなく「無効にする」を使ってください。';

        $this->browse(function (Browser $browser) use ($guidance) {
            $this->login($browser);

            // 入庫だけから参照される倉庫は 004a の文で削除を拒否
            $browser->visit('/warehouses/'.$this->ids['ZZW505'])->press('削除')->acceptDialog()
                ->waitForText('この倉庫には入庫が1件あるため削除できません。'.$guidance);

            // 残存在庫のある倉庫は無効にできない
            $browser->visit('/warehouses/'.$this->ids['ZZW505'].'/edit')->check('is_inactive')->press('保存する')
                ->waitForText('この倉庫には残存在庫があるため無効にできません。');
            $this->assertSame(1, (int) DB::table('warehouses')->where('id', $this->ids['ZZW505'])->value('is_active'));

            // 在庫の記録がある倉庫は区分を変えられない
            $browser->visit('/warehouses/'.$this->ids['ZZW505'].'/edit')->waitForText('在庫の記録があるため変更できません。');
            $this->assertTrue($browser->script("return [...document.querySelectorAll('input[name=\"warehouse_type_display\"]')].every((r) => r.disabled);")[0]);
            $browser->script("document.querySelector('input[type=hidden][name=\"warehouse_type\"]').value = '2';");
            $browser->press('保存する')->waitForText('在庫の記録がある倉庫は、区分を変更できません。');

            // 参照の無い倉庫は従来どおり削除できる
            $browser->visit('/warehouses/'.$this->ids['ZZW506'])->press('削除')->acceptDialog()->waitForText('倉庫を削除しました。');
        });
    }

    /** B-10: ロール画面の表示と保存が従来どおり動く */
    public function test_b10_role_screens_unchanged(): void
    {
        $this->browse(function (Browser $browser) {
            $this->login($browser);
            $checks = ['permissions[quotation][view]', 'permissions[quotation][manage]', 'permissions[shipment][instruct]', 'permissions[allocation][batch]', 'permissions[return][manage]'];

            // 一覧・既存のグループの送信名
            $browser->visit('/roles')->waitForText('ロール');
            $browser->visit('/roles/create')->waitFor('input[name="name"]');
            foreach (['permissions[user][view]', 'permissions[customer][manage]', 'permissions[order][view]'] as $name) {
                $this->assertSame(1, $browser->script("return document.querySelectorAll('input[name=\"{$name}\"]').length;")[0], $name);
            }

            // 作って保存すると、詳細に付けた権限が出て、編集でチェックが保たれる
            $browser->type('name', 'ZZ検証ロール');
            foreach ($checks as $name) {
                $browser->check($name);
            }
            $browser->press('保存する')->waitForText('ロールを登録しました。')
                ->assertSee('出荷指示（登録・修正・取り消し・一括作成）')->assertSee('一括引当')->assertSee('登録・取り消し');
            $roleId = (int) DB::table('roles')->where('name', 'ZZ検証ロール')->value('id');
            $this->assertEqualsCanonicalizing(['quotation.view', 'quotation.create', 'quotation.update', 'quotation.delete', 'shipment.instruct', 'allocation.batch', 'return.create'],
                DB::table('role_permissions')->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')->where('role_id', $roleId)->pluck('permissions.name')->all());
            $browser->visit('/roles/'.$roleId.'/edit')->waitFor('input[name="name"]');
            foreach ($checks as $name) {
                $browser->assertChecked($name);
            }

            // 外して保存すると外れる
            $browser->uncheck('permissions[shipment][instruct]')->uncheck('permissions[return][manage]')->press('保存する')->waitForText('ロールを更新しました。');
            $this->assertEqualsCanonicalizing(['quotation.view', 'quotation.create', 'quotation.update', 'quotation.delete', 'allocation.batch'],
                DB::table('role_permissions')->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')->where('role_id', $roleId)->pluck('permissions.name')->all());

            // 削除
            $browser->press('削除')->acceptDialog()->waitForText('ロールを削除しました。');
        });
    }

    /**
     * 画面の最初の表の行。
     *
     * @return array<int, array<int, string>>
     */
    private function tableRows(Browser $browser): array
    {
        return $browser->script("return [...document.querySelector('table').querySelectorAll('tbody tr')].map((tr) => [...tr.querySelectorAll('td')].map((td) => td.innerText.replace(/\\s+/g, ' ').trim()));")[0];
    }
}
