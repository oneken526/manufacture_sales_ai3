<?php

namespace Tests\Browser;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Dusk\Browser;
use Tests\Browser\Concerns\LogsInAsAdmin;
use Tests\DuskTestCase;

/**
 * 002 マスタ管理のDusk検証。
 *
 * テストケース: docs/spec/002_master_data/changes/001_20260913/001_7_dusk_testcase_002_master_data.md
 * 各メソッドは A-1 / B-1 等のケース番号と1対1で対応する。
 *
 * 検証用データは名称・コードに ZZ検証 の印を付けて作成し、各テストの前後で印を手がかりに
 * 履歴ごと物理削除する。既存の実データ（DevSampleDataSeederが投入した分と初期管理者）は消さない。
 */
class MasterDataTest extends DuskTestCase
{
    use LogsInAsAdmin;

    /** 検証用データを実データと区別するための印。後始末はこの印で行う。 */
    private const MARK = 'ZZ検証';

    private const MARK_EMAIL = 'zz-verify';

    /** 検証用コードの接頭辞。既存マスタの採番（P0001等）と衝突しない。 */
    private const CODE_PREFIX = 'ZZ';

    private const COMPANY_ID = 1;

    protected function setUp(): void
    {
        parent::setUp();
        $this->purgeVerificationData();
    }

    protected function tearDown(): void
    {
        $this->purgeVerificationData();
        parent::tearDown();
    }

    // ─────────────────────────────── A群 ───────────────────────────────

    /** A-1: 全社共通ロールが6件あり、各ロールの権限件数が割り当てどおりである */
    public function test_a1_shared_roles_and_permission_counts(): void
    {
        $roles = DB::table('roles')->whereNull('company_id')->whereNull('deleted_at')->pluck('name')->all();

        if (count($roles) < 6) {
            $this->markTestSkipped('全社共通ロールが6件揃っていない（シーダー未実行）。');
        }

        $this->browse(function (Browser $browser) {
            $this->login($browser);

            $browser->visit('/roles?reset=1')
                ->assertSee('システム管理者')
                ->assertSee('営業担当')
                ->assertSee('営業マネージャー')
                ->assertSee('経理担当')
                ->assertSee('倉庫担当')
                ->assertSee('部長');

            // 経理担当: 得意先・価格に参照の割り当てがある
            $browser->visit('/roles/'.$this->sharedRoleId('経理担当'))
                ->assertSee('経理担当')
                ->assertSee('得意先マスタ')
                ->assertSee('価格マスタ')
                ->assertSee('参照');

            // 倉庫担当: 在庫・商品・倉庫に割り当てがある
            $browser->visit('/roles/'.$this->sharedRoleId('倉庫担当'))
                ->assertSee('倉庫担当')
                ->assertSee('在庫')
                ->assertSee('参照');

            // 部長: 権限0件のため、割り当てを示すバッジが1つも出ない（仕様どおり）
            $browser->visit('/roles/'.$this->sharedRoleId('部長'))
                ->assertSee('部長')
                ->assertDontSee('参照');
        });

        $this->assertSame(0, $this->permissionCount($this->sharedRoleId('部長')), '部長は権限0件が仕様。');
        // 経理担当・倉庫担当は003で受注の参照（order.view）が加わった（003 design.html S10）。
        // 002時点の件数は経理担当2件・倉庫担当5件だった。
        // 004a で倉庫担当の inventory.create / inventory.delete を外し、inventory.update を付けた（004a design.html S11）ため 6→5件。
        // 004b で経理担当に出荷・返品の参照（2件）、倉庫担当に引当・一括引当・出荷の参照・出荷確定・返品の参照・返品の登録（6件）を
        // 付けた（004b design.html S14）ため、経理担当 3→5件・倉庫担当 5→11件。
        $this->assertSame(5, $this->permissionCount($this->sharedRoleId('経理担当')));
        $this->assertSame(11, $this->permissionCount($this->sharedRoleId('倉庫担当')));
    }

    /** A-2: 営業担当のユーザーには得意先・商品・価格・在庫のメニューだけが表示される */
    public function test_a2_sales_staff_side_menu(): void
    {
        $email = $this->createUserWithRole('営業担当', 'sales');

        if ($email === null) {
            $this->markTestSkipped('営業担当ロールが存在しない。');
        }

        $this->browse(function (Browser $browser) use ($email) {
            $this->loginAs($browser, $email);

            $browser->assertSee('得意先マスタ')
                ->assertSee('商品マスタ')
                ->assertSee('価格マスタ')
                ->assertSee('在庫')
                ->assertDontSee('拠点マスタ')
                ->assertDontSee('倉庫マスタ')
                ->assertDontSee('会社マスタ')
                ->assertDontSee('会社情報')
                ->assertDontSee('ユーザー管理')
                ->assertDontSee('ロール管理')
                ->assertDontSee('権限一覧');
        });
    }

    /** A-3: 営業担当は得意先を作成できるが、削除は行えない */
    public function test_a3_sales_staff_can_create_but_not_delete_customer(): void
    {
        $email = $this->createUserWithRole('営業担当', 'sales');

        if ($email === null) {
            $this->markTestSkipped('営業担当ロールが存在しない。');
        }

        $this->browse(function (Browser $browser) use ($email) {
            $this->loginAs($browser, $email);

            $browser->visit('/customers/create')
                ->type('code', self::CODE_PREFIX.'C001')
                ->type('name', self::MARK.'得意先')
                ->select('rounding_method', '1')
                ->press('保存する')
                ->waitForText('得意先を登録しました。')
                ->assertSee(self::MARK.'得意先');

            // 削除権限が無いため、詳細画面に削除ボタン自体が表示されない
            $browser->assertDontSee('この得意先を削除します');
            $this->assertFalse(
                str_contains($browser->driver->getPageSource(), 'delete-customer-form'),
                '削除権限が無いユーザーに削除フォームが描画されている。'
            );
        });
    }

    /**
     * A-4: 倉庫担当には在庫レコードの作成・削除の手段がどこにも無く、商品は参照のみになる
     *
     * 004a で在庫レコードの手動作成・削除をやめた（004a D12）。002 では「作成・削除できる」ことを確かめていた。
     */
    public function test_a4_warehouse_staff_inventory_and_readonly_product(): void
    {
        $email = $this->createUserWithRole('倉庫担当', 'warehouse');

        if ($email === null) {
            $this->markTestSkipped('倉庫担当ロールが存在しない。');
        }

        $productId = $this->createProduct();
        $warehouseId = $this->createWarehouse();
        $inventoryId = $this->createInventory($productId, $warehouseId);

        $this->browse(function (Browser $browser) use ($email, $inventoryId) {
            $this->loginAs($browser, $email);

            // 在庫一覧に追加のボタンが無く、作成画面のURLも無い。
            $browser->visit('/inventories?reset=1')
                ->assertSee('在庫一覧')
                ->assertDontSee('在庫レコードを追加');
            $browser->visit('/inventories/create')
                ->assertSee('ページが見つかりません');

            // 在庫詳細に削除のボタンが無い。
            $browser->visit('/inventories/'.$inventoryId)
                ->assertSee('在庫詳細')
                ->assertDontSee('削除');
            $this->assertFalse(
                str_contains($browser->driver->getPageSource(), 'delete-inventory-form'),
                '在庫詳細に削除のフォームが描画されている。'
            );

            // 商品は参照のみ（新規追加ボタンが出ない）
            $browser->visit('/products?reset=1')
                ->assertSee('商品マスタ')
                ->assertDontSee('＋ 新規追加');
        });

        $this->assertNull(DB::table('inventories')->where('id', $inventoryId)->value('deleted_at'));
    }

    /** A-5: 部長のユーザーはメニューが表示されず、各画面へのアクセスが拒否される（仕様どおり） */
    public function test_a5_manager_role_has_no_menu_and_is_denied(): void
    {
        $email = $this->createUserWithRole('部長', 'director');

        if ($email === null) {
            $this->markTestSkipped('部長ロールが存在しない。');
        }

        $this->browse(function (Browser $browser) use ($email) {
            $this->loginAs($browser, $email);

            // ログイン自体は成功する
            $browser->assertSee('ようこそ')
                ->assertDontSee('マスタ管理')
                ->assertDontSee('権限管理')
                ->assertDontSee('得意先マスタ')
                ->assertDontSee('在庫');

            // 各画面はアクセス拒否（承認段階専用ロールとして仕様どおりの状態）
            $browser->visit('/customers?reset=1')->assertSee('アクセス権限がありません');
            $browser->visit('/inventories?reset=1')->assertSee('アクセス権限がありません');
        });
    }

    /** A-6: 販売終了した商品は価格の新規登録で選択肢に出ない */
    public function test_a6_inactive_product_not_in_price_options(): void
    {
        $inactive = DB::table('products')->whereNull('deleted_at')->where('is_active', false)->first();
        $active = DB::table('products')->whereNull('deleted_at')->where('is_active', true)->first();

        if ($inactive === null || $active === null) {
            $this->markTestSkipped('無効な商品または有効な商品が存在しない。');
        }

        $this->browse(function (Browser $browser) use ($inactive, $active) {
            $this->login($browser);

            $browser->visit('/prices/create')
                ->assertSee('価格新規登録')
                ->assertDontSee($inactive->name)
                ->assertSee($active->name);
        });
    }

    /** A-7: 無効な商品に紐づく価格も、まとめての編集で直せる（2026-11-07 から得意先・商品は編集画面で変えない） */
    public function test_a7_current_inactive_product_stays_in_edit_options(): void
    {
        // 検証用の商品を無効な状態で作る。既存の実データへ価格をぶら下げると
        // 後始末の対象から外れて残骸になるため、検証用データだけで完結させる。
        $inactiveId = $this->createProduct(false);
        $inactiveName = self::MARK.'商品';

        $priceId = $this->createPrice(null, $inactiveId, '1234.00');

        $this->browse(function (Browser $browser) use ($priceId, $inactiveName) {
            $this->login($browser);

            $browser->visit('/prices/'.$priceId.'/edit')
                ->assertSee($inactiveName)
                ->type('prices[0][unit_price]', '2345')
                ->press('保存する')
                ->waitForText('価格を更新しました。');
        });

        $this->assertSame(
            '2345.00',
            DB::table('prices')->where('id', $priceId)->value('unit_price'),
            '現在値が無効な商品でも保存できること。'
        );
    }

    /**
     * A-8: 数が0の在庫の行も消えずに残り、履歴とともに詳細で見られる（管理者でも削除の手段が無い）
     *
     * 004a で在庫の行を消さない作りにした（004a D12）。002 では「削除した組み合わせを復活させて再登録できる」ことを
     * 確かめていた。削除済みの行の復活は在庫を動かすサービスへ移した（Feature テスト StockMovementServiceTest ④）。
     */
    public function test_a8_zero_inventory_row_is_kept_with_history(): void
    {
        $productId = $this->createProduct();
        $warehouseId = $this->createWarehouse();
        $inventoryId = $this->createInventory($productId, $warehouseId);
        $this->createInventoryTransaction($inventoryId);

        $this->browse(function (Browser $browser) use ($inventoryId) {
            $this->login($browser);

            // 「在庫0を表示しない」を外すと一覧に出る（初期値は ON のため出ない）。
            $browser->visit('/inventories?reset=1')
                ->assertDontSee(self::MARK.'商品');
            $browser->visit('/inventories?hide_zero=&warehouse_id='.DB::table('inventories')->where('id', $inventoryId)->value('warehouse_id'))
                ->assertSee(self::MARK.'商品');

            $browser->visit('/inventories/'.$inventoryId)
                ->assertSee('0.00')
                ->assertSee('入庫')
                ->assertDontSee('削除');
        });

        $this->assertNull(DB::table('inventories')->where('id', $inventoryId)->value('deleted_at'));
    }

    /** A-9: 「無効にする」を保存すると詳細に反映され、一覧の既定では表示されなくなる */
    public function test_a9_inactive_checkbox_saves_and_filters(): void
    {
        $officeId = $this->createOffice();

        $this->browse(function (Browser $browser) use ($officeId) {
            $this->login($browser);

            $browser->visit('/offices/'.$officeId.'/edit')
                ->check('is_inactive')
                ->press('保存する')
                ->waitForText('拠点を更新しました。')
                ->assertSee('無効');

            $browser->visit('/offices?status=active')
                ->assertDontSee(self::MARK.'拠点');

            $browser->visit('/offices?status=inactive')
                ->assertSee(self::MARK.'拠点');
        });

        $this->assertSame(0, (int) DB::table('offices')->where('id', $officeId)->value('is_active'));
    }

    /** A-10: 得意先を削除すると納品先とその得意先の個別価格が消え、全得意先共通価格は残る */
    public function test_a10_customer_delete_cascades_prices(): void
    {
        $customerId = $this->createCustomer();
        $productId = $this->createProduct();
        $this->createDeliveryAddress($customerId);
        $individualPriceId = $this->createPrice($customerId, $productId, '100.00');
        $sharedPriceId = $this->createPrice(null, $productId, '120.00');

        $this->browse(function (Browser $browser) use ($customerId, $individualPriceId, $sharedPriceId) {
            $this->login($browser);

            // 削除前: 個別価格と共通価格の両方が見える
            $browser->visit('/prices?product_id='.DB::table('prices')->where('id', $individualPriceId)->value('product_id'))
                ->assertSee('100 円')
                ->assertSee('120 円');

            // 納品先の削除ボタンと並ぶため、得意先の削除フォームを指定して実行する
            $browser->visit('/customers/'.$customerId)
                ->assertSee(self::MARK.'納品先');
            $this->submitFormById($browser, 'delete-customer-form');
            $browser->waitForText('得意先を削除しました。');
        });

        $this->assertNotNull(
            DB::table('prices')->where('id', $individualPriceId)->value('deleted_at'),
            '得意先の個別価格が削除されていること。'
        );
        $this->assertNull(
            DB::table('prices')->where('id', $sharedPriceId)->value('deleted_at'),
            '全得意先共通価格は残っていること。'
        );
        $this->assertNotNull(
            DB::table('customer_delivery_addresses')->where('customer_id', $customerId)->value('deleted_at'),
            '納品先も併せて削除されていること。'
        );
    }

    /**
     * A-11: 在庫レコードがある商品は削除できず、その商品の価格も残る
     *
     * 004a で在庫の行を消せなくなった（004a D12）ため、誘導の文が「先に在庫レコードを削除してください。」から
     * 「販売を終了する場合は削除ではなく「無効にする」を使ってください。」に変わった（004a design.html S9）。
     */
    public function test_a11_product_with_inventory_cannot_be_deleted(): void
    {
        $productId = $this->createProduct();
        $warehouseId = $this->createWarehouse();
        $this->createInventory($productId, $warehouseId);
        $priceId = $this->createPrice(null, $productId, '500.00');

        $this->browse(function (Browser $browser) use ($productId) {
            $this->login($browser);

            $browser->visit('/products/'.$productId)
                ->press('削除')
                ->acceptDialog()
                ->waitForText('在庫レコードが')
                ->assertSee('あるため削除できません')
                ->assertSee('販売を終了する場合は削除ではなく「無効にする」を使ってください。')
                ->assertDontSee('先に在庫レコードを削除してください。');

            $browser->visit('/products?reset=1')
                ->assertSee(self::MARK.'商品');
        });

        $this->assertNull(
            DB::table('products')->where('id', $productId)->value('deleted_at'),
            '在庫がある商品は削除されないこと。'
        );
        $this->assertNull(
            DB::table('prices')->where('id', $priceId)->value('deleted_at'),
            '削除が拒否された場合、価格も消えていないこと。'
        );
    }

    /**
     * A-12: 数が0でも在庫の行がある商品は削除できず、価格も残る。在庫の行が無い商品は削除でき、価格も併せて消える
     *
     * 004a で在庫の行を消せなくなった（004a D12）。002 では「在庫を削除してから商品を削除できる」ことを確かめていた。
     * 拒否の文言（誘導の文）は 004a のフェーズ7で「無効にする」へ変わるため、ここでは「あるため削除できません」だけを見る。
     */
    public function test_a12_product_with_zero_inventory_row_cannot_be_deleted(): void
    {
        $productId = $this->createProduct();
        $warehouseId = $this->createWarehouse();
        $customerId = $this->createCustomer();
        $this->createInventory($productId, $warehouseId);
        $individualPriceId = $this->createPrice($customerId, $productId, '100.00');
        $sharedPriceId = $this->createPrice(null, $productId, '120.00');

        // 在庫の行が無い商品（削除できる側）。
        $freeProductId = DB::table('products')->insertGetId([
            'company_id' => self::COMPANY_ID,
            'code' => self::CODE_PREFIX.'P002',
            'name' => self::MARK.'商品（在庫なし）',
            'unit' => '個',
            'tax_category' => 1,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $freePriceId = $this->createPrice(null, $freeProductId, '130.00');

        $this->browse(function (Browser $browser) use ($productId, $freeProductId) {
            $this->login($browser);

            $browser->visit('/products/'.$productId)
                ->press('削除')
                ->acceptDialog()
                ->waitForText('あるため削除できません');

            $browser->visit('/products/'.$freeProductId)
                ->press('削除')
                ->acceptDialog()
                ->waitForText('商品を削除しました。')
                ->assertDontSee(self::MARK.'商品（在庫なし）');
        });

        $this->assertNull(DB::table('products')->where('id', $productId)->value('deleted_at'), '在庫の行がある商品は削除されないこと。');
        $this->assertNull(DB::table('prices')->where('id', $individualPriceId)->value('deleted_at'), '削除が拒否された場合、個別価格も消えないこと。');
        $this->assertNull(DB::table('prices')->where('id', $sharedPriceId)->value('deleted_at'), '削除が拒否された場合、共通価格も消えないこと。');
        $this->assertNotNull(DB::table('products')->where('id', $freeProductId)->value('deleted_at'));
        $this->assertNotNull(DB::table('prices')->where('id', $freePriceId)->value('deleted_at'), '商品削除で価格も併せて消えること。');
    }

    /**
     * A-13: 在庫一覧・詳細に有効在庫数（実在庫数−引当残数）が表示される
     *
     * 004a で開発データの引当残数を0に直した（引当は 004b。004a design.html S12）ため、有効在庫がマイナス（-3.00）の
     * 在庫は無くなった。マイナスの表示は確認用のデータを別に作らない限り出ないため、0.00 の表示の確認だけ残す。
     */
    public function test_a13_available_quantity_display(): void
    {
        $zero = DB::table('inventories')->whereNull('deleted_at')
            ->whereRaw('actual_quantity - allocated_quantity = 0')->first();

        if ($zero === null) {
            $this->markTestSkipped('有効在庫が0の在庫データが存在しない。');
        }

        $this->browse(function (Browser $browser) use ($zero) {
            $this->login($browser);

            $browser->visit('/inventories?reset=1')
                ->assertSee('有効在庫数');

            $browser->visit('/inventories/'.$zero->id)
                ->assertSee('有効在庫数')
                ->assertSee('0.00');
        });
    }

    /** A-14: 在庫の画面に数量を変更する手段が存在しない */
    public function test_a14_no_quantity_edit_on_inventory_screens(): void
    {
        $inventory = DB::table('inventories')->whereNull('deleted_at')->first();

        if ($inventory === null) {
            $this->markTestSkipped('在庫レコードが存在しない。');
        }

        $this->browse(function (Browser $browser) use ($inventory) {
            $this->login($browser);

            $browser->visit('/inventories/'.$inventory->id)
                ->assertSee('実在庫数')
                ->assertDontSee('編集')
                ->assertDontSee('削除');

            // 004a で在庫レコードの作成画面をなくした（004a D12）。
            $browser->visit('/inventories/create')
                ->assertSee('ページが見つかりません');

            // 編集画面は定義されていない
            $browser->visit('/inventories/'.$inventory->id.'/edit')
                ->assertSee('ページが見つかりません');
        });
    }

    /**
     * A-15: 在庫が残っている倉庫は削除も無効化もできない
     *
     * 004a で、伝票（入庫・在庫調整・移動・棚卸）から参照されている倉庫も削除できなくなり、誘導の文が
     * 「先に在庫レコードを削除してください。」から「使わなくなった倉庫は削除ではなく「無効にする」を使ってください。」に
     * 変わった（004a design.html S9）。開発データの倉庫は入庫の伝票から参照されるため、伝票の参照が先に出る。
     */
    public function test_a15_warehouse_with_stock_cannot_be_deleted_or_disabled(): void
    {
        $warehouseId = DB::table('inventories')->whereNull('deleted_at')
            ->whereRaw('actual_quantity <> 0 or allocated_quantity <> 0')
            ->value('warehouse_id');

        if ($warehouseId === null) {
            $this->markTestSkipped('残存在庫がある倉庫が存在しない。');
        }

        $this->browse(function (Browser $browser) use ($warehouseId) {
            $this->login($browser);

            $browser->visit('/warehouses/'.$warehouseId)
                ->press('削除')
                ->acceptDialog()
                ->waitForText('削除できません')
                ->assertSee('使わなくなった倉庫は削除ではなく「無効にする」を使ってください。')
                ->assertDontSee('先に在庫レコードを削除してください。');

            $browser->visit('/warehouses/'.$warehouseId.'/edit')
                ->check('is_inactive')
                ->press('保存する')
                ->waitForText('倉庫編集');

            // 無効化が拒否されたこと自体はDBで確認する（下のアサーション）。
            // 利用者に理由が伝わるかは画面のメッセージで確認する。
            $browser->assertSee('残存在庫があるため無効にできません');
        });

        $warehouse = DB::table('warehouses')->where('id', $warehouseId)->first();
        $this->assertNull($warehouse->deleted_at, '倉庫が削除されていないこと。');
        $this->assertSame(1, (int) $warehouse->is_active, '倉庫が無効化されていないこと。');
    }

    /** A-16: ユーザーや倉庫が紐づいている拠点は削除できない */
    public function test_a16_office_with_references_cannot_be_deleted(): void
    {
        $officeId = DB::table('users')->whereNull('deleted_at')->whereNotNull('office_id')->value('office_id')
            ?? DB::table('warehouses')->whereNull('deleted_at')->whereNotNull('office_id')->value('office_id');

        if ($officeId === null) {
            $this->markTestSkipped('ユーザーまたは倉庫が紐づく拠点が存在しない。');
        }

        $this->browse(function (Browser $browser) use ($officeId) {
            $this->login($browser);

            $browser->visit('/offices/'.$officeId)
                ->press('削除')
                ->acceptDialog()
                ->waitForText('紐づいているため削除できません')
                ->assertSee('所属を変更してから削除してください');
        });

        $this->assertNull(DB::table('offices')->where('id', $officeId)->value('deleted_at'));
    }

    /** A-17: 締め日で「月末」を選んで保存すると、再表示しても「月末」になる */
    public function test_a17_closing_day_end_of_month(): void
    {
        $this->browse(function (Browser $browser) {
            $this->login($browser);

            $browser->visit('/customers/create')
                ->type('code', self::CODE_PREFIX.'C001')
                ->type('name', self::MARK.'得意先')
                ->select('closing_day', '99')
                ->select('rounding_method', '1')
                ->press('保存する')
                ->waitForText('得意先を登録しました。')
                ->assertSee('月末');

            $customerId = DB::table('customers')->where('code', self::CODE_PREFIX.'C001')->value('id');

            $browser->visit('/customers/'.$customerId.'/edit')
                ->assertSelected('closing_day', '99')
                ->assertDontSee('29日')
                ->assertDontSee('31日')
                ->select('closing_day', '20')
                ->press('保存する')
                ->waitForText('得意先を更新しました。')
                ->assertSee('20日');
        });
    }

    /** A-18: ロール編集画面で「全社管理」が参照・編集とは独立したチェックボックスとして表示される */
    public function test_a18_manage_all_checkbox_is_separate(): void
    {
        $roleId = $this->sharedRoleId('システム管理者');

        if ($roleId === null) {
            $this->markTestSkipped('システム管理者ロールが存在しない。');
        }

        $this->browse(function (Browser $browser) use ($roleId) {
            $this->login($browser);

            $browser->visit('/roles/'.$roleId.'/edit')
                ->assertSee('会社マスタ')
                ->assertSee('編集（自社のみ）')
                ->assertSee('全社管理')
                ->assertSee('拠点マスタ')
                ->assertSee('倉庫マスタ');
        });
    }

    // ─────────────────────────────── B群 ───────────────────────────────

    /** B-1: 初期管理者でログインでき、ホーム画面が表示される */
    public function test_b1_admin_can_login(): void
    {
        if ($this->adminRecord() === null) {
            $this->markTestSkipped('初期管理者が存在しない。');
        }

        $this->browse(function (Browser $browser) {
            $this->login($browser);

            $browser->assertSee('ようこそ')
                ->assertSee('システム管理者')
                ->assertSee('権限管理')
                ->assertSee('マスタ管理');
        });
    }

    /** B-2: ユーザー管理の一覧・詳細・編集画面が従来どおり開ける */
    public function test_b2_user_screens_still_work(): void
    {
        $admin = $this->adminRecord();

        if ($admin === null) {
            $this->markTestSkipped('初期管理者が存在しない。');
        }

        $this->browse(function (Browser $browser) use ($admin) {
            $this->login($browser);

            $browser->visit('/users?reset=1')->assertSee($admin->name);
            $browser->visit('/users/'.$admin->id)->assertSee($admin->email)->assertSee('システム管理者');
            $browser->visit('/users/'.$admin->id.'/edit')->assertSee('所属拠点');
        });
    }

    /** B-3: ユーザー編集画面から所属拠点を設定できる */
    public function test_b3_user_office_can_be_set(): void
    {
        $office = DB::table('offices')->whereNull('deleted_at')->where('is_active', true)->first();

        if ($office === null) {
            $this->markTestSkipped('有効な拠点が存在しない。');
        }

        $userId = $this->createUser(self::MARK.'一般', self::MARK_EMAIL.'-plain@example.com');

        $this->browse(function (Browser $browser) use ($userId, $office) {
            $this->login($browser);

            $browser->visit('/users/'.$userId.'/edit')
                ->select('office_id', (string) $office->id)
                ->press('保存する')
                ->waitForText('ユーザーを更新しました。')
                ->assertSee($office->name);
        });

        $this->assertSame((int) $office->id, (int) DB::table('users')->where('id', $userId)->value('office_id'));
    }

    /** B-4: ロール管理と権限一覧が従来どおり開ける */
    public function test_b4_role_and_permission_screens_still_work(): void
    {
        $this->browse(function (Browser $browser) {
            $this->login($browser);

            $browser->visit('/roles?reset=1')->assertSee('全社共通');
            // 004a で inventory.create / inventory.delete を消し、inventory.update を足した（004a design.html S11）。
            $browser->visit('/permissions?reset=1')
                ->assertSee('company.manage_all')
                ->assertSee('inventory.update')
                ->assertDontSee('inventory.create')
                ->assertDontSee('inventory.delete')
                ->assertSee('price.update');
        });
    }

    /** B-5: 会社マスタの一覧・詳細・編集が開ける */
    public function test_b5_company_screens_still_work(): void
    {
        $company = DB::table('companies')->whereNull('deleted_at')->first();

        if ($company === null) {
            $this->markTestSkipped('会社が存在しない。');
        }

        $this->browse(function (Browser $browser) use ($company) {
            $this->login($browser);

            $browser->visit('/companies?reset=1')->assertSee($company->name);
            $browser->visit('/companies/'.$company->id)->assertSee($company->code);
            $browser->visit('/companies/'.$company->id.'/edit')->assertSee('会社コード')->assertSee('無効にする');
        });
    }

    /** B-6: 拠点の一覧・検索・新規作成・詳細・編集・削除が一連で完結する */
    public function test_b6_office_crud_flow(): void
    {
        $this->browse(function (Browser $browser) {
            $this->login($browser);

            $browser->visit('/offices?reset=1')
                ->type('code', 'OF')
                ->press('検索')
                ->waitForText('拠点マスタ');

            $browser->visit('/offices/create')
                ->type('code', self::CODE_PREFIX.'O001')
                ->type('name', self::MARK.'拠点')
                ->press('保存する')
                ->waitForText('拠点を登録しました。');

            $officeId = DB::table('offices')->where('code', self::CODE_PREFIX.'O001')->value('id');

            $browser->visit('/offices/'.$officeId.'/edit')
                ->type('name', self::MARK.'拠点2')
                ->press('保存する')
                ->waitForText('拠点を更新しました。')
                ->assertSee(self::MARK.'拠点2');

            $browser->visit('/offices/'.$officeId)
                ->press('削除')
                ->acceptDialog()
                ->waitForText('拠点を削除しました。')
                ->assertDontSee(self::MARK.'拠点2');
        });
    }

    /** B-7: 倉庫の一覧・検索・新規作成・詳細・編集・削除が一連で完結する */
    public function test_b7_warehouse_crud_flow(): void
    {
        $office = DB::table('offices')->whereNull('deleted_at')->where('is_active', true)->first();

        $this->browse(function (Browser $browser) use ($office) {
            $this->login($browser);

            $browser->visit('/warehouses?reset=1')->assertSee('倉庫マスタ');

            $browser->visit('/warehouses/create')
                ->type('code', self::CODE_PREFIX.'W001')
                ->type('name', self::MARK.'倉庫')
                ->press('保存する')
                ->waitForText('倉庫を登録しました。');

            $warehouseId = DB::table('warehouses')->where('code', self::CODE_PREFIX.'W001')->value('id');

            if ($office !== null) {
                $browser->visit('/warehouses/'.$warehouseId.'/edit')
                    ->select('office_id', (string) $office->id)
                    ->press('保存する')
                    ->waitForText('倉庫を更新しました。')
                    ->assertSee($office->name);
            }

            $browser->visit('/warehouses/'.$warehouseId)
                ->press('削除')
                ->acceptDialog()
                ->waitForText('倉庫を削除しました。');
        });
    }

    /** B-8: 得意先と納品先の一連の操作が完結する */
    public function test_b8_customer_and_delivery_address_flow(): void
    {
        $this->browse(function (Browser $browser) {
            $this->login($browser);

            $browser->visit('/customers/create')
                ->type('code', self::CODE_PREFIX.'C001')
                ->type('name', self::MARK.'得意先')
                ->select('rounding_method', '2')
                ->press('保存する')
                ->waitForText('得意先を登録しました。');

            $customerId = DB::table('customers')->where('code', self::CODE_PREFIX.'C001')->value('id');

            $browser->visit('/customers/'.$customerId.'/delivery-addresses/create')
                ->type('name', self::MARK.'納品先')
                ->type('address', '東京都テスト区1-1-1')
                ->press('保存する')
                ->waitForText('納品先を登録しました。')
                ->assertSee(self::MARK.'納品先');

            $addressId = DB::table('customer_delivery_addresses')
                ->where('customer_id', $customerId)->whereNull('deleted_at')->value('id');

            $browser->visit('/customers/'.$customerId.'/delivery-addresses/'.$addressId.'/edit')
                ->type('name', self::MARK.'納品先2')
                ->press('保存する')
                ->waitForText('納品先を更新しました。')
                ->assertSee(self::MARK.'納品先2');

            // 納品先を削除する（この時点では画面上に納品先と得意先の削除ボタンが並ぶ）
            $this->submitFormById($browser, 'delete-delivery-address-'.$addressId);
            $browser->waitForText('納品先を削除しました。');

            $browser->visit('/customers/'.$customerId)
                ->press('削除')
                ->acceptDialog()
                ->waitForText('得意先を削除しました。');
        });
    }

    /** B-9: 商品の一連の操作が完結し、税区分が税率つきで表示される */
    public function test_b9_product_crud_flow_and_tax_label(): void
    {
        $this->browse(function (Browser $browser) {
            $this->login($browser);

            $browser->visit('/products?reset=1')
                ->assertSee('標準税率(10%)')
                ->assertSee('軽減税率(8%)');

            $browser->visit('/products/create')
                ->type('code', self::CODE_PREFIX.'P001')
                ->type('name', self::MARK.'商品')
                ->type('unit', '個')
                ->select('tax_category', '2')
                ->press('保存する')
                ->waitForText('商品を登録しました。')
                ->assertSee('軽減税率(8%)');

            $productId = DB::table('products')->where('code', self::CODE_PREFIX.'P001')->value('id');

            $browser->visit('/products/'.$productId.'/edit')
                ->type('name', self::MARK.'商品2')
                ->press('保存する')
                ->waitForText('商品を更新しました。')
                ->assertSee(self::MARK.'商品2');

            $browser->visit('/products/'.$productId)
                ->press('削除')
                ->acceptDialog()
                ->waitForText('商品を削除しました。');
        });
    }

    /** B-10: 価格の一連の操作が完結し、得意先未指定の価格が「全得意先共通」と表示される */
    public function test_b10_price_crud_flow_and_shared_label(): void
    {
        $customerId = $this->createCustomer();
        $productId = $this->createProduct();

        $this->browse(function (Browser $browser) use ($customerId, $productId) {
            $this->login($browser);

            // 得意先を指定した価格
            $browser->visit('/prices/create')
                ->select('customer_id', (string) $customerId)
                ->select('product_id', (string) $productId)
                ->type('unit_price', '100');
            $this->setDate($browser, 'valid_from', '2026-01-01');
            $browser->press('保存する')
                ->waitForText('価格を登録しました。')
                // 詳細は得意先・商品のまとまりで表示し、得意先別か共通かは見出しのバッジで示す（2026-11-07）。
                ->assertSee('得意先別価格');

            // 得意先未指定（全得意先共通）
            $browser->visit('/prices/create')
                ->select('product_id', (string) $productId)
                ->type('unit_price', '120');
            $this->setDate($browser, 'valid_from', '2026-01-01');
            $browser->press('保存する')
                ->waitForText('価格を登録しました。')
                ->assertSee('全得意先共通');

            $sharedId = DB::table('prices')->whereNull('customer_id')
                ->where('product_id', $productId)->whereNull('deleted_at')->value('id');

            $browser->visit('/prices/'.$sharedId.'/edit')
                ->type('prices[0][unit_price]', '130')
                ->press('保存する')
                ->waitForText('価格を更新しました。');

            // 削除は編集画面で行を消して保存する（すべての行を消すと確認が出る。2026-11-07 ユーザー判断）。
            $browser->visit('/prices/'.$sharedId.'/edit')
                ->press('削除')
                ->press('保存する')
                ->acceptDialog()
                ->waitForText('価格を削除しました。');
        });

        $individual = DB::table('prices')->where('customer_id', $customerId)->whereNull('deleted_at')->first();
        $this->assertNotNull($individual);
        $this->assertSame(10, (int) $individual->priority, '得意先を指定した価格の優先順位は10。');
    }

    /** B-11: 自動採番ボタンで候補コードが入り、既存コードと重複すると登録できない */
    public function test_b11_code_numbering_and_duplicate_error(): void
    {
        $existing = DB::table('products')->whereNull('deleted_at')->where('code', 'like', 'P%')->first();

        if ($existing === null) {
            $this->markTestSkipped('既存の商品が存在しない。');
        }

        $this->browse(function (Browser $browser) use ($existing) {
            $this->login($browser);

            $browser->visit('/products/create')
                ->press('自動採番')
                ->waitUntil('document.getElementById("product-code-input").value.startsWith("P")');

            // 既存コードへ書き換えると登録できない
            $browser->type('code', $existing->code)
                ->type('name', self::MARK.'商品')
                ->type('unit', '個')
                ->press('保存する')
                ->waitForText('商品コードは既に使用されています。');

            // 手で書き換えたコードなら登録できる
            $browser->type('code', self::CODE_PREFIX.'P001')
                ->type('name', self::MARK.'商品')
                ->type('unit', '個')
                ->press('保存する')
                ->waitForText('商品を登録しました。');
        });
    }

    /** B-12: 既定納品先を切り替えると、同一得意先内で常に1件だけになる */
    public function test_b12_single_default_delivery_address(): void
    {
        $customerId = $this->createCustomer();

        $this->browse(function (Browser $browser) use ($customerId) {
            $this->login($browser);

            $browser->visit('/customers/'.$customerId.'/delivery-addresses/create')
                ->type('name', self::MARK.'納品先A')
                ->type('address', '東京都テスト区1-1-1')
                ->check('is_default')
                ->press('保存する')
                ->waitForText('納品先を登録しました。');

            $browser->visit('/customers/'.$customerId.'/delivery-addresses/create')
                ->type('name', self::MARK.'納品先B')
                ->type('address', '東京都テスト区2-2-2')
                ->check('is_default')
                ->press('保存する')
                ->waitForText('納品先を登録しました。');
        });

        $defaults = DB::table('customer_delivery_addresses')
            ->where('customer_id', $customerId)->whereNull('deleted_at')->where('is_default', true)->get();

        $this->assertCount(1, $defaults, '既定納品先は同一得意先内で1件に保たれること。');
        $this->assertSame(self::MARK.'納品先B', $defaults->first()->name);
    }

    /** B-13: 他社の得意先に紐づく納品先のURLを直接開くと見つからない */
    public function test_b13_other_company_delivery_address_not_found(): void
    {
        $missingId = ((int) DB::table('customers')->max('id')) + 9999;

        $this->browse(function (Browser $browser) use ($missingId) {
            $this->login($browser);

            $browser->visit('/customers/'.$missingId.'/delivery-addresses/create')
                ->assertSee('ページが見つかりません');
        });
    }

    /**
     * B-14: 同じ得意先・商品の2件目の新規登録は止められ、編集画面へ案内される。
     * 価格は1本の流れで、足すときは編集画面で行を追加する（2026-11-07 ユーザー判断。改訂前は「重なる期間の登録は警告付きで保存できる」）。
     */
    public function test_b14_second_price_for_same_target_is_rejected(): void
    {
        $productId = $this->createProduct();

        $this->browse(function (Browser $browser) use ($productId) {
            $this->login($browser);

            // 新規登録の画面に適用終了日の欄は無い。
            $browser->visit('/prices/create')
                ->assertMissing('input[name=valid_to]')
                ->select('product_id', (string) $productId)
                ->type('unit_price', '100');
            $this->setDate($browser, 'valid_from', '2026-01-01');
            $browser->press('保存する')
                ->waitForText('価格を登録しました。');

            $browser->visit('/prices/create')
                ->select('product_id', (string) $productId)
                ->type('unit_price', '90');
            $this->setDate($browser, 'valid_from', '2026-06-01');
            $browser->press('保存する')
                ->waitForText('この得意先・商品の価格はすでにあります。')
                ->assertSeeLink('この得意先・商品の価格の編集画面を開く');
        });

        $prices = DB::table('prices')->where('product_id', $productId)->whereNull('deleted_at')->get();
        $this->assertCount(1, $prices, '2件目は登録されないこと。');
        $this->assertNull($prices->first()->valid_to, '新規登録の価格は無期限であること。');
    }

    // ─────────────────────────────── ヘルパー ───────────────────────────────

    /** 指定したメールアドレスのユーザーでログインする（パスワードは検証用の共通値）。 */
    private function loginAs(Browser $browser, string $email): Browser
    {
        return $this->startFresh($browser)
            ->visit('/login')
            ->type('email', $email)
            ->type('password', 'password')
            ->press('ログイン')
            ->waitForText('ようこそ');
    }

    /**
     * 指定したIDのフォームを送信し、確認ダイアログを承認する。
     *
     * 同じ画面に「削除」ボタンが複数並ぶ場合（得意先詳細の納品先行と得意先本体など）に、
     * どれを押したのかを曖昧にしないため、対象のフォームを名指しで送信する。
     */
    private function submitFormById(Browser $browser, string $id): void
    {
        $browser->script("document.getElementById('{$id}').requestSubmit();");
        $browser->acceptDialog();
    }

    /**
     * 日付入力へ値を入れる。type="date" はブラウザのロケールによって受け付ける
     * 打鍵形式が変わるため、値を直接設定して入力イベントを発火させる。
     */
    private function setDate(Browser $browser, string $name, string $value): void
    {
        $browser->script(
            "const el = document.querySelector('[name=\"".$name."\"]');".
            "el.value = '".$value."';".
            "el.dispatchEvent(new Event('input', { bubbles: true }));".
            "el.dispatchEvent(new Event('change', { bubbles: true }));"
        );
    }

    private function sharedRoleId(string $name): ?int
    {
        return DB::table('roles')->whereNull('company_id')->whereNull('deleted_at')
            ->where('name', $name)->value('id');
    }

    private function permissionCount(?int $roleId): int
    {
        return $roleId === null ? 0 : DB::table('role_permissions')->where('role_id', $roleId)->count();
    }

    /**
     * 指定した全社共通ロールだけを持つ検証用ユーザーを作る。ロールが無ければnull。
     */
    private function createUserWithRole(string $roleName, string $suffix): ?string
    {
        $roleId = $this->sharedRoleId($roleName);

        if ($roleId === null) {
            return null;
        }

        $email = self::MARK_EMAIL.'-'.$suffix.'@example.com';
        $userId = $this->createUser(self::MARK.$roleName, $email);

        DB::table('user_roles')->insert([
            'user_id' => $userId,
            'role_id' => $roleId,
            'created_at' => now(),
        ]);

        return $email;
    }

    private function createUser(string $name, string $email): int
    {
        return DB::table('users')->insertGetId([
            'company_id' => self::COMPANY_ID,
            'name' => $name,
            'email' => $email,
            'password' => Hash::make('password'),
            'is_active' => true,
            'is_staff' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createOffice(): int
    {
        return DB::table('offices')->insertGetId([
            'company_id' => self::COMPANY_ID,
            'code' => self::CODE_PREFIX.'O001',
            'name' => self::MARK.'拠点',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createWarehouse(): int
    {
        return DB::table('warehouses')->insertGetId([
            'company_id' => self::COMPANY_ID,
            'code' => self::CODE_PREFIX.'W001',
            'name' => self::MARK.'倉庫',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createProduct(bool $isActive = true): int
    {
        return DB::table('products')->insertGetId([
            'company_id' => self::COMPANY_ID,
            'code' => self::CODE_PREFIX.'P001',
            'name' => self::MARK.'商品',
            'unit' => '個',
            'tax_category' => 1,
            'is_active' => $isActive,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createCustomer(): int
    {
        return DB::table('customers')->insertGetId([
            'company_id' => self::COMPANY_ID,
            'code' => self::CODE_PREFIX.'C001',
            'name' => self::MARK.'得意先',
            'rounding_method' => 1,
            'is_group_company' => false,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createDeliveryAddress(int $customerId): int
    {
        return DB::table('customer_delivery_addresses')->insertGetId([
            'customer_id' => $customerId,
            'name' => self::MARK.'納品先',
            'address' => '東京都テスト区1-1-1',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createPrice(?int $customerId, int $productId, string $unitPrice): int
    {
        return DB::table('prices')->insertGetId([
            'company_id' => self::COMPANY_ID,
            'customer_id' => $customerId,
            'product_id' => $productId,
            'unit_price' => $unitPrice,
            'valid_from' => '2026-01-01',
            'valid_to' => null,
            'priority' => $customerId === null ? 0 : 10,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createInventory(int $productId, int $warehouseId): int
    {
        return DB::table('inventories')->insertGetId([
            'company_id' => self::COMPANY_ID,
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'actual_quantity' => 0,
            'allocated_quantity' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createInventoryTransaction(int $inventoryId): int
    {
        return DB::table('inventory_transactions')->insertGetId([
            'inventory_id' => $inventoryId,
            'transaction_type' => 1,
            'quantity' => 10,
            'reference_type' => 3,
            'reference_id' => 1,
            'occurred_at' => now(),
            'created_at' => now(),
        ]);
    }

    /**
     * 検証用データを履歴ごと物理削除する。既存の実データには触れない。
     *
     * 外部キーの向きに合わせ、履歴 → 子 → 親 の順に消す。
     */
    private function purgeVerificationData(): void
    {
        $like = '%'.self::MARK.'%';
        $codeLike = self::CODE_PREFIX.'%';

        $userIds = DB::table('users')->where('name', 'like', $like)
            ->orWhere('email', 'like', '%'.self::MARK_EMAIL.'%')->pluck('id')->all();
        $officeIds = DB::table('offices')->where('code', 'like', $codeLike)->pluck('id')->all();
        $warehouseIds = DB::table('warehouses')->where('code', 'like', $codeLike)->pluck('id')->all();
        $productIds = DB::table('products')->where('code', 'like', $codeLike)->pluck('id')->all();
        $customerIds = DB::table('customers')->where('code', 'like', $codeLike)->pluck('id')->all();

        // 検証用の商品・得意先にぶら下がる価格（共通価格も含む）
        $priceIds = DB::table('prices')
            ->where(function ($q) use ($productIds, $customerIds) {
                if ($productIds) {
                    $q->orWhereIn('product_id', $productIds);
                }
                if ($customerIds) {
                    $q->orWhereIn('customer_id', $customerIds);
                }
                if (! $productIds && ! $customerIds) {
                    $q->whereRaw('1 = 0');
                }
            })->pluck('id')->all();

        $addressIds = $customerIds
            ? DB::table('customer_delivery_addresses')->whereIn('customer_id', $customerIds)->pluck('id')->all()
            : [];

        $inventoryIds = DB::table('inventories')
            ->where(function ($q) use ($productIds, $warehouseIds) {
                if ($productIds) {
                    $q->orWhereIn('product_id', $productIds);
                }
                if ($warehouseIds) {
                    $q->orWhereIn('warehouse_id', $warehouseIds);
                }
                if (! $productIds && ! $warehouseIds) {
                    $q->whereRaw('1 = 0');
                }
            })->pluck('id')->all();

        // 履歴（h_*）を先に消す。changed_by が検証用ユーザーの行も含める。
        $this->purgeHistory('h_prices', 'price_id', $priceIds, $userIds);
        $this->purgeHistory('h_customer_delivery_addresses', 'customer_delivery_address_id', $addressIds, $userIds);
        $this->purgeHistory('h_customers', 'customer_id', $customerIds, $userIds);
        $this->purgeHistory('h_products', 'product_id', $productIds, $userIds);
        $this->purgeHistory('h_warehouses', 'warehouse_id', $warehouseIds, $userIds);
        $this->purgeHistory('h_offices', 'office_id', $officeIds, $userIds);

        if ($inventoryIds) {
            DB::table('inventory_transactions')->whereIn('inventory_id', $inventoryIds)->delete();
            DB::table('inventories')->whereIn('id', $inventoryIds)->delete();
        }
        if ($priceIds) {
            DB::table('prices')->whereIn('id', $priceIds)->delete();
        }
        if ($addressIds) {
            DB::table('customer_delivery_addresses')->whereIn('id', $addressIds)->delete();
        }
        if ($customerIds) {
            DB::table('customers')->whereIn('id', $customerIds)->delete();
        }
        if ($productIds) {
            DB::table('products')->whereIn('id', $productIds)->delete();
        }
        if ($warehouseIds) {
            DB::table('warehouses')->whereIn('id', $warehouseIds)->delete();
        }

        if ($userIds) {
            DB::table('h_user_roles')->whereIn('user_id', $userIds)->orWhereIn('changed_by', $userIds)->delete();
            DB::table('h_users')->whereIn('user_id', $userIds)->orWhereIn('changed_by', $userIds)->delete();
            DB::table('h_roles')->whereIn('changed_by', $userIds)->delete();
            DB::table('h_permissions')->whereIn('changed_by', $userIds)->delete();
            DB::table('h_role_permissions')->whereIn('changed_by', $userIds)->delete();
            DB::table('h_companies')->whereIn('changed_by', $userIds)->delete();
            DB::table('user_roles')->whereIn('user_id', $userIds)->delete();
        }

        if ($officeIds) {
            DB::table('users')->whereIn('office_id', $officeIds)->update(['office_id' => null]);
            DB::table('offices')->whereIn('id', $officeIds)->delete();
        }

        if ($userIds) {
            DB::table('users')->whereIn('id', $userIds)->delete();
        }
    }

    /**
     * @param  array<int, int>  $ids
     * @param  array<int, int>  $userIds
     */
    private function purgeHistory(string $table, string $foreignKey, array $ids, array $userIds): void
    {
        if ($ids) {
            DB::table($table)->whereIn($foreignKey, $ids)->delete();
        }
        if ($userIds) {
            DB::table($table)->whereIn('changed_by', $userIds)->delete();
        }
    }
}
