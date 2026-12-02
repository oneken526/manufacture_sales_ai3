<?php

namespace Tests\Browser\Concerns;

use App\Enums\TaxCategory;
use App\Enums\WarehouseType;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * 004a の Dusk テストの検証用データ（テストケース一覧「検証データ」）。
 *
 * 倉庫 ZZW401〜ZZW406・商品 ZZP401〜ZZP406 を作り、テストの前後で、それらにぶら下がる伝票・在庫の行・履歴・ロット・
 * マスタの履歴を物理削除する（4つの伝票は削除の操作を持たないため）。開発データ（WH0001〜WH0004 など）には触らない。
 * 使用データの準備（入庫・在庫調整・移動・棚卸）は、画面と同じサービスを通して作る。
 * 画面の操作の補助（コンボボックス・日付の欄・直接の送信）は OperatesFormControls に切り出した（2026-11-22。003 の Dusk と共通）。
 * 使用データの準備（入庫・在庫調整・移動・棚卸）とユーザーの用意は PreparesStockMovements に切り出した（2026-11-29。004b の Dusk と共通）。
 * 後始末で消すユーザーは 004a のもの（INVENTORY_VERIFICATION_EMAILS）だけにした（2026-11-29。以前は zz- で始まる全ユーザーで、
 * 003・004b の検証用ユーザーが伝票から参照されたまま残っていると外部キーで止まった）。
 */
trait InventoryVerificationData
{
    use OperatesFormControls, PreparesStockMovements;

    /** 004a の Dusk が作るユーザー（後始末で消すのはこれだけ。003・004b の検証用ユーザーを巻き込まない）。 */
    protected const INVENTORY_VERIFICATION_EMAILS = ['zz-sales@example.com', 'zz-warehouse@example.com'];

    protected function setUpInventoryVerificationData(): void
    {
        $this->purgeInventoryVerificationData();

        $admin = User::withoutGlobalScopes()->where('email', 'admin@example.com')->firstOrFail();
        Auth::setUser($admin);
        $this->adminId = $admin->id;
        $this->companyId = $admin->company_id;

        foreach ([
            ['ZZW401', 'ZZ検証倉庫A', WarehouseType::Normal],
            ['ZZW402', 'ZZ検証倉庫B', WarehouseType::Normal],
            ['ZZW403', 'ZZ検証不良品倉庫', WarehouseType::Defective],
            ['ZZW404', 'ZZ検証棚卸倉庫', WarehouseType::Normal],
            ['ZZW405', 'ZZ検証倉庫_参照あり', WarehouseType::Normal],
            ['ZZW406', 'ZZ検証倉庫_参照なし', WarehouseType::Normal],
        ] as [$code, $name, $type]) {
            $warehouse = new Warehouse;
            $warehouse->company_id = $this->companyId;
            $warehouse->office_id = null;
            $warehouse->code = $code;
            $warehouse->name = $name;
            $warehouse->warehouse_type = $type;
            $warehouse->is_active = true;
            $warehouse->save();
            $this->warehouses[$code] = $warehouse;
        }

        foreach ([
            // コード, 名称, 単位, ロット管理, 期限必須, 間近の日数, 量り売り
            ['ZZP401', 'ZZ検証ロット商品', '袋', true, true, 10, false],
            ['ZZP402', 'ZZ検証商品', '個', false, false, null, false],
            ['ZZP403', 'ZZ検証量り売り', 'kg', true, false, null, true],
            ['ZZP405', 'ZZ検証商品_参照あり', '個', false, false, null, false],
            ['ZZP406', 'ZZ検証商品_参照なし', '個', false, false, null, false],
        ] as [$code, $name, $unit, $lot, $expiry, $days, $weight]) {
            $product = new Product;
            $product->company_id = $this->companyId;
            $product->code = $code;
            $product->name = $name;
            $product->unit = $unit;
            $product->tax_category = TaxCategory::Standard;
            $product->is_sold_by_weight = $weight;
            $product->is_lot_managed = $lot;
            $product->expiry_required = $expiry;
            $product->expiry_warning_days = $days;
            $product->is_active = true;
            $product->save();
            $this->products[$code] = $product;
        }
    }

    protected function purgeInventoryVerificationData(): void
    {
        $warehouseIds = DB::table('warehouses')->where('code', 'like', 'ZZW4%')->pluck('id')->all();
        $productIds = DB::table('products')->where('code', 'like', 'ZZP4%')->pluck('id')->all();
        $userIds = DB::table('users')->whereIn('email', self::INVENTORY_VERIFICATION_EMAILS)->pluck('id')->all();
        $none = [0];

        $stocktakeIds = DB::table('stocktakes')->whereIn('warehouse_id', $warehouseIds ?: $none)->pluck('id')->all();
        $transferIds = DB::table('inventory_transfers')
            ->where(fn ($q) => $q->whereIn('from_warehouse_id', $warehouseIds ?: $none)->orWhereIn('to_warehouse_id', $warehouseIds ?: $none))
            ->pluck('id')->all();
        $adjustmentIds = DB::table('inventory_adjustments')
            ->where(fn ($q) => $q->whereIn('warehouse_id', $warehouseIds ?: $none)->orWhereIn('inventory_transfer_id', $transferIds ?: $none))
            ->pluck('id')->all();
        $receiptIds = DB::table('inventory_receipts')->whereIn('warehouse_id', $warehouseIds ?: $none)->pluck('id')->all();
        $inventoryIds = DB::table('inventories')
            ->where(fn ($q) => $q->whereIn('warehouse_id', $warehouseIds ?: $none)->orWhereIn('product_id', $productIds ?: $none))
            ->pluck('id')->all();
        $lotIds = DB::table('lots')->whereIn('product_id', $productIds ?: $none)->pluck('id')->all();

        DB::table('stocktake_details')->whereIn('stocktake_id', $stocktakeIds ?: $none)->delete();
        DB::table('stocktakes')->whereIn('id', $stocktakeIds ?: $none)->delete();
        // 取り消しの行（reversal_of_id）が元の行を指すため、取り消しの行から消す。
        DB::table('inventory_transactions')->whereIn('inventory_id', $inventoryIds ?: $none)->whereNotNull('reversal_of_id')->delete();
        DB::table('inventory_transactions')->whereIn('inventory_id', $inventoryIds ?: $none)->delete();
        DB::table('inventory_adjustment_details')->whereIn('inventory_adjustment_id', $adjustmentIds ?: $none)->delete();
        DB::table('inventory_adjustments')->whereIn('id', $adjustmentIds ?: $none)->delete();
        DB::table('inventory_transfer_details')->whereIn('inventory_transfer_id', $transferIds ?: $none)->delete();
        DB::table('inventory_transfers')->whereIn('id', $transferIds ?: $none)->delete();
        DB::table('inventory_receipt_details')->whereIn('inventory_receipt_id', $receiptIds ?: $none)->delete();
        DB::table('inventory_receipts')->whereIn('id', $receiptIds ?: $none)->delete();
        DB::table('inventories')->whereIn('id', $inventoryIds ?: $none)->delete();
        DB::table('h_lots')->whereIn('lot_id', $lotIds ?: $none)->delete();
        DB::table('lots')->whereIn('id', $lotIds ?: $none)->delete();
        DB::table('prices')->whereIn('product_id', $productIds ?: $none)->delete();
        DB::table('h_products')->whereIn('product_id', $productIds ?: $none)->delete();
        DB::table('products')->whereIn('id', $productIds ?: $none)->delete();
        DB::table('h_warehouses')->whereIn('warehouse_id', $warehouseIds ?: $none)->delete();
        DB::table('warehouses')->whereIn('id', $warehouseIds ?: $none)->delete();

        if ($userIds !== []) {
            DB::table('h_user_roles')->whereIn('user_id', $userIds)->orWhereIn('changed_by', $userIds)->delete();
            DB::table('h_users')->whereIn('user_id', $userIds)->orWhereIn('changed_by', $userIds)->delete();
            DB::table('user_roles')->whereIn('user_id', $userIds)->delete();
            DB::table('users')->whereIn('id', $userIds)->delete();
        }
    }
}
