<?php

namespace App\Support;

use App\Enums\PermissionCode;
use App\Http\Middleware\RememberListQuery;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * ログイン後の画面左に表示するサイドメニューの定義。
 *
 * メニューの構成をBladeに直書きすると、権限による出し分けの条件がテンプレートへ散らばるため
 * ここへ集約する。003以降で機能グループ（販売管理・帳票・レポート等）が増えた場合も、
 * groups() へグループを1つ足すだけでよい。
 *
 * グループ分けはロードマップの機能グループに沿わせる。
 *
 * 一覧へのリンクには ?reset=1 を付ける。サイドメニューから開いたときだけ、覚えた検索条件を初期化するため
 * （RememberListQuery。2026-11-03 ユーザー判断。design.html S8）。今いるメニューの強調はルート名で決めるため、
 * クエリが付いても変わらない。
 */
class SideMenu
{
    /**
     * 表示可能なメニューグループだけを返す。
     * 権限が無くて項目が1つも残らないグループは、グループごと表示しない。
     *
     * @return array<int, array{label: string, expanded: bool, items: array<int, array{label: string, url: string, active: bool}>}>
     */
    public static function groups(): array
    {
        $groups = [];

        foreach (self::definitions() as $definition) {
            $items = array_values(array_filter($definition['items']));

            if ($items === []) {
                continue;
            }

            $groups[] = [
                'label' => $definition['label'],
                // 現在表示中の画面を含むグループは開いた状態にする。
                'expanded' => collect($items)->contains(fn (array $item) => $item['active']),
                'items' => $items,
            ];
        }

        return $groups;
    }

    /**
     * @return array<int, array{label: string, items: array<int, array{label: string, url: string, active: bool}|null>}>
     */
    private static function definitions(): array
    {
        return [
            [
                'label' => '権限管理',
                'items' => [
                    self::item('ユーザー管理', 'users.index', 'users.*', PermissionCode::UserView),
                    self::item('ロール管理', 'roles.index', 'roles.*', PermissionCode::RoleView),
                    self::item('権限一覧', 'permissions.index', 'permissions.*', PermissionCode::PermissionView),
                ],
            ],
            [
                'label' => 'マスタ管理',
                'items' => [
                    self::companyItem(),
                    self::item('拠点マスタ', 'offices.index', 'offices.*', PermissionCode::OfficeView),
                    self::item('倉庫マスタ', 'warehouses.index', 'warehouses.*', PermissionCode::WarehouseView),
                    self::item('得意先マスタ', 'customers.index', 'customers.*', PermissionCode::CustomerView),
                    self::item('商品マスタ', 'products.index', 'products.*', PermissionCode::ProductView),
                    self::item('価格マスタ', 'prices.index', 'prices.*', PermissionCode::PriceView),
                ],
            ],
            [
                'label' => '販売管理',
                'items' => [
                    self::item('見積', 'quotations.index', 'quotations.*', PermissionCode::QuotationView),
                    self::item('受注', 'orders.index', 'orders.*', PermissionCode::OrderView),
                ],
            ],
            [
                // 004b。並びは販売（見積・受注）のあと、在庫管理の前（004b design.html S14）。
                'label' => '出荷',
                'items' => [
                    self::item('出荷一覧', 'shipments.index', 'shipments.*', PermissionCode::ShipmentView),
                    self::item('出荷指示の一括作成', 'shipment-instructions.bulk.create', 'shipment-instructions.*', PermissionCode::ShipmentInstruct),
                    self::item('返品一覧', 'returns.index', 'returns.*', PermissionCode::ReturnView),
                    self::item('一括引当', 'allocation-batches.index', 'allocation-batches.*', PermissionCode::AllocationBatch),
                ],
            ],
            [
                // 004a。「マスタ管理」の「在庫」をここへ移した。並びは 在庫一覧・ロット・入庫・在庫調整・倉庫間移動・棚卸
                // （004a design.html S11）。
                'label' => '在庫管理',
                'items' => [
                    self::item('在庫一覧', 'inventories.index', 'inventories.*', PermissionCode::InventoryView),
                    self::item('ロット', 'lots.index', 'lots.*', PermissionCode::InventoryView),
                    self::item('入庫', 'inventory-receipts.index', 'inventory-receipts.*', PermissionCode::InventoryView),
                    self::item('在庫調整', 'inventory-adjustments.index', 'inventory-adjustments.*', PermissionCode::InventoryView),
                    self::item('倉庫間移動', 'inventory-transfers.index', 'inventory-transfers.*', PermissionCode::InventoryView),
                    self::item('棚卸', 'stocktakes.index', 'stocktakes.*', PermissionCode::InventoryView),
                ],
            ],
        ];
    }

    /**
     * 権限を持たない場合はnullを返し、呼び出し側で除外する。
     *
     * @return array{label: string, url: string, active: bool}|null
     */
    private static function item(string $label, string $routeName, string $activePattern, ?PermissionCode $permission = null): ?array
    {
        /** @var User|null $user */
        $user = Auth::user();

        if ($permission !== null && ! $user?->can($permission->value)) {
            return null;
        }

        return [
            'label' => $label,
            'url' => self::listUrl($routeName),
            'active' => request()->routeIs($activePattern),
        ];
    }

    /**
     * 会社マスタだけはリンク先が権限で変わる。
     * 全社管理権限があれば一覧へ、自社の参照権限だけなら自社の詳細へ直接向ける
     * （自社1件しか扱えないユーザーにとって一覧画面は意味がないため）。
     *
     * @return array{label: string, url: string, active: bool}|null
     */
    private static function companyItem(): ?array
    {
        /** @var User|null $user */
        $user = Auth::user();

        if ($user?->can(PermissionCode::CompanyManageAll->value)) {
            return [
                'label' => '会社マスタ',
                'url' => self::listUrl('companies.index'),
                'active' => request()->routeIs('companies.*'),
            ];
        }

        if ($user?->can(PermissionCode::CompanyView->value)) {
            return [
                'label' => '会社情報',
                'url' => route('companies.show', $user->company_id),
                'active' => request()->routeIs('companies.*'),
            ];
        }

        return null;
    }

    /**
     * 一覧へのリンク。覚えた検索条件を初期化して開く（?reset=1）。
     */
    private static function listUrl(string $routeName): string
    {
        return route($routeName, [RememberListQuery::RESET_KEY => 1]);
    }
}
