<?php

namespace Tests\Browser\Concerns;

use App\Enums\AdjustmentReason;
use App\Enums\ReceiptType;
use App\Models\InventoryAdjustment;
use App\Models\InventoryReceipt;
use App\Models\InventoryTransfer;
use App\Models\Lot;
use App\Models\Product;
use App\Models\Stocktake;
use App\Models\Warehouse;
use App\Services\Inventory\AdjustmentRecorder;
use App\Services\Inventory\InventoryReceiptRecorder;
use App\Services\Inventory\InventoryTransferRecorder;
use App\Services\Inventory\StocktakeRecorder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Dusk の使用データの準備（入庫・在庫調整・移動・棚卸を、画面と同じサービスを通して作る）と、検証用ユーザーの用意。
 *
 * 004a の InventoryVerificationData に書いていたものを、004b の Dusk（FulfillmentVerificationData）でも使うため
 * 2026-11-29 に切り出した。使う側は $warehouses・$products（コード => モデル）・$companyId・$adminId を入れておく。
 * $adminId は InsertsSalesDocuments にも同じ形で宣言してあり、両方を使うクラスでも1つのプロパティになる。
 */
trait PreparesStockMovements
{
    protected int $adminId;

    protected int $companyId;

    /** @var array<string, Warehouse> */
    protected array $warehouses = [];

    /** @var array<string, Product> */
    protected array $products = [];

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

    /**
     * 初期のロール（会社に属さないロール）を1つ持つ検証用ユーザーを作る。名前は「ZZ検証」＋ロール名。
     */
    protected function createZzUser(string $roleName, string $email, bool $isStaff = false): int
    {
        $userId = DB::table('users')->insertGetId([
            'company_id' => $this->companyId, 'name' => 'ZZ検証'.$roleName, 'email' => $email,
            'password' => Hash::make('password'), 'is_active' => true, 'is_staff' => $isStaff,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('user_roles')->insert([
            'user_id' => $userId,
            'role_id' => DB::table('roles')->whereNull('company_id')->where('name', $roleName)->value('id'),
            'created_at' => now(),
        ]);

        return $userId;
    }
}
