<?php

namespace Database\Seeders;

use App\Enums\ReceiptType;
use App\Enums\RoundingMethod;
use App\Enums\TaxCategory;
use App\Enums\WarehouseType;
use App\Models\Customer;
use App\Models\CustomerDeliveryAddress;
use App\Models\Inventory;
use App\Models\Office;
use App\Models\Price;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRole;
use App\Models\Warehouse;
use App\Services\Inventory\InventoryReceiptRecorder;
use App\Services\Inventory\StockLine;
use App\Services\Inventory\StockMovementService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * 開発・動作確認用のサンプルデータ。
 *
 * DatabaseSeederからは呼ばない（本番投入する初期データと混ぜないため）。
 * 実行するときは明示的に指定する:
 *
 *   php artisan db:seed --class=DevSampleDataSeeder
 *
 * 何度実行しても同じ状態になるよう、コードで既存を検索してから更新する（冪等）。
 * 履歴（h_*）のchanged_byが必要なため、内部で最初の管理者ユーザーを実行者に設定する。
 *
 * 003（見積・受注）の学習・動作確認に使えるよう、営業の担当者と見積・受注のサンプルも入れる。
 * 伝票は SalesDocumentSampleSeeder が作る（伝票が既にあるときは作らない）。まっさらな状態から入れ直すときは:
 *
 *   php artisan migrate:fresh --seed
 *   php artisan db:seed --class=DevSampleDataSeeder
 */
class DevSampleDataSeeder extends Seeder
{
    /** ロット管理・賞味期限必須にする商品（004a design.html S12。飲料）。 */
    private const LOT_MANAGED_PRODUCTS = ['P0007', 'P0008', 'P0011'];

    private int $companyId;

    public function run(): void
    {
        $admin = User::orderBy('id')->firstOrFail();
        Auth::setUser($admin);

        $this->companyId = $admin->company_id;

        $this->seedOrganizations();
        $customers = $this->seedCustomers();
        $this->seedDeliveryAddresses($customers);
        $products = $this->seedProducts();
        $this->seedPrices($customers, $products);
        $this->seedInventories($products);
        $this->seedSalesStaff();

        // 見積・受注（003）。マスタと担当者がそろってから作る。
        $this->call(SalesDocumentSampleSeeder::class);

        Auth::logout();
    }

    /**
     * 拠点・倉庫。OrganizationSeederが作る本社・本社倉庫に加えて、2拠点目を用意する。
     * 004a：本社の拠点に不良品の倉庫を1つ足す（004a design.html S12）。
     */
    private function seedOrganizations(): void
    {
        $office = $this->upsertOffice('OF0002', '大阪支店');

        $this->upsertWarehouse('WH0002', '大阪倉庫', $office);
        $this->upsertWarehouse('WH0003', '外部委託倉庫', null);
        $this->upsertWarehouse('WH0004', '本社不良品倉庫', Office::where('code', 'OF0001')->first(), WarehouseType::Defective);
    }

    /**
     * 得意先。締め日・端数処理・グループ会社・有効無効を散らしておく。
     *
     * @return array<string, Customer>
     */
    private function seedCustomers(): array
    {
        $definitions = [
            // code, 名称, 住所, 与信限度額, 締め日, 支払条件, 端数処理, グループ会社, 有効
            ['C0001', '株式会社アルファ商事', '東京都千代田区丸の内1-1-1', 5000000, 20, '翌月末現金', RoundingMethod::Round, false, true],
            ['C0002', 'ベータ流通株式会社', '大阪府大阪市北区梅田2-2-2', 3000000, 99, '翌々月10日手形', RoundingMethod::Floor, false, true],
            ['C0003', 'ガンマ物産株式会社', '愛知県名古屋市中区栄3-3-3', 2000000, 25, '翌月25日現金', RoundingMethod::Round, false, true],
            ['C0004', 'デルタ販売株式会社', '福岡県福岡市博多区博多駅前4-4-4', 1000000, 99, '翌月末現金', RoundingMethod::Ceil, false, false],
            ['C0005', 'イプシロン商会', '北海道札幌市中央区大通西5-5-5', null, 15, '当月末現金', RoundingMethod::Round, false, true],
            ['C0006', 'ゼータ商事株式会社', '東京都港区港南6-6-6', 8000000, 99, '翌月末現金', RoundingMethod::Round, true, true],
            // 003 の学習用：有効な切り上げの得意先（与信の再判定にも使う）と、与信限度額の小さい販売店。
            ['C0007', 'イータ工業株式会社', '神奈川県横浜市西区みなとみらい7-7-7', 200000, 20, '翌月末現金', RoundingMethod::Ceil, false, true],
            ['C0008', 'シータ商店', '京都府京都市下京区四条通8-8', 100000, 99, '翌月末現金', RoundingMethod::Round, false, true],
        ];

        $customers = [];
        // 004b：既定の出荷倉庫は本社倉庫。大阪の得意先（C0002）だけ大阪倉庫（004b design.html S15「開発データ」）。
        $warehouseIds = Warehouse::whereIn('code', ['WH0001', 'WH0002'])->pluck('id', 'code');

        foreach ($definitions as [$code, $name, $address, $creditLimit, $closingDay, $paymentTerms, $rounding, $isGroup, $isActive]) {
            $customer = Customer::where('code', $code)->first() ?? new Customer();

            $customer->company_id = $this->companyId;
            $customer->code = $code;
            $customer->name = $name;
            $customer->address = $address;
            $customer->credit_limit = $creditLimit;
            $customer->closing_day = $closingDay;
            $customer->payment_terms = $paymentTerms;
            $customer->rounding_method = $rounding;
            $customer->is_group_company = $isGroup;
            $customer->is_active = $isActive;
            $customer->default_warehouse_id = $warehouseIds[$code === 'C0002' ? 'WH0002' : 'WH0001'] ?? null;
            $customer->save();

            $customers[$code] = $customer;
        }

        return $customers;
    }

    /**
     * 納品先。1得意先に複数の納品先があるケースを作る。
     *
     * @param  array<string, Customer>  $customers
     */
    private function seedDeliveryAddresses(array $customers): void
    {
        $definitions = [
            // 得意先コード, 納品先名, 住所, 既定
            ['C0001', '株式会社アルファ商事 本社', '東京都千代田区丸の内1-1-1', true],
            ['C0001', '株式会社アルファ商事 大阪支店', '大阪府大阪市中央区本町1-1-1', false],
            ['C0002', 'ベータ流通 東日本センター', '埼玉県さいたま市中央区新都心1-1', true],
            ['C0002', 'ベータ流通 西日本センター', '兵庫県神戸市中央区港島2-2', false],
            ['C0007', 'イータ工業 本社工場', '神奈川県横浜市西区みなとみらい7-7-7', true],
        ];

        foreach ($definitions as [$customerCode, $name, $address, $isDefault]) {
            $customer = $customers[$customerCode];

            $deliveryAddress = $customer->deliveryAddresses()->where('name', $name)->first()
                ?? new CustomerDeliveryAddress();

            $deliveryAddress->customer_id = $customer->getKey();
            $deliveryAddress->name = $name;
            $deliveryAddress->address = $address;
            $deliveryAddress->is_default = $isDefault;
            $deliveryAddress->save();
        }
    }

    /**
     * 商品。税区分（標準・軽減）、カテゴリ、販売終了を散らしておく。
     *
     * @return array<string, Product>
     */
    private function seedProducts(): array
    {
        $definitions = [
            // code, 商品名, 規格, 単位, 標準単価, 仕入単価, 税区分, カテゴリ, 有効, 量り売り
            ['P0001', 'ボールペン（黒）', '0.5mm', '本', 120, 80, TaxCategory::Standard, '文房具', true, false],
            ['P0002', 'ボールペン（赤）', '0.5mm', '本', 120, 80, TaxCategory::Standard, '文房具', true, false],
            ['P0003', 'コピー用紙', 'A4 500枚', '箱', 3200, 2400, TaxCategory::Standard, '事務用品', true, false],
            ['P0004', 'クリアファイル', 'A4', '枚', 80, 45, TaxCategory::Standard, '文房具', true, false],
            ['P0005', 'デスクチェア', '肘付き', '脚', 18000, 12000, TaxCategory::Standard, 'オフィス家具', true, false],
            ['P0006', '事務机', 'W1200×D700', '台', 32000, 21000, TaxCategory::Standard, 'オフィス家具', true, false],
            ['P0007', 'ミネラルウォーター', '500ml×24本', '箱', 2400, 1560, TaxCategory::Reduced, '飲料', true, false],
            ['P0008', 'コーヒー豆', '1kg', '袋', 2800, 1800, TaxCategory::Reduced, '飲料', true, false],
            ['P0009', '蛍光ペン', '黄', '本', 150, 95, TaxCategory::Standard, '文房具', false, false],
            ['P0010', 'トナーカートリッジ', '純正品', '個', 9800, 6800, TaxCategory::Standard, '事務用品', true, false],
            // 003 の学習用：数量に小数が出る量り売りの商品（軽減税率）。
            ['P0011', 'コーヒー豆（量り売り）', 'ブレンド', 'kg', 3140, 2000, TaxCategory::Reduced, '飲料', true, true],
        ];

        $products = [];

        foreach ($definitions as [$code, $name, $spec, $unit, $standard, $cost, $taxCategory, $category, $isActive, $isSoldByWeight]) {
            $product = Product::where('code', $code)->first() ?? new Product();

            $product->company_id = $this->companyId;
            $product->code = $code;
            $product->name = $name;
            $product->spec = $spec;
            $product->unit = $unit;
            $product->standard_price = $standard;
            $product->cost_price = $cost;
            $product->tax_category = $taxCategory;
            $product->is_sold_by_weight = $isSoldByWeight;
            // 004a：飲料3商品はロット管理・賞味期限必須（004a design.html S12）。
            $product->is_lot_managed = in_array($code, self::LOT_MANAGED_PRODUCTS, true);
            $product->expiry_required = in_array($code, self::LOT_MANAGED_PRODUCTS, true);
            $product->category = $category;
            $product->is_active = $isActive;
            $product->save();

            $products[$code] = $product;
        }

        return $products;
    }

    /**
     * 価格。単価決定ロジック（spec S5）の確認に必要なパターンを一通り作る。
     *
     *   - 全得意先共通価格（標準単価の5%引き）
     *   - 得意先別の個別価格（共通より優先される）
     *   - 期間限定のキャンペーン価格
     *   - 期限切れの旧価格（対象日によって適用されない）
     *   - 同じ得意先×商品で価格が切り替わるレコード（C0001×P0001：2026-08-31 まで108円、2026-09-01 から95円）
     *   - グループ会社向けの原価に近い価格
     *
     * @param  array<string, Customer>  $customers
     * @param  array<string, Product>  $products
     */
    private function seedPrices(array $customers, array $products): void
    {
        $definitions = [];

        // 同じ得意先・商品の価格は、期間に隙間も重なりも無い1本の流れにする。適用終了日は書かず、
        // 下でまとまりごとに Price::chainValidTo で決める（画面の保存と同じ決まり。2026-11-07 ユーザー判断）。

        // 全得意先共通価格：標準単価の5%引き（販売終了品を除く）。
        foreach (['P0001', 'P0002', 'P0003', 'P0004', 'P0005', 'P0006', 'P0007', 'P0008'] as $productCode) {
            $definitions[] = [
                null,
                $productCode,
                round((float) $products[$productCode]->standard_price * 0.95),
                '2026-01-01',
            ];
        }

        // 大口得意先C0001の個別価格：標準単価の10%引き。
        // P0001だけは 2026-09-01 からの新価格（下の95円）に切り替わるため、2026-08-31 で終わる（自動）。
        foreach (['P0001', 'P0003', 'P0005', 'P0010'] as $productCode) {
            $definitions[] = [
                'C0001',
                $productCode,
                round((float) $products[$productCode]->standard_price * 0.90),
                '2026-04-01',
            ];
        }

        $definitions = array_merge($definitions, [
            // C0002の個別価格（8%引き）
            ['C0002', 'P0003', round(3200 * 0.92), '2026-01-01'],
            ['C0002', 'P0007', round(2400 * 0.92), '2026-01-01'],

            // キャンペーン価格（全得意先共通・9月だけ）。期間限定は「戻りの行」を足して表す：
            // 76円（1/1〜8/31）→ 60円（9/1〜9/30）→ 76円（10/1〜無期限）。
            [null, 'P0004', 60, '2026-09-01'],
            [null, 'P0004', 76, '2026-10-01'],

            // C0001×P0001の新価格。上の10%引き（2026-04-01〜）から切り替わる。
            ['C0001', 'P0001', 95, '2026-09-01'],

            // 量り売りのコーヒー豆（全得意先共通）
            [null, 'P0011', 2980, '2026-01-01'],

            // グループ会社向けの価格（内部取引を想定した原価に近い単価）
            ['C0006', 'P0001', 85, '2026-01-01'],
            ['C0006', 'P0002', 85, '2026-01-01'],
        ]);

        // まとまり（得意先×商品）ごとに適用終了日を決める。
        $validTos = [];

        foreach (collect($definitions)->groupBy(fn (array $definition) => ($definition[0] ?? 'shared').'-'.$definition[1]) as $groupKey => $group) {
            foreach (Price::chainValidTo($group->mapWithKeys(fn (array $definition) => [$definition[3] => $definition[3]])->all()) as $validFrom => $validTo) {
                $validTos[$groupKey][$validFrom] = $validTo;
            }
        }

        foreach ($definitions as [$customerCode, $productCode, $unitPrice, $validFrom]) {
            $validTo = $validTos[($customerCode ?? 'shared').'-'.$productCode][$validFrom];
            $customerId = $customerCode === null ? null : $customers[$customerCode]->getKey();
            $productId = $products[$productCode]->getKey();

            $price = Price::query()
                ->where('product_id', $productId)
                ->where('valid_from', $validFrom)
                ->when(
                    $customerId === null,
                    fn ($query) => $query->whereNull('customer_id'),
                    fn ($query) => $query->where('customer_id', $customerId)
                )
                ->first() ?? new Price();

            $price->company_id = $this->companyId;
            $price->customer_id = $customerId;
            $price->product_id = $productId;
            $price->unit_price = $unitPrice;
            $price->valid_from = $validFrom;
            $price->valid_to = $validTo;
            // 優先順位は得意先の指定有無から自動で決める（画面と同じ扱い）。
            $price->priority = Price::priorityFor($customerId);
            $price->save();
        }
    }

    /**
     * 在庫（004a design.html S12。004a で直した開発データと同じ状態にする）。
     *
     * 在庫の数は入庫のサービス（InventoryReceiptRecorder → StockMovementService）を通して作る。数の列を直接書かず、
     * 引当残数も入れない（引当は 004b）。在庫の行が1つでもあれば何もしない（再実行しても増えないように）。
     *
     *   - 開始時点の在庫：2026-08-01 の入庫（本社倉庫・大阪倉庫の2件）。ミネラルウォーターはロット SAMPLE-0001（期限は投入日の180日後）
     *   - 在庫0の行：クリアファイル（本社倉庫）。行だけを用意する（在庫一覧の「在庫0を表示しない」の確認用）
     *   - 期限の表示の確認用：コーヒー豆を本社倉庫に、期限切れ・期限間近・期限内の3ロットで入庫（日付は投入日から数える）
     *
     * 入庫の日付は Carbon::setTestNow で過去へずらし、番号が日付順になるよう古い順に作る。
     *
     * @param  array<string, Product>  $products
     */
    private function seedInventories(array $products): void
    {
        if (Inventory::query()->exists()) {
            return;
        }

        $warehouses = Warehouse::whereIn('code', ['WH0001', 'WH0002'])->get()->keyBy('code');
        $today = CarbonImmutable::today();
        $recorder = app(InventoryReceiptRecorder::class);
        $userId = (int) Auth::id();

        $receipts = [
            // 入庫日, 倉庫コード, 区分, 備考, 明細（商品コード, 数, ロット番号, 製造日, 賞味期限）
            ['2026-08-01', 'WH0001', ReceiptType::Other, '開始時点の在庫', [
                ['P0001', '500', null, null, null],
                ['P0003', '80', null, null, null],
                ['P0005', '12', null, null, null],
                ['P0010', '45', null, null, null],
            ]],
            ['2026-08-01', 'WH0002', ReceiptType::Other, '開始時点の在庫', [
                ['P0001', '200', null, null, null],
                ['P0007', '300', 'SAMPLE-0001', null, $today->addDays(180)->format('Y-m-d')],
            ]],
            ...array_map(fn (array $lot) => [
                $lot[1]->format('Y-m-d'), 'WH0001', ReceiptType::Purchase, '仕入先：東海珈琲商事',
                [['P0008', $lot[4], $lot[0], $lot[2]->format('Y-m-d'), $lot[3]->format('Y-m-d')]],
            ], [
                // ロット番号, 入庫日, 製造日, 賞味期限, 数
                ['CB-A101', $today->subDays(100), $today->subDays(130), $today->subDays(10), '6'],   // 期限切れ
                ['CB-A102', $today->subDays(60), $today->subDays(90), $today->addDays(10), '10'],    // 期限間近
                ['CB-A103', $today->subDays(5), $today->subDays(20), $today->addDays(200), '20'],    // 期限内
            ]),
        ];

        foreach ($receipts as [$date, $warehouseCode, $type, $note, $details]) {
            $warehouse = $warehouses[$warehouseCode] ?? null;

            if ($warehouse === null) {
                continue;
            }

            Carbon::setTestNow(CarbonImmutable::parse($date)->setTime(10, 0));
            CarbonImmutable::setTestNow(CarbonImmutable::parse($date)->setTime(10, 0));

            $recorder->register([
                'receipt_date' => $date,
                'warehouse_id' => $warehouse->getKey(),
                'receipt_type' => $type->value,
                'note' => $note,
                'details' => array_map(fn (array $detail) => [
                    'product_id' => $products[$detail[0]]->getKey(),
                    'quantity' => $detail[1],
                    'lot_no' => $detail[2],
                    'manufactured_date' => $detail[3],
                    'expiry_date' => $detail[4],
                ], $details),
            ], $this->companyId, $userId);
        }

        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        // 在庫0の行（数を動かさず、行だけを用意する）。
        if (isset($warehouses['WH0001'])) {
            DB::transaction(fn () => app(StockMovementService::class)->prepareRows([
                StockLine::increase($warehouses['WH0001']->getKey(), $products['P0004']->getKey(), null, '1'),
            ]));
        }
    }

    /**
     * 営業の担当者（見積・受注の『担当者』で選べるユーザー）。
     *
     * 担当者計上フラグを立て、営業担当ロールを付ける。所属拠点を持たせるため、002 の
     * 「ユーザーが紐づく拠点は削除できない」確認にも使える。パスワードはいずれも password。
     */
    private function seedSalesStaff(): void
    {
        $salesRole = Role::whereNull('company_id')->where('name', '営業担当')->first();
        $offices = Office::whereIn('code', ['OF0001', 'OF0002'])->get()->keyBy('code');

        $definitions = [
            // メール, 氏名, 所属拠点
            ['yamada@example.com', '山田 太郎', 'OF0001'],
            ['sato@example.com', '佐藤 花子', 'OF0002'],
        ];

        foreach ($definitions as [$email, $name, $officeCode]) {
            $user = User::where('email', $email)->first() ?? new User();

            $user->company_id = $this->companyId;
            $user->name = $name;
            $user->email = $email;

            if (! $user->exists) {
                $user->password = Hash::make('password');
            }

            $user->is_active = true;
            $user->is_staff = true;
            $user->office_id = $offices->get($officeCode)?->getKey();
            $user->save();

            if ($salesRole !== null) {
                UserRole::grant($user->getKey(), $salesRole->getKey());
            }
        }
    }

    private function upsertOffice(string $code, string $name): Office
    {
        $office = Office::where('code', $code)->first() ?? new Office();

        $office->company_id = $this->companyId;
        $office->code = $code;
        $office->name = $name;
        $office->is_active = true;
        $office->save();

        return $office;
    }

    private function upsertWarehouse(string $code, string $name, ?Office $office, WarehouseType $type = WarehouseType::Normal): Warehouse
    {
        $warehouse = Warehouse::where('code', $code)->first() ?? new Warehouse();

        $warehouse->company_id = $this->companyId;
        $warehouse->office_id = $office?->getKey();
        $warehouse->code = $code;
        $warehouse->name = $name;
        $warehouse->warehouse_type = $type;
        $warehouse->is_active = true;
        $warehouse->save();

        return $warehouse;
    }
}
