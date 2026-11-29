<?php

namespace Database\Seeders;

use App\Enums\PermissionCode;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RolePermission;
use Illuminate\Database\Seeder;

/**
 * 全社共通ロール（company_id = null）と、各ロールへの権限割り当てを作成する。
 *
 * UIからは自社ロールしか作れず、全社共通ロールはこのシーダー経由のみで作られる（001 spec Q1）。
 * また全社共通ロールは画面から削除できない（RoleControllerが拒否する）ため、
 * **003以降で確実に使うことが機能グループ単位で確定しているロールだけ**をここに置く。
 * それ以外は各社がロール管理画面から自社ロールとして作る（002 spec S6 / issues done D9）。
 *
 * 実行前にAuth::setUser()等で実行者（changed_by）を設定しておくこと。
 */
class RoleSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->roleDefinitions() as $name => $definition) {
            $role = $this->sharedRole($name, $definition['description']);

            $this->grantPermissions($role, $definition['permissions']);
        }
    }

    /**
     * ロールごとの説明と、002時点で割り当てる権限。
     *
     * 営業マネージャーは「営業担当＋α」であり、007で部長へ権限が増える見込みもあるため、
     * ロールごとに権限をベタ書きせず共通の配列へ差分を足す形にする（更新漏れを防ぐため）。
     *
     * @return array<string, array{description: string, permissions: array<int, PermissionCode>}>
     */
    private function roleDefinitions(): array
    {
        // 営業担当の権限。得意先は作成・更新まで行い、削除はマネージャーに限る。
        // 商品・価格・在庫は参照のみ（価格の変更は値引きの統制に関わるためマネージャー以上）。
        $salesStaff = [
            PermissionCode::CustomerView,
            PermissionCode::CustomerCreate,
            PermissionCode::CustomerUpdate,
            PermissionCode::ProductView,
            PermissionCode::PriceView,
            PermissionCode::InventoryView,
            // 003 見積。作成・更新は営業担当が行い、削除はマネージャーに限る。
            PermissionCode::QuotationView,
            PermissionCode::QuotationCreate,
            PermissionCode::QuotationUpdate,
            // 003 受注。見積と同じく作成・更新は営業担当、削除はマネージャーに限る。
            PermissionCode::OrderView,
            PermissionCode::OrderCreate,
            PermissionCode::OrderUpdate,
            // 004b 出荷・在庫引当。営業は引当と出荷指示まで（出荷確定・返品は倉庫。004b design.html S14 / D11）。
            PermissionCode::AllocationExecute,
            PermissionCode::ShipmentView,
            PermissionCode::ShipmentInstruct,
            PermissionCode::ReturnView,
        ];

        return [
            'システム管理者' => [
                'description' => '全機能にアクセス可能な管理者ロール',
                // 拠点・倉庫・会社の管理（company.manage_allを含む）はこのロールのみに与える。
                'permissions' => PermissionCode::cases(),
            ],
            '営業担当' => [
                'description' => '一般の営業担当者ロール',
                'permissions' => $salesStaff,
            ],
            '営業マネージャー' => [
                'description' => '承認者を兼ねる営業マネージャーロール',
                'permissions' => array_merge($salesStaff, [
                    PermissionCode::CustomerDelete,
                    PermissionCode::PriceCreate,
                    PermissionCode::PriceUpdate,
                    PermissionCode::QuotationDelete,
                    PermissionCode::OrderDelete,
                    // 004b：一括引当はマネージャーから（004b design.html S14）。
                    PermissionCode::AllocationBatch,
                ]),
            ],
            '経理担当' => [
                'description' => '請求・入金を担当するロール',
                // 請求・入金の機能は005で実装するため、002時点では参照のみ。
                'permissions' => [
                    PermissionCode::CustomerView,
                    PermissionCode::PriceView,
                    // 請求・入金は005だが、請求の元になる受注は003時点から参照できるようにする。
                    PermissionCode::OrderView,
                    // 004b：請求の元になる出荷と、赤伝の元になる返品の参照（004b design.html S14）。
                    PermissionCode::ShipmentView,
                    PermissionCode::ReturnView,
                ],
            ],
            '倉庫担当' => [
                'description' => '出荷・在庫を担当するロール',
                // 004a：入庫・在庫調整・移動・棚卸・ロットの期限の訂正（inventory.update）と、商品・倉庫の参照。
                // 004b：引当（受注詳細・一括）・出荷確定・返品。出荷指示と受注の更新（打ち切り・作成中へ戻す・キャンセル）は
                // 持たない（004b design.html S14 / D11）。
                'permissions' => [
                    PermissionCode::InventoryView,
                    PermissionCode::InventoryUpdate,
                    PermissionCode::ProductView,
                    PermissionCode::WarehouseView,
                    // 引当の対象になる受注は003時点から参照できるようにしてある。
                    PermissionCode::OrderView,
                    PermissionCode::AllocationExecute,
                    PermissionCode::AllocationBatch,
                    PermissionCode::ShipmentView,
                    PermissionCode::ShipmentConfirm,
                    PermissionCode::ReturnView,
                    PermissionCode::ReturnCreate,
                ],
            ],
            '部長' => [
                'description' => '承認段階を表すロール（職能は持たない。経理部長等は職能ロールとの兼務で表す）',
                // 002時点では権限0件。これは実装漏れではなく仕様どおりの状態で、
                // このロールだけを持つユーザーは全画面403になる。
                // 承認権限は007（承認ワークフロー）でapproval_authoritiesとともに付与する。
                'permissions' => [],
            ],
        ];
    }

    /**
     * 全社共通ロール（company_id = null）を冪等に作成する。
     *
     * company_idはRoleの$fillableに含めていない（他社IDの一括代入を防ぐため）ので、
     * firstOrCreate等の一括代入ではなく明示的に代入する。
     */
    private function sharedRole(string $name, string $description): Role
    {
        $role = Role::whereNull('company_id')->where('name', $name)->first() ?? new Role();

        $role->company_id = null;
        $role->name = $name;
        $role->description = $description;
        $role->save();

        return $role;
    }

    /**
     * 権限を付与する。RolePermission::grant()がfirstOrCreateのため、再実行しても重複しない。
     *
     * @param  array<int, PermissionCode>  $codes
     */
    private function grantPermissions(Role $role, array $codes): void
    {
        foreach ($codes as $code) {
            $permission = Permission::where('name', $code->value)->firstOrFail();

            RolePermission::grant($role->id, $permission->id);
        }
    }
}
