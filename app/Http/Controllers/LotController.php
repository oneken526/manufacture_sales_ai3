<?php

namespace App\Http\Controllers;

use App\Enums\LotExpiryStatus;
use App\Enums\PermissionCode;
use App\Enums\ShipmentStatus;
use App\Http\Controllers\Concerns\ReadsSearchConditions;
use App\Http\Requests\Lot\UpdateLotRequest;
use App\Models\InventoryTransaction;
use App\Models\Lot;
use App\Models\Product;
use App\Models\ShipmentDetail;
use App\Services\Inventory\InTransitStock;
use App\Support\InventoryReferenceLinks;
use App\Support\ListPage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * ロット一覧・ロット詳細・期限の訂正（004a design_inventory.html）。
 *
 * ロットは入庫（と棚卸）で作られるため、新規作成・削除の入口は持たない（design.html S5）。
 * 直せるのは賞味期限・製造日だけで、変更は HasHistoryLog で h_lots に残る。在庫の数・在庫の履歴は変えない。
 */
class LotController extends Controller
{
    use ReadsSearchConditions;

    public function index(Request $request): View|RedirectResponse
    {
        Gate::authorize(PermissionCode::InventoryView->value);

        // 並び順（賞味期限 → 商品コード → ロット番号）のために商品を結合する。自社への絞り込みは lots に付く。
        $query = Lot::query()
            ->select('lots.*')
            ->join('products', 'products.id', '=', 'lots.product_id')
            ->with('product')
            // 全倉庫の実在庫の合計（不良品の倉庫を含む）。
            ->withSum('inventories as actual_quantity_sum', 'actual_quantity');

        if ($request->filled('product_id')) {
            $query->where('lots.product_id', $request->query('product_id'));
        }

        if ($lotNo = trim((string) $request->query('lot_no'))) {
            $query->where('lots.lot_no', 'like', $lotNo.'%');
        }

        // 日付範囲は開始・終了をそれぞれ独立した条件として扱う（片側だけでも成立させる）。
        if ($from = $request->query('expiry_date_from')) {
            $query->whereDate('lots.expiry_date', '>=', $from);
        }

        if ($to = $request->query('expiry_date_to')) {
            $query->whereDate('lots.expiry_date', '<=', $to);
        }

        $expiryStatuses = array_values(array_filter(array_map(
            fn (int $value) => LotExpiryStatus::tryFrom($value),
            array_intersect($this->checkedValues($request, 'expiry', []), array_keys(LotExpiryStatus::filterOptions()))
        )));

        if ($expiryStatuses !== []) {
            $query->expiryStatus($expiryStatuses);
        }

        // 在庫のあるロットだけ（初期値 ON）。どこかの倉庫に実在庫があるロット、または移動中のロット。
        if ($this->checkedValues($request, 'in_stock', [1]) !== []) {
            $query->where(function (Builder $inStock) {
                $inStock->whereHas('inventories', fn (Builder $inventory) => $inventory->where('actual_quantity', '!=', 0));
                InTransitStock::whereLotHasInTransit($inStock, 'or');
            });
        }

        // 期限の近いロットが上に来る。賞味期限の空は最後にする。ORDER BY には必ず一意列（id）を含める。
        $lots = $query
            ->orderByRaw('lots.expiry_date IS NULL')
            ->orderBy('lots.expiry_date')
            ->orderBy('products.code')
            ->orderBy('lots.lot_no')
            ->orderBy('lots.id')
            ->paginate(20)
            ->withQueryString();

        if ($redirect = ListPage::redirectIfBeyondLast($lots, $request)) {
            return $redirect;
        }

        return view('lots.index', [
            'lots' => $lots,
            // ロット管理する商品だけ（無効・削除済みも含める。過去のロットも探せるように）。
            'products' => Product::withTrashed()->where('is_lot_managed', true)->orderBy('code')->get(),
        ]);
    }

    public function show(Lot $lot): View
    {
        Gate::authorize(PermissionCode::InventoryView->value);

        $lot->load('product');

        // 倉庫ごとの在庫（数が0の行も出す）。
        $inventories = $lot->inventories()->with('warehouse')->get()->sortBy(fn ($inventory) => $inventory->warehouse?->code)->values();

        // このロットのすべての在庫の行の履歴を1つの表で出す。履歴は company_id を持たないため、
        // 必ずこのロットの在庫の行（自社のもの）の ID で絞る。
        $transactions = InventoryTransaction::query()
            ->whereIn('inventory_id', $inventories->pluck('id')->all())
            ->with('inventory.warehouse')
            ->withExists('reversedBy')
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate(20);

        // 出荷先（このロットの在庫の行を指す出荷明細のうち、出荷済の出荷のもの。出荷日の新しい順。004b design_order.html「ロット詳細」）。
        // 出荷明細は company_id を持たないため、このロットの在庫の行（自社のもの）の ID で絞る。
        $shipmentDetails = ShipmentDetail::query()
            ->whereIn('inventory_id', $inventories->pluck('id')->all())
            ->whereHas('shipment', fn ($shipment) => $shipment->where('status', ShipmentStatus::Shipped->value))
            ->with(['shipment.order.customer', 'shipment.deliveryAddress', 'orderDetail', 'returnDetails.returnSlip'])
            ->get()
            ->sortByDesc(fn (ShipmentDetail $detail) => [$detail->shipment?->shipment_date?->format('Y-m-d'), $detail->shipment_id])
            ->values();

        return view('lots.show', [
            'lot' => $lot,
            'shipmentDetails' => $shipmentDetails,
            'inventories' => $inventories,
            'inTransit' => InTransitStock::quantitiesFor($inventories),
            'transactions' => $transactions,
            'referenceLinks' => InventoryReferenceLinks::resolve($transactions->getCollection()),
            'histories' => $lot->histories()->with('changedBy')->orderByDesc('changed_at')->orderByDesc('id')->get(),
        ]);
    }

    public function edit(Lot $lot): View
    {
        Gate::authorize(PermissionCode::InventoryUpdate->value);

        return view('lots.form', ['lot' => $lot->load('product')]);
    }

    /**
     * 賞味期限・製造日だけを直す。2人が同時に訂正したときは後の保存が勝つ（マスタの編集と同じ。version は持たない）。
     */
    public function update(UpdateLotRequest $request, Lot $lot): RedirectResponse
    {
        $data = $request->validated();

        $lot->expiry_date = $data['expiry_date'] ?? null;
        $lot->manufactured_date = $data['manufactured_date'] ?? null;
        $lot->save();

        return redirect()->route('lots.show', $lot)->with('status', 'ロットの期限を訂正しました。');
    }
}
