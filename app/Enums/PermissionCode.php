<?php

namespace App\Enums;

/**
 * 権限コードの一覧。命名規則は `{リソース}.{操作}`。
 *
 * ここではコード側を正とし、PermissionSeederでpermissionsテーブルへ同期する。
 * 002以降で使う権限コードは、各グループの実装時にこのenumへ追加する
 * （001の時点では先回りして定義しない）。
 */
enum PermissionCode: string
{
    case UserView = 'user.view';
    case UserCreate = 'user.create';
    case UserUpdate = 'user.update';
    case UserDelete = 'user.delete';

    case RoleView = 'role.view';
    case RoleCreate = 'role.create';
    case RoleUpdate = 'role.update';
    case RoleDelete = 'role.delete';

    case PermissionView = 'permission.view';

    // --- 002 マスタ管理（フェーズ1: 組織系マスタ） ---

    // 会社マスタだけは操作の粒度が他と異なる。自社スコープでは会社は1件しか無く新規作成・削除が
    // 存在しないため、create/update/deleteではなく view / manage / manage_all の3段とする。
    case CompanyView = 'company.view';
    case CompanyManage = 'company.manage';
    case CompanyManageAll = 'company.manage_all';

    case OfficeView = 'office.view';
    case OfficeCreate = 'office.create';
    case OfficeUpdate = 'office.update';
    case OfficeDelete = 'office.delete';

    case WarehouseView = 'warehouse.view';
    case WarehouseCreate = 'warehouse.create';
    case WarehouseUpdate = 'warehouse.update';
    case WarehouseDelete = 'warehouse.delete';

    // --- 002 マスタ管理（フェーズ2: 得意先マスタ） ---

    // 納品先（customer_delivery_addresses）の操作も得意先の権限で判定する。
    // 納品先は得意先に従属するデータであり、別々に権限を割り当てる要件が無いため。
    case CustomerView = 'customer.view';
    case CustomerCreate = 'customer.create';
    case CustomerUpdate = 'customer.update';
    case CustomerDelete = 'customer.delete';

    // --- 002 マスタ管理（フェーズ3: 商品マスタ） ---

    case ProductView = 'product.view';
    case ProductCreate = 'product.create';
    case ProductUpdate = 'product.update';
    case ProductDelete = 'product.delete';

    // --- 002 マスタ管理（フェーズ4: 価格マスタ） ---

    case PriceView = 'price.view';
    case PriceCreate = 'price.create';
    case PriceUpdate = 'price.update';
    case PriceDelete = 'price.delete';

    // --- 002 マスタ管理（フェーズ5: 在庫の参照） / 004a 在庫管理 ---

    // 004a で在庫レコードの手動作成・削除をやめ（004a D12）、inventory.create / inventory.delete を消した。
    // 在庫の数を変える操作（入庫・在庫調整・移動・棚卸・ロットの期限の訂正）は inventory.update の1つにまとめる
    // （004a D11）。DB に残った2つの権限の行は、マイグレーションで論理削除している。
    case InventoryView = 'inventory.view';
    case InventoryUpdate = 'inventory.update';

    // --- 003 販売管理（フェーズ2: 見積） ---

    // 複製は専用の権限を作らず quotation.create で判定する（新しい見積を1件作る操作のため）。
    // 提示・失注・作成中へ戻すといったステータス変更は quotation.update で判定する。
    case QuotationView = 'quotation.view';
    case QuotationCreate = 'quotation.create';
    case QuotationUpdate = 'quotation.update';
    case QuotationDelete = 'quotation.delete';

    // --- 003 販売管理（フェーズ3: 受注） ---

    // 受注確定・作成中へ戻す・キャンセルといったステータス変更は order.update で判定する。
    // 004b の打ち切り（受注残を閉じる）も order.update に含める（004b D11）。請求は005が別の権限を追加する。
    case OrderView = 'order.view';
    case OrderCreate = 'order.create';
    case OrderUpdate = 'order.update';
    case OrderDelete = 'order.delete';

    // --- 004b 出荷・在庫引当 ---

    // 操作ごとに分ける（004b D11）。営業（引当・出荷指示）と倉庫（出荷確定・返品）で仕事が分かれるため、
    // inventory.update のように1つにまとめない。在庫引当は参照の権限を持たない（受注詳細の中の操作のため）。
    case AllocationExecute = 'allocation.execute';
    case AllocationBatch = 'allocation.batch';
    case ShipmentView = 'shipment.view';
    case ShipmentInstruct = 'shipment.instruct';
    case ShipmentConfirm = 'shipment.confirm';
    case ReturnView = 'return.view';
    case ReturnCreate = 'return.create';

    public function description(): string
    {
        return match ($this) {
            self::UserView => 'ユーザーの参照',
            self::UserCreate => 'ユーザーの新規作成',
            self::UserUpdate => 'ユーザーの更新',
            self::UserDelete => 'ユーザーの削除',
            self::RoleView => 'ロールの参照',
            self::RoleCreate => 'ロールの新規作成',
            self::RoleUpdate => 'ロールの更新',
            self::RoleDelete => 'ロールの削除',
            self::PermissionView => '権限一覧の参照',
            self::CompanyView => '自社の会社情報の参照',
            self::CompanyManage => '自社の会社情報の編集',
            self::CompanyManageAll => '全会社の参照・新規作成・編集・削除',
            self::OfficeView => '拠点の参照',
            self::OfficeCreate => '拠点の新規作成',
            self::OfficeUpdate => '拠点の更新',
            self::OfficeDelete => '拠点の削除',
            self::WarehouseView => '倉庫の参照',
            self::WarehouseCreate => '倉庫の新規作成',
            self::WarehouseUpdate => '倉庫の更新',
            self::WarehouseDelete => '倉庫の削除',
            self::CustomerView => '得意先の参照',
            self::CustomerCreate => '得意先の新規作成',
            self::CustomerUpdate => '得意先の更新',
            self::CustomerDelete => '得意先の削除',
            self::ProductView => '商品の参照',
            self::ProductCreate => '商品の新規作成',
            self::ProductUpdate => '商品の更新',
            self::ProductDelete => '商品の削除',
            self::PriceView => '価格の参照',
            self::PriceCreate => '価格の新規作成',
            self::PriceUpdate => '価格の更新',
            self::PriceDelete => '価格の削除',
            self::InventoryView => '在庫の参照',
            self::InventoryUpdate => '在庫の数の変更（入庫・在庫調整・移動・棚卸）',
            self::QuotationView => '見積の参照',
            self::QuotationCreate => '見積の新規作成・複製',
            self::QuotationUpdate => '見積の更新・ステータス変更',
            self::QuotationDelete => '見積の削除',
            self::OrderView => '受注の参照',
            self::OrderCreate => '受注の新規作成',
            self::OrderUpdate => '受注の更新・ステータス変更・打ち切り',
            self::OrderDelete => '受注の削除',
            self::AllocationExecute => '在庫引当・引当解除（受注詳細）',
            self::AllocationBatch => '一括引当の実行・実行履歴の参照',
            self::ShipmentView => '出荷の参照',
            self::ShipmentInstruct => '出荷指示の登録・修正・取り消し・一括作成',
            self::ShipmentConfirm => '出荷確定・まとめて確定・確定の取り消し',
            self::ReturnView => '返品の参照',
            self::ReturnCreate => '返品の登録・取り消し',
        };
    }

    /**
     * ロール管理画面の「割り当て権限」をリソース単位で表示・更新するためのグループ定義。
     * 「編集」は対応するcreate/update/deleteの権限コードをまとめて表す（DB上の権限コードは分割したまま）。
     *
     * `manage_all` は「自社の範囲を超えて全会社を操作できる」区分で、通常の「編集」とは独立して
     * 割り当てる。会社マスタの company.manage_all を「編集」に含めてしまうと、自社の会社情報を
     * 編集させたいだけで全会社の操作権限まで付与されてしまうため、区分を分けている。
     *
     * `manage_label` / `manage_all_label` はチェックボックスの表示名の上書き（省略時は既定の文言）。
     *
     * `operations` は「参照」「編集」以外のチェックを複数置くグループ（004b）。キー => [表示名, 権限コード群] で、
     * 送信名は permissions[グループ][キー]。在庫引当は参照の権限を持たない（`view` を null にする）、出荷は
     * 編集の権限が出荷指示・出荷確定の2つに分かれる（004b design.html S14）。画面・保存は checkboxes() で
     * 1つの並びにして扱う（既存のグループの表示は変えない）。
     *
     * @return array<string, array{label: string, view: self|null, manage: array<int, self>, manage_label?: string, manage_all?: array<int, self>, manage_all_label?: string, operations?: array<string, array{label: string, codes: array<int, self>}>}>
     */
    public static function resourceGroups(): array
    {
        return [
            'user' => [
                'label' => 'ユーザー管理',
                'view' => self::UserView,
                'manage' => [self::UserCreate, self::UserUpdate, self::UserDelete],
            ],
            'role' => [
                'label' => 'ロール管理',
                'view' => self::RoleView,
                'manage' => [self::RoleCreate, self::RoleUpdate, self::RoleDelete],
            ],
            'permission' => [
                'label' => '権限一覧',
                'view' => self::PermissionView,
                'manage' => [],
            ],
            'company' => [
                'label' => '会社マスタ',
                'view' => self::CompanyView,
                'manage' => [self::CompanyManage],
                'manage_label' => '編集（自社のみ）',
                'manage_all' => [self::CompanyManageAll],
                'manage_all_label' => '全社管理（全会社の参照・作成・編集・削除）',
            ],
            'office' => [
                'label' => '拠点マスタ',
                'view' => self::OfficeView,
                'manage' => [self::OfficeCreate, self::OfficeUpdate, self::OfficeDelete],
            ],
            'warehouse' => [
                'label' => '倉庫マスタ',
                'view' => self::WarehouseView,
                'manage' => [self::WarehouseCreate, self::WarehouseUpdate, self::WarehouseDelete],
            ],
            'customer' => [
                'label' => '得意先マスタ（納品先を含む）',
                'view' => self::CustomerView,
                'manage' => [self::CustomerCreate, self::CustomerUpdate, self::CustomerDelete],
            ],
            'product' => [
                'label' => '商品マスタ',
                'view' => self::ProductView,
                'manage' => [self::ProductCreate, self::ProductUpdate, self::ProductDelete],
            ],
            'price' => [
                'label' => '価格マスタ',
                'view' => self::PriceView,
                'manage' => [self::PriceCreate, self::PriceUpdate, self::PriceDelete],
            ],
            'inventory' => [
                'label' => '在庫',
                'view' => self::InventoryView,
                // 在庫の数を変える操作は inventory.update の1つ（004a D11）。
                'manage' => [self::InventoryUpdate],
                'manage_label' => '編集（入庫・在庫調整・移動・棚卸）',
            ],
            'quotation' => [
                'label' => '見積',
                'view' => self::QuotationView,
                'manage' => [self::QuotationCreate, self::QuotationUpdate, self::QuotationDelete],
            ],
            'order' => [
                'label' => '受注',
                'view' => self::OrderView,
                'manage' => [self::OrderCreate, self::OrderUpdate, self::OrderDelete],
            ],
            'allocation' => [
                'label' => '在庫引当',
                'view' => null,
                'manage' => [],
                'operations' => [
                    'execute' => ['label' => '引当・引当解除', 'codes' => [self::AllocationExecute]],
                    'batch' => ['label' => '一括引当', 'codes' => [self::AllocationBatch]],
                ],
            ],
            'shipment' => [
                'label' => '出荷',
                'view' => self::ShipmentView,
                'manage' => [],
                'operations' => [
                    'instruct' => ['label' => '出荷指示（登録・修正・取り消し・一括作成）', 'codes' => [self::ShipmentInstruct]],
                    'confirm' => ['label' => '出荷確定（確定・まとめて確定・取り消し）', 'codes' => [self::ShipmentConfirm]],
                ],
            ],
            'return' => [
                'label' => '返品',
                'view' => self::ReturnView,
                'manage' => [self::ReturnCreate],
                'manage_label' => '登録・取り消し',
            ],
        ];
    }

    /**
     * グループのチェックボックスを、表示の順（参照 → 編集 → 全社管理 → operations）の1つの並びにする。
     * ロールの編集画面・詳細画面・保存（RoleController）がこれを使い、グループの形の違いを知らずに済むようにする。
     * 権限コードの無いチェック（参照を持たないグループの参照、編集の無いグループの編集）は並びに入れない。
     *
     * @param  array<string, mixed>  $group  resourceGroups() の1グループ
     * @return array<string, array{label: string, codes: array<int, self>}>  送信名のキー => 表示名・権限コード群
     */
    public static function checkboxes(array $group): array
    {
        $checkboxes = [];

        if ($group['view'] !== null) {
            $checkboxes['view'] = ['label' => '参照', 'codes' => [$group['view']]];
        }

        if ($group['manage'] !== []) {
            $checkboxes['manage'] = ['label' => $group['manage_label'] ?? '編集（作成・更新・削除）', 'codes' => $group['manage']];
        }

        // 「全社管理」は自社の範囲を超える権限のため、「編集」とは独立したチェックボックスで扱う
        // （会社マスタの company.manage_all が該当）。
        if (($group['manage_all'] ?? []) !== []) {
            $checkboxes['manage_all'] = ['label' => $group['manage_all_label'] ?? '全社管理', 'codes' => $group['manage_all']];
        }

        foreach ($group['operations'] ?? [] as $key => $operation) {
            $checkboxes[$key] = $operation;
        }

        return $checkboxes;
    }
}
