<?php

namespace Tests\Browser\Concerns;

use App\Enums\AdjustmentReason;
use App\Enums\ReceiptType;
use App\Enums\WarehouseType;
use App\Models\InventoryAdjustment;
use App\Models\InventoryReceipt;
use App\Models\InventoryTransfer;
use App\Models\Lot;
use App\Models\Product;
use App\Models\Stocktake;
use App\Models\User;
use App\Models\Warehouse;
use App\Enums\TaxCategory;
use App\Services\Inventory\AdjustmentRecorder;
use App\Services\Inventory\InventoryReceiptRecorder;
use App\Services\Inventory\InventoryTransferRecorder;
use App\Services\Inventory\StocktakeRecorder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * 004a の Dusk テストの検証用データ（テストケース一覧「検証データ」）。
 *
 * 倉庫 ZZW401〜ZZW406・商品 ZZP401〜ZZP406 を作り、テストの前後で、それらにぶら下がる伝票・在庫の行・履歴・ロット・
 * マスタの履歴を物理削除する（4つの伝票は削除の操作を持たないため）。開発データ（WH0001〜WH0004 など）には触らない。
 * 使用データの準備（入庫・在庫調整・移動・棚卸）は、画面と同じサービスを通して作る。
 * 画面の操作の補助（コンボボックス・日付の欄・直接の送信）は OperatesFormControls に切り出した（2026-11-22。003 の Dusk と共通）。
 */
trait InventoryVerificationData
{
    use OperatesFormControls;

    protected int $adminId;

    protected int $companyId;

    /** @var array<string, Warehouse> */
    protected array $warehouses = [];

    /** @var array<string, Product> */
    protected array $products = [];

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
        $userIds = DB::table('users')->where('email', 'like', 'zz-%@example.com')->pluck('id')->all();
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

    /**
     * 入庫（使用データの準備）。明細は [商品コード, 数, ロット番号, 賞味期限の本日からの日数]。
     *
     * @param  array<int, array{0: string, 1: string, 2?: string|null, 3?: int|null}>  $rows
     */
    protected function prepareReceipt(string $warehouseCode, array $rows, ?string $date = null): InventoryReceipt
    {
        return app(InventoryReceiptRecorder::class)->register([
            'receipt_date' => $date ?? now()->format('Y-m-d'),
            'warehouse_id' => $this->warehouses[$warehouseCode]->id,
            'receipt_type' => ReceiptType::Purchase->value,
            'note' => 'ZZ検証の準備',
            'details' => array_map(fn (array $row) => [
                'product_id' => $this->products[$row[0]]->id,
                'quantity' => $row[1],
                'lot_no' => $row[2] ?? null,
                'expiry_date' => isset($row[3]) ? now()->addDays($row[3])->format('Y-m-d') : null,
                'manufactured_date' => null,
            ], $rows),
        ], $this->companyId, $this->adminId);
    }

    /**
     * 在庫調整（使用データの準備）。明細は [商品コード, 'increase'|'decrease', 数, ロット番号]。
     *
     * @param  array<int, array{0: string, 1: string, 2: string, 3?: string|null}>  $rows
     */
    protected function prepareAdjustment(string $warehouseCode, AdjustmentReason $reason, array $rows): InventoryAdjustment
    {
        return app(AdjustmentRecorder::class)->register([
            'adjustment_date' => now()->format('Y-m-d'),
            'warehouse_id' => $this->warehouses[$warehouseCode]->id,
            'reason' => $reason->value,
            'note' => 'ZZ検証の準備',
            'details' => array_map(fn (array $row) => [
                'product_id' => $this->products[$row[0]]->id,
                'lot_id' => isset($row[3]) ? $this->lotId($row[3]) : null,
                'direction' => $row[1],
                'quantity' => $row[2],
            ], $rows),
        ], $this->companyId, $this->adminId);
    }

    /**
     * 移動の出庫（使用データの準備）。明細は [商品コード, 数, ロット番号]。
     *
     * @param  array<int, array{0: string, 1: string, 2?: string|null}>  $rows
     */
    protected function prepareTransfer(string $from, string $to, array $rows): InventoryTransfer
    {
        return app(InventoryTransferRecorder::class)->register([
            'transfer_date' => now()->format('Y-m-d'),
            'from_warehouse_id' => $this->warehouses[$from]->id,
            'to_warehouse_id' => $this->warehouses[$to]->id,
            'note' => 'ZZ検証の準備',
            'details' => array_map(fn (array $row) => [
                'product_id' => $this->products[$row[0]]->id,
                'lot_id' => isset($row[2]) ? $this->lotId($row[2]) : null,
                'quantity' => $row[1],
            ], $rows),
        ], $this->companyId, $this->adminId);
    }

    /**
     * 着いた数＝出した数で着荷確定する（使用データの準備）。
     */
    protected function prepareArrival(InventoryTransfer $transfer): void
    {
        $transfer->refresh();

        app(InventoryTransferRecorder::class)->arrive($transfer, [
            'version' => $transfer->version,
            'arrival_date' => now()->format('Y-m-d'),
            'details' => $transfer->details->mapWithKeys(fn ($detail) => [$detail->id => [
                'arrived_quantity' => (string) $detail->quantity,
                'shortage_reason' => null,
            ]])->all(),
        ], $this->adminId);
    }

    protected function prepareStocktake(string $warehouseCode): Stocktake
    {
        return app(StocktakeRecorder::class)->start($this->warehouses[$warehouseCode]->id, 'ZZ検証の準備', $this->companyId, $this->adminId)->load('details');
    }

    /**
     * 帳簿の数のとおりに数えて確定する（使用データの準備）。
     */
    protected function confirmStocktakeAsBook(Stocktake $stocktake): void
    {
        $recorder = app(StocktakeRecorder::class);
        $stocktake->load('details');
        $recorder->saveCounts($stocktake, ['rows' => $stocktake->details->mapWithKeys(fn ($detail) => [
            $detail->id => ['counted_quantity' => (string) $detail->book_quantity],
        ])->all()], $this->adminId);
        $recorder->confirm($stocktake->refresh(), $stocktake->version, $this->adminId);
    }

    protected function lotId(string $lotNo): int
    {
        return (int) Lot::withoutGlobalScopes()->whereIn('product_id', array_map(fn ($p) => $p->id, $this->products))->where('lot_no', $lotNo)->value('id');
    }

    protected function inventoryId(string $warehouseCode, string $productCode, ?string $lotNo = null): ?int
    {
        $id = DB::table('inventories')
            ->where('warehouse_id', $this->warehouses[$warehouseCode]->id)
            ->where('product_id', $this->products[$productCode]->id)
            ->where('lot_key', $lotNo === null ? 0 : $this->lotId($lotNo))
            ->value('id');

        return $id === null ? null : (int) $id;
    }

    protected function stockOf(string $warehouseCode, string $productCode, ?string $lotNo = null): ?string
    {
        $id = $this->inventoryId($warehouseCode, $productCode, $lotNo);

        return $id === null ? null : (string) DB::table('inventories')->where('id', $id)->value('actual_quantity');
    }

    protected function createZzUser(string $roleName, string $email): void
    {
        $userId = DB::table('users')->insertGetId([
            'company_id' => $this->companyId, 'name' => 'ZZ検証'.$roleName, 'email' => $email,
            'password' => Hash::make('password'), 'is_active' => true, 'is_staff' => false,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('user_roles')->insert([
            'user_id' => $userId,
            'role_id' => DB::table('roles')->whereNull('company_id')->where('name', $roleName)->value('id'),
            'created_at' => now(),
        ]);
    }
}
