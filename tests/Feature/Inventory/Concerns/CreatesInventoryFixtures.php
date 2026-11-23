<?php

namespace Tests\Feature\Inventory\Concerns;

use App\Enums\PermissionCode;
use App\Enums\StocktakeStatus;
use App\Enums\TaxCategory;
use App\Enums\WarehouseType;
use App\Models\Lot;
use App\Models\Product;
use App\Models\Stocktake;
use App\Models\User;
use App\Models\Warehouse;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * 004a の Feature テストの共通の準備（会社・ユーザー・権限・倉庫・商品・ロット・棚卸）。
 *
 * 会社と最初のユーザーは相互に依存するため、DatabaseSeeder と同じく会社は直接入れる。
 * 倉庫・商品などは画面と同じく Eloquent で作り、変更の履歴（h_*）も残す（実行者はログイン中のユーザー）。
 */
trait CreatesInventoryFixtures
{
    protected User $user;

    protected int $companyId;

    protected function setUpCompanyAndUser(array $permissions = []): void
    {
        $this->companyId = DB::table('companies')->insertGetId([
            'code' => 'CO0001', 'name' => 'テスト株式会社', 'is_group_company' => false, 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->user = User::withoutEvents(fn () => User::factory()->create(['company_id' => $this->companyId]));

        if ($permissions !== []) {
            $this->grantPermissions($this->user, $permissions);
        }

        $this->actingAs($this->user);
    }

    /**
     * @param  array<int, PermissionCode>  $permissions
     */
    protected function grantPermissions(User $user, array $permissions): void
    {
        $roleId = DB::table('roles')->insertGetId([
            'company_id' => $this->companyId, 'name' => 'テストロール'.$user->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach ($permissions as $permission) {
            $permissionId = DB::table('permissions')->where('name', $permission->value)->value('id')
                ?? DB::table('permissions')->insertGetId(['name' => $permission->value, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now()]);
        }

        DB::table('user_roles')->insert(['user_id' => $user->id, 'role_id' => $roleId, 'created_at' => now()]);
    }

    protected function makeWarehouse(string $code, string $name, WarehouseType $type = WarehouseType::Normal, bool $active = true): Warehouse
    {
        $warehouse = new Warehouse;
        $warehouse->company_id = $this->companyId;
        $warehouse->code = $code;
        $warehouse->name = $name;
        $warehouse->warehouse_type = $type;
        $warehouse->is_active = $active;
        $warehouse->save();

        return $warehouse->refresh();
    }

    protected function makeProduct(string $code, string $name, bool $lotManaged = false, bool $expiryRequired = false, bool $soldByWeight = false): Product
    {
        $product = new Product;
        $product->company_id = $this->companyId;
        $product->code = $code;
        $product->name = $name;
        $product->unit = '個';
        $product->tax_category = TaxCategory::Standard;
        $product->is_sold_by_weight = $soldByWeight;
        $product->is_lot_managed = $lotManaged;
        $product->expiry_required = $lotManaged && $expiryRequired;
        $product->is_active = true;
        $product->save();

        return $product->refresh();
    }

    protected function makeLot(Product $product, string $lotNo, ?string $expiryDate = '2027-03-31', ?string $manufacturedDate = null): Lot
    {
        $lot = new Lot;
        $lot->company_id = $this->companyId;
        $lot->product_id = $product->id;
        $lot->lot_no = $lotNo;
        $lot->expiry_date = $expiryDate;
        $lot->manufactured_date = $manufacturedDate;
        $lot->first_received_date = '2026-11-16';
        $lot->save();

        return $lot;
    }

    protected function makeStocktake(Warehouse $warehouse, StocktakeStatus $status, string $date = '2026-11-16', ?string $confirmedAt = null): Stocktake
    {
        $stocktake = new Stocktake;
        $stocktake->company_id = $this->companyId;
        $stocktake->warehouse_id = $warehouse->id;
        $stocktake->stocktake_date = $date;
        $stocktake->status = $status;
        $stocktake->started_by = $this->user->id;
        $stocktake->confirmed_by = $confirmedAt === null ? null : $this->user->id;
        $stocktake->confirmed_at = $confirmedAt;
        $stocktake->saveWithDocumentNumber(CarbonImmutable::parse($date));

        return $stocktake;
    }
}
