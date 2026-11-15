<?php

namespace Database\Seeders;

use App\Enums\InventoryReferenceType;
use App\Enums\InventoryTransactionType;
use App\Enums\RoundingMethod;
use App\Enums\TaxCategory;
use App\Models\Customer;
use App\Models\CustomerDeliveryAddress;
use App\Models\Inventory;
use App\Models\InventoryTransaction;
use App\Models\Office;
use App\Models\Price;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRole;
use App\Models\Warehouse;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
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
     */
    private function seedOrganizations(): void
    {
        $office = $this->upsertOffice('OF0002', '大阪支店');

        $this->upsertWarehouse('WH0002', '大阪倉庫', $office);
        $this->upsertWarehouse('WH0003', '外部委託倉庫', null);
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
     * 在庫と入出庫履歴。
     *
     * 002の画面からは在庫レコードを数量0で作ることしかできず（数量を動かすのは004の担当）、
     * それでは在庫一覧・在庫詳細の表示を確認できないため、004が作るはずのデータを
     * 画面確認用にここで直接投入する。
     *
     *   - 通常の在庫（実在庫あり・一部引当済み）
     *   - 引当で有効在庫が0になっている在庫
     *   - 数量0の在庫（削除できる状態）
     *   - 引当が実在庫を超えて有効在庫がマイナスの在庫（異常系の表示確認）
     *
     * @param  array<string, Product>  $products
     */
    private function seedInventories(array $products): void
    {
        $warehouses = Warehouse::whereIn('code', ['WH0001', 'WH0002'])->get()->keyBy('code');

        $definitions = [
            // 倉庫コード, 商品コード, 実在庫数, 引当残数
            ['WH0001', 'P0001', 500, 120],
            ['WH0001', 'P0003', 80, 80],
            ['WH0001', 'P0004', 0, 0],
            ['WH0001', 'P0005', 12, 15],
            ['WH0001', 'P0010', 45, 5],
            ['WH0002', 'P0001', 200, 0],
            ['WH0002', 'P0007', 300, 24],
        ];

        foreach ($definitions as [$warehouseCode, $productCode, $actual, $allocated]) {
            $warehouse = $warehouses[$warehouseCode] ?? null;

            if ($warehouse === null) {
                continue;
            }

            $productId = $products[$productCode]->getKey();

            $inventory = Inventory::where('product_id', $productId)
                ->where('warehouse_id', $warehouse->getKey())
                ->first() ?? new Inventory();

            $inventory->company_id = $this->companyId;
            $inventory->product_id = $productId;
            $inventory->warehouse_id = $warehouse->getKey();
            $inventory->actual_quantity = $actual;
            $inventory->allocated_quantity = $allocated;
            $inventory->save();

            $this->seedTransactionsFor($inventory, $actual, $allocated);
        }
    }

    /**
     * 在庫の入出庫履歴。既に履歴があるレコードには追加しない（再実行しても増えないように）。
     */
    private function seedTransactionsFor(Inventory $inventory, float $actual, float $allocated): void
    {
        if ($actual === 0.0 && $allocated === 0.0) {
            return;
        }

        if ($inventory->transactions()->exists()) {
            return;
        }

        $rows = [
            // 区分, 数量, 関連元区分, 発生日時
            [InventoryTransactionType::Receipt, $actual, InventoryReferenceType::Adjustment, '2026-08-01 09:00:00'],
        ];

        if ($allocated > 0) {
            $rows[] = [InventoryTransactionType::Allocate, $allocated, InventoryReferenceType::Order, '2026-09-05 14:30:00'];
        }

        foreach ($rows as [$type, $quantity, $referenceType, $occurredAt]) {
            $transaction = new InventoryTransaction();
            $transaction->inventory_id = $inventory->getKey();
            $transaction->transaction_type = $type;
            $transaction->quantity = $quantity;
            $transaction->reference_type = $referenceType;
            $transaction->reference_id = 1;
            $transaction->occurred_at = $occurredAt;
            $transaction->save();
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

    private function upsertWarehouse(string $code, string $name, ?Office $office): Warehouse
    {
        $warehouse = Warehouse::where('code', $code)->first() ?? new Warehouse();

        $warehouse->company_id = $this->companyId;
        $warehouse->office_id = $office?->getKey();
        $warehouse->code = $code;
        $warehouse->name = $name;
        $warehouse->is_active = true;
        $warehouse->save();

        return $warehouse;
    }
}
