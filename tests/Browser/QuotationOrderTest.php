<?php

namespace Tests\Browser;

use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use Tests\Browser\Concerns\LogsInAsAdmin;
use Tests\Browser\Concerns\OperatesFormControls;
use Tests\Browser\Concerns\QuotationOrderVerificationData;
use Tests\DuskTestCase;

/**
 * 003 見積・受注管理の Dusk 検証（A群のうち、004a の変更が関わる6件。2026-11-22 ユーザー判断で Dusk にした）。
 *
 * テストケース: docs/spec/003_quotation_order/changes/001_20261004/001_7_dusk_testcase_003_quotation_order.md
 * 「Dusk にしたケース（2026-11-22 追記）」の A-1・A-2・A-12・A-18・A-25・A-26 と1対1で対応する。
 * 検証用データはテストの中で作り、前後で物理削除する（QuotationOrderVerificationData）。
 */
class QuotationOrderTest extends DuskTestCase
{
    use LogsInAsAdmin, OperatesFormControls, QuotationOrderVerificationData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpQuotationOrderVerificationData();
    }

    protected function tearDown(): void
    {
        $this->purgeQuotationOrderVerificationData();
        parent::tearDown();
    }

    /** A-1: 見積の作成から受注の確定までを通しで行える */
    public function test_a1_quotation_to_confirmed_order_flow(): void
    {
        $this->browse(function (Browser $browser) {
            $this->login($browser);
            $today = now();

            // 手順1〜5 見積の登録
            $browser->visit('/quotations')->clickLink('＋ 新規作成')->waitForText('見積新規作成');
            $this->setDate($browser, '#quotation-date', $today->format('Y-m-d'));
            $this->chooseInCombobox($browser, 'customer_id', 'ZZC301');
            $browser->select('staff_id', (string) $this->staffId);
            $this->chooseProductWithPrice($browser, 0, 'ZZP301', '3');
            $browser->press('行を追加');
            $this->chooseProductWithPrice($browser, 1, 'ZZP302', '1');
            $this->saveDocument($browser, '見積を登録しました。');

            $quotation = DB::table('quotations')->where('customer_id', $this->ids['ZZC301'])->first();
            $this->assertMatchesRegularExpression('/^Q'.$today->format('Ym').'\d{4}$/', $quotation->quotation_no);
            $browser->assertSee($quotation->quotation_no);
            // 行金額は得意先の端数処理で円単位へ丸める（3 × 333.33 = 999.99 → 1,000。2026-11-01 ユーザー判断）。
            $this->assertSame(['2230.00', '198.00', '2428.00'], [$quotation->subtotal_amount, $quotation->tax_amount, $quotation->total_amount]);
            $this->assertSame(
                [['ZZ検証商品A', '個', 1, '0.10'], ['ZZ検証商品B', '袋', 2, '0.08']],
                DB::table('quotation_details')->where('quotation_id', $quotation->id)->orderBy('line_no')->get()
                    ->map(fn ($d) => [$d->product_name, $d->unit, (int) $d->tax_category, number_format((float) $d->tax_rate, 2)])->all()
            );

            // 手順6 提示
            $browser->press('提示')->acceptDialog()->waitForText('提示済にしました。')
                ->assertSee($today->format('Y/m/d'))->assertSee('第1版');
            $this->assertSame(2, (int) DB::table('quotations')->where('id', $quotation->id)->value('status'));

            // 手順7 受注へ変換
            $browser->clickLink('受注へ変換')->waitFor('#delivery-date');
            $this->setDate($browser, '#delivery-date', $today->copy()->addDays(14)->format('Y-m-d'));
            $browser->select('delivery_address_id', (string) $this->ids['addrA'])
                ->press('受注を作成する')->acceptDialog()->waitForText('見積から受注を作成しました。');

            $order = DB::table('orders')->where('quotation_id', $quotation->id)->first();
            $this->assertMatchesRegularExpression('/^SO'.$today->format('Ym').'\d{4}$/', $order->order_no);
            $this->assertSame(1, (int) $order->status);
            $this->assertSame(
                [$quotation->subtotal_amount, $quotation->tax_amount, $quotation->total_amount],
                [$order->subtotal_amount, $order->tax_amount, $order->total_amount]
            );
            $columns = ['line_no', 'detail_type', 'product_id', 'product_name', 'unit', 'quantity', 'unit_price', 'discount_amount', 'amount', 'tax_category', 'tax_rate'];
            $this->assertEquals(
                DB::table('quotation_details')->where('quotation_id', $quotation->id)->orderBy('line_no')->get($columns)->all(),
                DB::table('order_details')->where('order_id', $order->id)->orderBy('line_no')->get($columns)->all()
            );
            $this->assertSame(3, (int) DB::table('quotations')->where('id', $quotation->id)->value('status'));

            // 手順8 受注確定
            $browser->press('受注確定')->acceptDialog()->waitForText('受注確定しました。');
            $this->assertSame(2, (int) DB::table('orders')->where('id', $order->id)->value('status'));
            $this->assertSame(
                [[null, 1], [1, 2]],
                DB::table('order_status_histories')->where('order_id', $order->id)->orderBy('id')->get()
                    ->map(fn ($h) => [$h->from_status === null ? null : (int) $h->from_status, (int) $h->to_status])->all()
            );

            // 手順9 受注 → 見積 → 受注
            $browser->clickLink($quotation->quotation_no)->waitForText('この見積から作成された受注')
                ->assertPathIs('/quotations/'.$quotation->id)
                ->clickLink($order->order_no)->waitForText('ステータス履歴')
                ->assertPathIs('/orders/'.$order->id);
        });
    }

    /** A-2: 見積を経由しない直接受注を登録できる */
    public function test_a2_direct_order(): void
    {
        $this->browse(function (Browser $browser) {
            $this->login($browser);
            $today = now();

            $browser->visit('/orders')->clickLink('＋ 新規作成')->waitFor('#delivery-date');

            // 手順2 与信限度額のある得意先を選ぶと、限度額と現在の使用額が出る
            $this->chooseInCombobox($browser, 'customer_id', 'ZZC304');
            $browser->waitForText('限度額 1,000 円')->assertSee('現在の使用額 0 円');

            // 手順3・4 得意先を変えると、納品先の選択肢がその得意先の納品先だけに入れ替わる
            $this->chooseInCombobox($browser, 'customer_id', 'ZZC301');
            $browser->pause(300);
            $this->assertSame(
                ['（指定しない）', 'ZZ検証納品先A（既定）', 'ZZ検証納品先B'],
                $browser->script("return [...document.querySelectorAll('#delivery-address-id option')].map((o) => o.textContent.trim());")[0]
            );
            $browser->select('delivery_address_id', (string) $this->ids['addrB']);

            // 手順5 保存
            $this->setDate($browser, '#order-date', $today->format('Y-m-d'));
            $this->setDate($browser, '#delivery-date', $today->copy()->addDays(7)->format('Y-m-d'));
            $browser->select('staff_id', (string) $this->staffId);
            $this->chooseProductWithPrice($browser, 0, 'ZZP303', '5');
            $this->saveDocument($browser, '受注を登録しました。');

            $order = DB::table('orders')->where('customer_id', $this->ids['ZZC301'])->first();
            $this->assertSame([1, null, $this->ids['addrB'], $today->copy()->addDays(7)->format('Y-m-d')], [
                (int) $order->status, $order->quotation_id, (int) $order->delivery_address_id, substr((string) $order->delivery_date, 0, 10),
            ]);
            $browser->assertSee('ZZ検証納品先B')->assertSee($today->copy()->addDays(7)->format('Y/m/d'))
                ->assertSee('出荷済数')->assertSee('請求済数')
                ->assertDontSee('変換元の見積');
            $detail = DB::table('order_details')->where('order_id', $order->id)->first();
            $this->assertSame([0.0, 0.0], [(float) $detail->shipped_quantity, (float) $detail->invoiced_quantity]);
            $this->assertSame(
                [[null, 1]],
                DB::table('order_status_histories')->where('order_id', $order->id)->get()
                    ->map(fn ($h) => [$h->from_status === null ? null : (int) $h->from_status, (int) $h->to_status])->all()
            );
        });
    }

    /** A-12: 伝票番号は同じ月なら連番、月が変わると0001から、削除した番号は再利用しない */
    public function test_a12_document_numbering(): void
    {
        if (DB::table('quotations')->where('quotation_no', 'like', 'Q209812%')->orWhere('quotation_no', 'like', 'Q209901%')->exists()) {
            $this->markTestSkipped('2098年12月・2099年1月の見積が既にあるため、期待する番号を決められない。');
        }

        $this->browse(function (Browser $browser) {
            $this->login($browser);

            $first = $this->createQuotationOnScreen($browser, '2098-12-10');
            $second = $this->createQuotationOnScreen($browser, '2098-12-10');
            $this->assertSame(['Q2098120001', 'Q2098120002'], [$first, $second]);

            $browser->press('削除')->acceptDialog()->waitForText('見積を削除しました。');
            $this->assertNotNull(DB::table('quotations')->where('quotation_no', $second)->value('deleted_at'));

            $this->assertSame('Q2098120003', $this->createQuotationOnScreen($browser, '2098-12-10'));
            $this->assertSame('Q2099010001', $this->createQuotationOnScreen($browser, '2099-01-10'));
        });
    }

    /** A-18: 作成中の見積・受注は削除でき、受注へ変換済みの見積と確定済みの受注は削除を拒否される */
    public function test_a18_document_deletion(): void
    {
        $draftQuotation = $this->insertQuotation('ZZQ3A18-1', 'ZZC301', 1, [['ZZP303', '1']]);
        $orderedQuotation = $this->insertQuotation('ZZQ3A18-2', 'ZZC301', 3, [['ZZP303', '1']]);
        $draftOrder = $this->insertOrder('ZZSO3A18-1', 'ZZC301', [1], [['ZZP303', '1']]);
        $confirmedOrder = $this->insertOrder('ZZSO3A18-2', 'ZZC301', [1, 2], [['ZZP303', '1']]);

        $this->browse(function (Browser $browser) use ($draftQuotation, $orderedQuotation, $draftOrder, $confirmedOrder) {
            $this->login($browser);

            // 手順1
            $browser->visit('/quotations/'.$draftQuotation)->press('削除')->acceptDialog()->waitForText('見積を削除しました。')
                ->assertDontSee('ZZQ3A18-1');
            $this->assertNotNull(DB::table('quotations')->where('id', $draftQuotation)->value('deleted_at'));

            // 手順2（ボタンが無いため直接送信）
            $browser->visit('/quotations/'.$orderedQuotation)->assertMissing('#quotation-delete-form');
            $this->submitDirectly($browser, '/quotations/'.$orderedQuotation, 'DELETE');
            $browser->waitForText('受注へ変換済みの見積は削除できません。');
            $this->assertNull(DB::table('quotations')->where('id', $orderedQuotation)->value('deleted_at'));

            // 手順3
            $browser->visit('/orders/'.$draftOrder)->press('削除')->acceptDialog()->waitForText('受注を削除しました。');
            $this->assertNotNull(DB::table('orders')->where('id', $draftOrder)->value('deleted_at'));

            // 手順4（ボタンが無いため直接送信）
            $browser->visit('/orders/'.$confirmedOrder)->assertMissing('#order-delete-form');
            $this->submitDirectly($browser, '/orders/'.$confirmedOrder, 'DELETE');
            $browser->waitForText('作成中以外の受注は削除できません。確定済みの受注はキャンセルしてください。');
            $this->assertNull(DB::table('orders')->where('id', $confirmedOrder)->value('deleted_at'));
        });
    }

    /** A-25: 伝票が参照する得意先・商品は削除できず、無効化を案内される */
    public function test_a25_referenced_master_cannot_be_deleted(): void
    {
        $this->insertQuotation('ZZQ3A25-1', 'ZZC307', 1, [['ZZP305', '1']]);
        $this->insertOrder('ZZSO3A25-1', 'ZZC307', [1], [['ZZP303', '1']]);

        $this->browse(function (Browser $browser) {
            $this->login($browser);

            $browser->visit('/customers/'.$this->ids['ZZC307'])->press('削除')->acceptDialog()
                ->waitForText('この得意先には見積1件・受注1件が紐づいているため削除できません。取引を終了する場合は削除ではなく「無効にする」を使ってください。');
            $this->assertNull(DB::table('customers')->where('id', $this->ids['ZZC307'])->value('deleted_at'));

            $browser->visit('/products/'.$this->ids['ZZP305'])->press('削除')->acceptDialog()
                ->waitForText('この商品には見積明細が1件あるため削除できません。販売を終了する場合は削除ではなく「無効にする」を使ってください。');
            $this->assertNull(DB::table('products')->where('id', $this->ids['ZZP305'])->value('deleted_at'));
        });
    }

    /** A-26: 伝票が参照する得意先・商品のコードは変更できない。参照が無ければ従来どおり変更・削除できる */
    public function test_a26_referenced_master_code_cannot_be_changed(): void
    {
        $this->insertQuotation('ZZQ3A26-1', 'ZZC301', 1, [['ZZP301', '1']]);

        $this->browse(function (Browser $browser) {
            $this->login($browser);

            // 手順1・2 参照ありはコードを変えられない
            $browser->visit('/customers/'.$this->ids['ZZC301'].'/edit')->type('code', 'ZZC391')->press('保存する')
                ->waitForText('伝票（見積・受注）から参照されているため、得意先コードは変更できません。');
            $this->assertSame('ZZC301', DB::table('customers')->where('id', $this->ids['ZZC301'])->value('code'));

            $browser->visit('/products/'.$this->ids['ZZP301'].'/edit')->type('code', 'ZZP391')->press('保存する')
                ->waitForText('伝票（見積・受注・入庫・在庫調整・移動・棚卸）から参照されているため、商品コードは変更できません。');
            $this->assertSame('ZZP301', DB::table('products')->where('id', $this->ids['ZZP301'])->value('code'));

            // 手順3・4 参照なしは従来どおり変更・削除できる
            $browser->visit('/customers/'.$this->ids['ZZC306'].'/edit')->type('code', 'ZZC396')->press('保存する')
                ->waitForText('得意先を更新しました。')->assertSee('ZZC396')
                ->press('削除')->acceptDialog()->waitForText('得意先を削除しました。');
            $this->assertSame('ZZC396', DB::table('customers')->where('id', $this->ids['ZZC306'])->value('code'));
            $this->assertNotNull(DB::table('customers')->where('id', $this->ids['ZZC306'])->value('deleted_at'));

            $browser->visit('/products/'.$this->ids['ZZP304'].'/edit')->type('code', 'ZZP394')->press('保存する')
                ->waitForText('商品を更新しました。')->assertSee('ZZP394')
                ->press('削除')->acceptDialog()->waitForText('商品を削除しました。');
            $this->assertSame('ZZP394', DB::table('products')->where('id', $this->ids['ZZP304'])->value('code'));
            $this->assertNotNull(DB::table('products')->where('id', $this->ids['ZZP304'])->value('deleted_at'));
        });
    }

    // ───────────── 画面の操作の補助 ─────────────

    /**
     * 明細の行で商品を選び、価格マスタの単価が入るのを待ってから数量を入れる。
     */
    private function chooseProductWithPrice(Browser $browser, int $index, string $code, string $quantity): void
    {
        $this->chooseInCombobox($browser, "details[{$index}][product_id]", $code);
        $browser->waitUntil("document.querySelector('[name=\"details[{$index}][unit_price]\"]').value !== ''")
            ->type("details[{$index}][quantity]", $quantity);
    }

    /**
     * 金額の試算（POST /document-totals）が終わるのを待ってから保存し、完了の文を待つ。
     *
     * 試算と保存が同時に走ると、2つのリクエストが同じセッションを書き合い、登録はできても完了の文が消えることがある
     * （004a の入庫のロットの照会と同じ。アプリはそのままにする：2026-11-22 ユーザー判断）。入力の最後の変更から
     * 試算が始まるまで 0.3 秒あるため、少し待ってから「計算中」でなくなるのを待つ。
     */
    private function saveDocument(Browser $browser, string $message): void
    {
        $browser->pause(500)
            ->waitUntil("Alpine.\$data(document.querySelector('form[x-data^=\"documentForm\"]')).totalsStatus !== 'loading'")
            ->press('保存する')->waitForText($message);
    }

    /**
     * 見積を画面から1件登録して、採番された番号を返す（A-12。得意先 ZZC301・商品C×1）。
     */
    private function createQuotationOnScreen(Browser $browser, string $date): string
    {
        $browser->visit('/quotations/create')->waitForText('見積新規作成');
        $this->setDate($browser, '#quotation-date', $date);
        $this->chooseInCombobox($browser, 'customer_id', 'ZZC301');
        $browser->select('staff_id', (string) $this->staffId);
        $this->chooseProductWithPrice($browser, 0, 'ZZP303', '1');
        $this->saveDocument($browser, '見積を登録しました。');

        $number = (string) DB::table('quotations')->where('customer_id', $this->ids['ZZC301'])->orderByDesc('id')->value('quotation_no');
        $browser->assertSee($number);

        return $number;
    }
}
