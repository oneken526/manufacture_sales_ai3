<?php

namespace Tests\Browser\Concerns;

use App\Enums\TaxCategory;
use App\Models\InventoryAllocation;
use App\Models\Order;
use App\Models\Product;
use App\Models\ReturnSlip;
use App\Models\Shipment;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Fulfillment\OrderAllocator;
use App\Services\Fulfillment\ReturnRecorder;
use App\Services\Fulfillment\ShipmentConfirmer;
use App\Services\Fulfillment\ShipmentInstructor;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;

/**
 * 004b の Dusk テストの検証用データ（テストケース一覧「検証データ」）。
 *
 * コードの帯は 5xx（拠点 ZZO5xx・倉庫 ZZW5xx・得意先 ZZC5xx・商品 ZZP5xx・ロット ZZL5-・番号 ZZQ5…／ZZSO5…・ユーザー zz-sa5-）。
 * テストの前後で、それらにぶら下がる伝票（返品・出荷・引当の行・打ち切り・受注・見積・一括引当の記録・在庫の伝票）・在庫の行・
 * 履歴・ロット・マスタの履歴を外部キーの順に物理削除する（出荷・返品・引当は画面に削除の操作を持たないため）。開発データには触らない。
 *
 * マスタと見積・受注を DB へ直接用意する処理は InsertsSalesDocuments、入庫・移動・棚卸の準備は PreparesStockMovements を使う
 * （003・004a の Dusk と共通。同じ処理をここに写さない）。引当・出荷指示・出荷確定・返品の準備は、画面と同じサービスを通す。
 */
trait FulfillmentVerificationData
{
    use InsertsSalesDocuments, LogsInAsAdmin, OperatesFormControls, PreparesStockMovements;

    protected const FULFILLMENT_PASSWORD = 'password';

    /** @var array<string, string> ロール名 => メール */
    protected array $fulfillmentUsers = [
        '営業担当' => 'zz-sa5-sales@example.com',
        '営業マネージャー' => 'zz-sa5-manager@example.com',
        '倉庫担当' => 'zz-sa5-warehouse@example.com',
        '経理担当' => 'zz-sa5-accounting@example.com',
    ];

    protected function setUpFulfillmentVerificationData(): void
    {
        $this->purgeFulfillmentVerificationData();

        $admin = User::withoutGlobalScopes()->where('email', 'admin@example.com')->firstOrFail();
        Auth::setUser($admin);
        $this->adminId = $admin->id;
        $this->companyId = $admin->company_id;

        $this->ids['ZZO501'] = DB::table('offices')->insertGetId([
            'company_id' => $this->companyId, 'code' => 'ZZO501', 'name' => 'ZZ検証拠点', 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach ([
            // コード, 名称, 区分（1 通常・2 不良品）, 拠点, 有効
            ['ZZW501', 'ZZ検証出荷倉庫A', 1, 'ZZO501', true],
            ['ZZW502', 'ZZ検証出荷倉庫B', 1, 'ZZO501', true],
            ['ZZW503', 'ZZ検証不良品倉庫', 2, 'ZZO501', true],
            ['ZZW504', 'ZZ検証棚卸倉庫', 1, 'ZZO501', true],
            ['ZZW505', 'ZZ検証倉庫_参照あり', 1, null, true],
            ['ZZW506', 'ZZ検証倉庫_参照なし', 1, null, true],
            ['ZZW507', 'ZZ検証倉庫_無効', 1, null, false],
        ] as [$code, $name, $type, $office, $active]) {
            $this->ids[$code] = DB::table('warehouses')->insertGetId([
                'company_id' => $this->companyId, 'office_id' => $office === null ? null : $this->ids[$office], 'code' => $code, 'name' => $name,
                'warehouse_type' => $type, 'is_active' => $active, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->warehouses[$code] = Warehouse::withoutGlobalScopes()->findOrFail($this->ids[$code]);
        }

        $this->ids['ZZC501'] = $this->insertCustomer('ZZC501', 'ZZ検証得意先A', null, $this->ids['ZZW501']);
        $this->ids['ZZC502'] = $this->insertCustomer('ZZC502', 'ZZ検証得意先B', null, $this->ids['ZZW502']);
        $this->ids['ZZC503'] = $this->insertCustomer('ZZC503', 'ZZ検証得意先_既定なし');
        $this->ids['ZZC504'] = $this->insertCustomer('ZZC504', 'ZZ検証得意先_無効倉庫', null, $this->ids['ZZW507']);
        $this->ids['addrA'] = $this->insertDeliveryAddress($this->ids['ZZC501'], 'ZZ検証納品先A', true);
        $this->ids['addrB'] = $this->insertDeliveryAddress($this->ids['ZZC501'], 'ZZ検証納品先B', false);

        foreach ([
            // コード, 名称, 単位, 共通価格, 列の上書き
            ['ZZP501', 'ZZ検証ロット商品', '袋', '500.00', ['is_lot_managed' => true, 'expiry_required' => true, 'expiry_warning_days' => 10]],
            ['ZZP502', 'ZZ検証商品', '個', '300.00', []],
            ['ZZP503', 'ZZ検証量り売り', 'kg', '1000.00', ['is_sold_by_weight' => true]],
        ] as [$code, $name, $unit, $price, $attributes]) {
            $this->ids[$code] = $this->insertProduct($code, $name, TaxCategory::Standard, $unit, $price, $attributes);
            $this->products[$code] = Product::withoutGlobalScopes()->findOrFail($this->ids[$code]);
        }

        foreach ($this->fulfillmentUsers as $role => $email) {
            $this->ids[$email] = $this->createZzUser($role, $email, $role === '営業担当');
        }
        $this->staffId = $this->ids['zz-sa5-sales@example.com'];
    }

    /**
     * 検証用データを履歴ごと物理削除する。開発データには触らない（コード・番号・メールの帯 5xx で絞る）。
     * 順番：返品明細 → 返品 → 出荷明細 → 出荷 → 引当の行 → 打ち切り → 受注履歴 → 受注明細 → 受注 → 見積明細 → 見積
     * → 一括引当の記録 → 棚卸 → 在庫の履歴（取り消しの行から）→ 入庫・在庫調整・移動 → 在庫の行 → ロット → 価格 → マスタの履歴
     * → 納品先 → 得意先 → 商品 → 倉庫 → 拠点 → ロール → ユーザー。
     */
    protected function purgeFulfillmentVerificationData(): void
    {
        $none = [0];
        $ids = fn ($query) => $query->pluck('id')->all() ?: $none;

        $customerIds = $ids(DB::table('customers')->where('code', 'like', 'ZZC5%'));
        $productIds = $ids(DB::table('products')->where('code', 'like', 'ZZP5%'));
        $warehouseIds = $ids(DB::table('warehouses')->where('code', 'like', 'ZZW5%'));
        $officeIds = $ids(DB::table('offices')->where('code', 'like', 'ZZO5%'));
        $userIds = $ids(DB::table('users')->where('email', 'like', 'zz-sa5-%'));
        $roleIds = $ids(DB::table('roles')->where('name', 'like', 'ZZ検証%'));

        $quotationIds = $ids(DB::table('quotations')->where(fn ($q) => $q->where('quotation_no', 'like', 'ZZQ5%')->orWhereIn('customer_id', $customerIds)));
        $orderIds = $ids(DB::table('orders')->where(fn ($q) => $q->where('order_no', 'like', 'ZZSO5%')
            ->orWhereIn('customer_id', $customerIds)->orWhereIn('quotation_id', $quotationIds)));
        $orderDetailIds = $ids(DB::table('order_details')->whereIn('order_id', $orderIds));
        $shipmentIds = $ids(DB::table('shipments')->where(fn ($q) => $q->whereIn('order_id', $orderIds)->orWhereIn('warehouse_id', $warehouseIds)));
        $returnIds = $ids(DB::table('returns')->whereIn('shipment_id', $shipmentIds));

        DB::table('return_details')->whereIn('return_id', $returnIds)->delete();
        DB::table('returns')->whereIn('id', $returnIds)->delete();
        DB::table('shipment_details')->whereIn('shipment_id', $shipmentIds)->delete();
        DB::table('shipments')->whereIn('id', $shipmentIds)->delete();
        DB::table('inventory_allocations')->whereIn('order_detail_id', $orderDetailIds)->delete();
        DB::table('order_detail_closings')->whereIn('order_detail_id', $orderDetailIds)->delete();
        DB::table('order_status_histories')->whereIn('order_id', $orderIds)->delete();
        DB::table('order_details')->whereIn('order_id', $orderIds)->delete();
        DB::table('orders')->whereIn('id', $orderIds)->delete();
        DB::table('quotation_details')->whereIn('quotation_id', $quotationIds)->delete();
        DB::table('quotations')->whereIn('id', $quotationIds)->delete();

        // 一括引当の記録：実行者が検証用ユーザーのものと、条件の倉庫が検証用の倉庫のもの。
        DB::table('batch_execution_logs')->where(fn ($q) => $q->whereIn('executed_by', $userIds)
            ->orWhereIn(DB::raw("JSON_UNQUOTE(JSON_EXTRACT(conditions, '$.warehouse_id'))"), array_map('strval', $warehouseIds)))->delete();

        $stocktakeIds = $ids(DB::table('stocktakes')->whereIn('warehouse_id', $warehouseIds));
        $transferIds = $ids(DB::table('inventory_transfers')->where(fn ($q) => $q->whereIn('from_warehouse_id', $warehouseIds)->orWhereIn('to_warehouse_id', $warehouseIds)));
        $adjustmentIds = $ids(DB::table('inventory_adjustments')->where(fn ($q) => $q->whereIn('warehouse_id', $warehouseIds)->orWhereIn('inventory_transfer_id', $transferIds)));
        $receiptIds = $ids(DB::table('inventory_receipts')->whereIn('warehouse_id', $warehouseIds));
        $inventoryIds = $ids(DB::table('inventories')->where(fn ($q) => $q->whereIn('warehouse_id', $warehouseIds)->orWhereIn('product_id', $productIds)));
        $lotIds = $ids(DB::table('lots')->whereIn('product_id', $productIds));

        DB::table('stocktake_details')->whereIn('stocktake_id', $stocktakeIds)->delete();
        DB::table('stocktakes')->whereIn('id', $stocktakeIds)->delete();
        // 取り消しの行（reversal_of_id）が元の行を指すため、取り消しの行から消す。
        DB::table('inventory_transactions')->whereIn('inventory_id', $inventoryIds)->whereNotNull('reversal_of_id')->delete();
        DB::table('inventory_transactions')->whereIn('inventory_id', $inventoryIds)->delete();
        DB::table('inventory_adjustment_details')->whereIn('inventory_adjustment_id', $adjustmentIds)->delete();
        DB::table('inventory_adjustments')->whereIn('id', $adjustmentIds)->delete();
        DB::table('inventory_transfer_details')->whereIn('inventory_transfer_id', $transferIds)->delete();
        DB::table('inventory_transfers')->whereIn('id', $transferIds)->delete();
        DB::table('inventory_receipt_details')->whereIn('inventory_receipt_id', $receiptIds)->delete();
        DB::table('inventory_receipts')->whereIn('id', $receiptIds)->delete();
        DB::table('inventories')->whereIn('id', $inventoryIds)->delete();
        DB::table('h_lots')->whereIn('lot_id', $lotIds)->delete();
        DB::table('lots')->whereIn('id', $lotIds)->delete();

        $priceIds = $ids(DB::table('prices')->where(fn ($q) => $q->whereIn('product_id', $productIds)->orWhereIn('customer_id', $customerIds)));
        $addressIds = $ids(DB::table('customer_delivery_addresses')->whereIn('customer_id', $customerIds));

        DB::table('h_prices')->whereIn('price_id', $priceIds)->delete();
        DB::table('h_customer_delivery_addresses')->whereIn('customer_delivery_address_id', $addressIds)->delete();
        DB::table('h_customers')->whereIn('customer_id', $customerIds)->delete();
        DB::table('h_products')->whereIn('product_id', $productIds)->delete();
        DB::table('h_warehouses')->whereIn('warehouse_id', $warehouseIds)->delete();
        DB::table('h_offices')->whereIn('office_id', $officeIds)->delete();
        DB::table('prices')->whereIn('id', $priceIds)->delete();
        DB::table('customer_delivery_addresses')->whereIn('id', $addressIds)->delete();
        DB::table('customers')->whereIn('id', $customerIds)->delete();
        DB::table('products')->whereIn('id', $productIds)->delete();
        DB::table('warehouses')->whereIn('id', $warehouseIds)->delete();
        DB::table('users')->whereIn('office_id', $officeIds)->update(['office_id' => null]);
        DB::table('offices')->whereIn('id', $officeIds)->delete();

        DB::table('h_role_permissions')->whereIn('role_id', $roleIds)->delete();
        DB::table('h_roles')->whereIn('role_id', $roleIds)->delete();
        DB::table('role_permissions')->whereIn('role_id', $roleIds)->delete();
        DB::table('h_user_roles')->where(fn ($q) => $q->whereIn('user_id', $userIds)->orWhereIn('role_id', $roleIds))->delete();
        DB::table('user_roles')->where(fn ($q) => $q->whereIn('user_id', $userIds)->orWhereIn('role_id', $roleIds))->delete();
        DB::table('roles')->whereIn('id', $roleIds)->delete();
        DB::table('h_users')->whereIn('user_id', $userIds)->delete();
        DB::table('users')->whereIn('id', $userIds)->delete();
    }

    // ───────────── ログイン ─────────────

    /**
     * 検証用ユーザー（ロール名で指定）でログインする。
     */
    protected function loginAsRole(Browser $browser, string $role): Browser
    {
        return $this->startFresh($browser)->visit('/login')
            ->type('email', $this->fulfillmentUsers[$role])->type('password', self::FULFILLMENT_PASSWORD)
            ->press('ログイン')->waitForText('ようこそ', 10);
    }

    // ───────────── 伝票の準備（画面と同じサービスを通す） ─────────────

    protected function orderId(string $orderNo): int
    {
        return (int) DB::table('orders')->where('order_no', $orderNo)->value('id');
    }

    protected function order(string $orderNo): Order
    {
        return Order::withoutGlobalScopes()->findOrFail($this->orderId($orderNo));
    }

    protected function orderDetailId(string $orderNo, int $lineNo): int
    {
        return (int) DB::table('order_details')->where('order_id', $this->orderId($orderNo))->where('line_no', $lineNo)->value('id');
    }

    /**
     * 受注の未引当の分を引き当てる（受注詳細の「在庫引当」と同じ処理）。
     */
    protected function allocate(string $orderNo): void
    {
        app(OrderAllocator::class)->allocate($this->orderId($orderNo), null);
    }

    /**
     * 引当の行のID（受注の行番号と、ロット番号。ロット無しは null）。
     */
    protected function allocationId(string $orderNo, int $lineNo, ?string $lotNo = null): int
    {
        return (int) InventoryAllocation::query()
            ->where('order_detail_id', $this->orderDetailId($orderNo, $lineNo))
            ->whereHas('inventory', fn ($q) => $lotNo === null ? $q->whereNull('lot_id') : $q->where('lot_id', $this->lotId($lotNo)))
            ->value('id');
    }

    /**
     * 出荷指示を登録する（受注詳細の「＋ 出荷指示」と同じ処理）。$lines は [行番号, ロット番号|null, 指示数] の並び。
     *
     * @param  array<int, array{0: int, 1: string|null, 2: string}>  $lines
     */
    protected function instruct(string $orderNo, string $warehouseCode, array $lines, ?string $plannedDate = null, ?int $deliveryAddressId = null): Shipment
    {
        $order = $this->order($orderNo);
        $quantities = [];

        foreach ($lines as [$lineNo, $lotNo, $quantity]) {
            $quantities[$this->allocationId($orderNo, $lineNo, $lotNo)] = ['quantity' => $quantity];
        }

        return app(ShipmentInstructor::class)->create($order, $this->ids[$warehouseCode], [
            'planned_shipment_date' => $plannedDate ?? now()->format('Y-m-d'), 'delivery_address_id' => $deliveryAddressId, 'note' => null, 'lines' => $quantities,
        ], $order->version, $this->adminId);
    }

    /**
     * 出荷確定する（指示どおりの数。$quantities を渡せば出荷明細の行番号 => 確定数）。
     *
     * @param  array<int, string>|null  $quantities
     */
    protected function confirmShipment(Shipment $shipment, ?array $quantities = null, ?string $date = null): void
    {
        $shipment->refresh();
        $lines = $quantities === null ? null : $shipment->details()->get()
            ->mapWithKeys(fn ($detail) => [$detail->id => ['quantity' => $quantities[$detail->line_no] ?? (string) $detail->instructed_quantity]])->all();

        app(ShipmentConfirmer::class)->confirm($shipment, $lines, $date ?? now()->format('Y-m-d'), $lines === null ? null : $shipment->version, $this->adminId);
    }

    /**
     * 返品を登録する。$lines は [出荷明細の行番号, 数, 'good'|'defective', 入れる倉庫のコード] の並び。
     *
     * @param  array<int, array{0: int, 1: string, 2: string, 3: string}>  $lines
     */
    protected function registerReturn(Shipment $shipment, array $lines, int $reason = 1, ?string $date = null): ReturnSlip
    {
        $details = $shipment->details()->get()->keyBy('line_no');

        return app(ReturnRecorder::class)->register($shipment->refresh(), [
            'return_date' => $date ?? now()->format('Y-m-d'), 'reason' => $reason, 'note' => null,
            'lines' => collect($lines)->mapWithKeys(fn (array $line) => [$details[$line[0]]->id => [
                'quantity' => $line[1], 'condition' => $line[2] === 'good' ? 1 : 2, 'warehouse_id' => $this->ids[$line[3]],
            ]])->all(),
        ], $this->adminId);
    }

    /**
     * DB へ直接用意した伝票に、値引き・備考の行を差し込む（$lineNo 以降の行を1つ後ろへずらす）。$type は 2 値引き・3 備考。
     */
    protected function insertExtraLine(string $table, string $foreignKey, int $headerId, int $lineNo, int $type, string $name, string $unitPrice = '0'): void
    {
        DB::table($table)->where($foreignKey, $headerId)->where('line_no', '>=', $lineNo)->orderByDesc('line_no')->get()
            ->each(fn ($row) => DB::table($table)->where('id', $row->id)->update(['line_no' => $row->line_no + 1]));

        DB::table($table)->insert([
            $foreignKey => $headerId, 'line_no' => $lineNo, 'detail_type' => $type, 'product_id' => null, 'product_name' => $name,
            'unit' => null, 'quantity' => $type === 2 ? '1' : '0', 'unit_price' => $unitPrice, 'discount_amount' => '0',
            'amount' => $type === 2 ? $unitPrice : '0', 'tax_category' => null, 'tax_rate' => null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    // ───────────── 画面の読み取り ─────────────

    /**
     * 見出し（カードの1行目の太字）が $title のカードの表の行（セルの文字の並び）。
     *
     * @return array<int, array<int, string>>
     */
    protected function rowsOf(Browser $browser, string $title): array
    {
        return $browser->script(sprintf(
            "const p = [...document.querySelectorAll('p')].find((el) => el.textContent.trim() === %s);
             if (!p) { return []; }
             const card = p.closest('div.overflow-hidden') ?? p.parentElement.parentElement;
             return [...card.querySelectorAll('tbody tr')].map((tr) => [...tr.querySelectorAll('td')].map((td) => td.innerText.replace(/\\s+/g, ' ').trim()));",
            json_encode($title)
        ))[0];
    }

    /**
     * 一覧の表で、$text を含む行のセルの文字の並び（無ければ空の並び）。
     *
     * @return array<int, string>
     */
    protected function listRow(Browser $browser, string $text): array
    {
        return $browser->script(sprintf(
            "const tr = [...document.querySelectorAll('tbody tr')].find((el) => el.textContent.includes(%s));
             return tr ? [...tr.querySelectorAll('td')].map((td) => td.innerText.replace(/\\s+/g, ' ').trim()) : [];",
            json_encode($text)
        ))[0];
    }

    /**
     * 詳細画面の下の操作の並び（ボタン・リンクの文字。「一覧に戻る」のある並び）。
     *
     * @return array<int, string>
     */
    protected function actionLabels(Browser $browser): array
    {
        return $browser->script(
            "const back = [...document.querySelectorAll('a')].find((el) => ['一覧に戻る', '一覧へ戻る'].includes(el.textContent.trim()));
             const box = back ? (back.closest('div.justify-between') ?? back.parentElement) : null;
             return box ? [...box.querySelectorAll('a, button')].map((el) => el.textContent.replace(/\\s+/g, ' ').trim()) : [];"
        )[0];
    }

    /**
     * 画面上部の知らせ（tone：status 通常・warning 注意・error エラー）の文。無ければ空の並び。
     *
     * @return array<int, string>
     */
    protected function alertsOf(Browser $browser, string $tone): array
    {
        $color = ['status' => '#0d9488', 'warning' => '#b45309', 'error' => '#b91c1c'][$tone];

        return $browser->script(sprintf(
            "return [...document.querySelectorAll('div.rounded-md.border')].filter((el) => el.className.includes('bg-[%s]/10')).map((el) => el.textContent.replace(/\\s+/g, ' ').trim());",
            $color
        ))[0];
    }

    /**
     * 項目名（$label）の下に出るバッジの文字と色（muted 灰・accent 青・warning amber・teal 緑・danger 赤）。バッジが無ければ文字だけ。
     *
     * @return array{text: string, tone: string|null}
     */
    protected function badgeUnder(Browser $browser, string $label): array
    {
        [$text, $class] = $browser->script(sprintf(
            "const p = [...document.querySelectorAll('p')].find((el) => el.textContent.trim() === %s);
             const box = p ? p.nextElementSibling : null; const badge = box ? box.querySelector('span') : null;
             return [box ? box.textContent.trim() : '', badge ? badge.className : ''];",
            json_encode($label)
        ))[0];

        $tone = null;

        foreach (['muted' => 'bg-[#eef1f5] text-[#8a90a0]', 'accent' => 'text-[#2563eb]', 'warning' => 'text-[#b45309]', 'teal' => 'text-[#0d9488]', 'danger' => 'text-[#b91c1c]'] as $name => $needle) {
            if (str_contains($class, $needle)) {
                $tone = $name;
                break;
            }
        }

        return ['text' => $text, 'tone' => $tone];
    }

    /**
     * 見出しが $title のカードの表で、$row 番目（0 から）の行にある $label のボタン・リンクを押す。
     * 確認ダイアログを出すボタンもあるため、スクリプトでは押さず、印を付けてから Dusk で押す。
     */
    protected function clickInRow(Browser $browser, string $title, int $row, string $label): Browser
    {
        $browser->script(sprintf(
            "document.querySelectorAll('[data-dusk-target]').forEach((el) => el.removeAttribute('data-dusk-target'));
             const p = [...document.querySelectorAll('p')].find((el) => el.textContent.trim() === %s);
             const card = p.closest('div.overflow-hidden') ?? p.parentElement.parentElement;
             const tr = card.querySelectorAll('tbody tr')[%d];
             [...tr.querySelectorAll('a, button')].find((el) => el.textContent.trim() === %s).setAttribute('data-dusk-target', '1');",
            json_encode($title),
            $row,
            json_encode($label)
        ));

        return $browser->click('[data-dusk-target="1"]');
    }

    /**
     * 一覧の表で、$text を含む行の $label のボタン・リンク（「詳細」など）を押す。
     */
    protected function clickInListRow(Browser $browser, string $text, string $label): Browser
    {
        $browser->script(sprintf(
            "document.querySelectorAll('[data-dusk-target]').forEach((el) => el.removeAttribute('data-dusk-target'));
             const tr = [...document.querySelectorAll('tbody tr')].find((el) => el.textContent.includes(%s));
             [...tr.querySelectorAll('a, button')].find((el) => el.textContent.trim() === %s).setAttribute('data-dusk-target', '1');",
            json_encode($text),
            json_encode($label)
        ));

        return $browser->click('[data-dusk-target="1"]');
    }

    /**
     * 在庫詳細の入出庫履歴の行（セルを「 | 」でつなぎ、空白を除いた文字。例「+5.00袋（引当）」で探せる）。
     *
     * @return array<int, string>
     */
    protected function historyRows(Browser $browser): array
    {
        return array_map(fn (array $row) => str_replace(' ', '', implode('|', $row)), $this->rowsOf($browser, '入出庫履歴'));
    }

    /**
     * セレクトの値を変えて input・change を送る（空の選択肢を選ぶときにも使う）。
     */
    protected function setSelectValue(Browser $browser, string $selector, string $value): void
    {
        $browser->script(sprintf(
            "const s = document.querySelector(%s); s.value = %s; s.dispatchEvent(new Event('input', { bubbles: true })); s.dispatchEvent(new Event('change', { bubbles: true }));",
            json_encode($selector),
            json_encode($value)
        ));
        $browser->pause(150);
    }

    /**
     * 確認ダイアログが出ていれば OK を押す（得意先を変えたときの単価の取り直しなど、出るかどうかが入力による確認）。
     */
    protected function acceptDialogIfOpen(Browser $browser): void
    {
        $browser->pause(300);

        try {
            $browser->driver->switchTo()->alert()->accept();
            $browser->pause(300);
        } catch (\Facebook\WebDriver\Exception\NoSuchAlertException) {
            // 出ていなければ何もしない
        }
    }

    /**
     * 画面の選択肢に無い値をセレクトに入れる（選択肢を1つ足して選ぶ）。「直接送信」で、サーバーが拒否することを確かめる。
     */
    protected function forceSelectValue(Browser $browser, string $selector, string $value): void
    {
        $browser->script(sprintf(
            "const s = document.querySelector(%s); const o = document.createElement('option'); o.value = %s; o.textContent = 'ZZ直接'; s.appendChild(o);
             s.value = %s; s.dispatchEvent(new Event('input', { bubbles: true })); s.dispatchEvent(new Event('change', { bubbles: true }));",
            json_encode($selector),
            json_encode($value),
            json_encode($value)
        ));
    }

    /**
     * セレクトの選択肢の文字（$selector は CSS セレクタ）。
     *
     * @return array<int, string>
     */
    protected function optionTexts(Browser $browser, string $selector): array
    {
        return $browser->script(sprintf(
            'return [...document.querySelectorAll(%s)].map((o) => o.textContent.trim());',
            json_encode($selector.' option')
        ))[0];
    }

    protected function allocatedOf(string $warehouseCode, string $productCode, ?string $lotNo = null): ?string
    {
        $id = $this->inventoryId($warehouseCode, $productCode, $lotNo);

        return $id === null ? null : (string) DB::table('inventories')->where('id', $id)->value('allocated_quantity');
    }

    /**
     * 受注明細の数（引当数・出荷済数・打切数）。
     *
     * @return array{allocated: string, shipped: string, closed: string}
     */
    protected function lineQuantities(string $orderNo, int $lineNo): array
    {
        $row = DB::table('order_details')->where('id', $this->orderDetailId($orderNo, $lineNo))->first();

        return ['allocated' => (string) $row->allocated_quantity, 'shipped' => (string) $row->shipped_quantity, 'closed' => (string) $row->closed_quantity];
    }
}
