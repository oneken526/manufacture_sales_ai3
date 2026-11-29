<?php

namespace App\Http\Controllers;

use App\Enums\LotExpiryStatus;
use App\Enums\PermissionCode;
use App\Http\Controllers\Concerns\ReadsSearchConditions;
use App\Models\Inventory;
use App\Models\InventoryAllocation;
use App\Models\Product;
use App\Models\Warehouse;
use App\Services\Inventory\InTransitStock;
use App\Support\InventoryReferenceLinks;
use App\Support\ListPage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * 在庫一覧・在庫詳細（004a design_inventory.html）。
 *
 * 在庫の行は入庫・在庫調整・移動・棚卸の伝票を通して在庫を動かすサービスが自動で作り、消さない（004a D12）。
 * そのため 002 の在庫レコードの作成・削除の画面とアクションは持たない。この画面に更新の操作は無い。
 */
class InventoryController extends Controller
{
    use ReadsSearchConditions;

    public function index(Request $request): View|RedirectResponse
    {
        Gate::authorize(PermissionCode::InventoryView->value);

        // 並び順（商品コード → 倉庫コード → ロットの賞味期限 → ロット番号）のために結合する。
        // 自社への絞り込み・削除済みの除外は BelongsToCompany・SoftDeletes のスコープが inventories に付ける。
        $query = Inventory::query()
            ->select('inventories.*')
            ->join('products', 'products.id', '=', 'inventories.product_id')
            ->join('warehouses', 'warehouses.id', '=', 'inventories.warehouse_id')
            ->leftJoin('lots', 'lots.id', '=', 'inventories.lot_id')
            ->with(['product', 'warehouse', 'lot.product']);

        if ($request->filled('product_id')) {
            $query->where('inventories.product_id', $request->query('product_id'));
        }

        if ($request->filled('warehouse_id')) {
            $query->where('inventories.warehouse_id', $request->query('warehouse_id'));
        }

        if ($request->filled('warehouse_type')) {
            $query->where('warehouses.warehouse_type', $request->query('warehouse_type'));
        }

        // 前方一致。入力したときは、ロット管理しない商品の行（ロット無し）は出さない。
        if ($lotNo = trim((string) $request->query('lot_no'))) {
            $query->where('lots.lot_no', 'like', $lotNo.'%');
        }

        // 有効在庫数は列として保持していないため、実在庫数と引当残数の差で絞り込む。
        if ($request->query('stock') === 'in_stock') {
            $query->whereRaw('inventories.actual_quantity - inventories.allocated_quantity > 0');
        } elseif ($request->query('stock') === 'out_of_stock') {
            $query->whereRaw('inventories.actual_quantity - inventories.allocated_quantity <= 0');
        } elseif ($request->query('stock') === 'negative') {
            // 棚卸の確定で実在庫が引当残数を下回った在庫を探す（004b design.html S8 / D13。担当者が外す受注を選ぶ）。
            $query->whereRaw('inventories.actual_quantity - inventories.allocated_quantity < 0');
        }

        // 期限（期限切れ／期限間近）。判定はロットのモデルの1か所（Lot::scopeExpiryStatus）。
        $expiryStatuses = $this->expiryStatuses($request);

        if ($expiryStatuses !== []) {
            $query->whereHas('lot', fn (Builder $lot) => $lot->expiryStatus($expiryStatuses));
        }

        // 在庫0を表示しない（初期値 ON）。実在庫・引当残数・移動中（入荷待ち）がすべて0の行を出さない。
        if ($this->checkedValues($request, 'hide_zero', [1]) !== []) {
            $query->where(function (Builder $nonZero) {
                $nonZero->where('inventories.actual_quantity', '!=', 0)
                    ->orWhere('inventories.allocated_quantity', '!=', 0);
                InTransitStock::whereInventoryHasInTransit($nonZero, 'or');
            });
        }

        // ORDER BYには必ず一意列（id）を含める。賞味期限の空は最後にする。
        $inventories = $query
            ->orderBy('products.code')
            ->orderBy('warehouses.code')
            ->orderByRaw('lots.expiry_date IS NULL')
            ->orderBy('lots.expiry_date')
            ->orderBy('lots.lot_no')
            ->orderBy('inventories.id')
            ->paginate(20)
            ->withQueryString();

        // 覚えたページが最後のページを超えたら、最後のページを出す（design.html S8）。
        if ($redirect = ListPage::redirectIfBeyondLast($inventories, $request)) {
            return $redirect;
        }

        return view('inventories.index', [
            'inventories' => $inventories,
            // 移動中の数は、表示している行の分だけを1回の集計で取る。
            'inTransit' => InTransitStock::quantitiesFor($inventories->getCollection()),
            // 検索条件の選択肢は、無効・削除済みも含める（過去の在庫も探せるように）。
            'products' => Product::withTrashed()->orderBy('code')->get(),
            'warehouses' => Warehouse::withTrashed()->orderBy('code')->get(),
        ]);
    }

    public function show(Inventory $inventory): View
    {
        Gate::authorize(PermissionCode::InventoryView->value);

        $inventory->load(['product', 'warehouse', 'lot.product']);

        // 入出庫履歴は必ず在庫の行を経由して取得する（company_id 列を持たないため）。全件を20件ずつ。
        $transactions = $inventory->transactions()
            ->withExists('reversedBy')
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate(20);

        // 引当中の受注（この在庫の行を指す引当の行。受注の納期の早い順。004b design_order.html「在庫詳細」）。
        // 引当の行は company_id を持たないため、この在庫の行（自社のもの）の ID で絞る。
        $allocations = InventoryAllocation::query()
            ->where('inventory_id', $inventory->getKey())
            ->with('orderDetail.order.customer')
            ->get()
            ->sortBy(fn (InventoryAllocation $allocation) => [
                $allocation->orderDetail?->order?->delivery_date?->format('Y-m-d') ?? '9999-12-31',
                $allocation->orderDetail?->order?->order_no,
            ])
            ->values();

        return view('inventories.show', [
            'inventory' => $inventory,
            'allocations' => $allocations,
            // この倉庫に実施中の棚卸があれば帯を出す（design_inventory.html「在庫詳細」）。
            'stocktake' => $inventory->warehouse?->inProgressStocktake(),
            'inTransit' => InTransitStock::quantitiesFor([$inventory])[$inventory->getKey()],
            'transactions' => $transactions,
            'referenceLinks' => InventoryReferenceLinks::resolve($transactions->getCollection()),
        ]);
    }

    /**
     * 検索条件「期限」で選んだ状態（期限切れ・期限間近）。
     *
     * @return array<int, LotExpiryStatus>
     */
    private function expiryStatuses(Request $request): array
    {
        $values = $this->checkedValues($request, 'expiry', []);

        return array_values(array_filter(array_map(
            fn (int $value) => LotExpiryStatus::tryFrom($value),
            array_intersect($values, array_keys(LotExpiryStatus::filterOptions()))
        )));
    }
}
