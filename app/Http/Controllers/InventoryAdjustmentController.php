<?php

namespace App\Http\Controllers;

use App\Enums\InventoryDocumentStatus;
use App\Enums\PermissionCode;
use App\Exceptions\StockOperationException;
use App\Http\Controllers\Concerns\ReadsSearchConditions;
use App\Http\Requests\InventoryAdjustment\CancelInventoryAdjustmentRequest;
use App\Http\Requests\InventoryAdjustment\StoreInventoryAdjustmentRequest;
use App\Models\Inventory;
use App\Models\InventoryAdjustment;
use App\Models\Product;
use App\Models\Warehouse;
use App\Services\Inventory\AdjustmentRecorder;
use App\Support\ListPage;
use App\Support\StockDocumentForm;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * 在庫調整（004a design_adjustment.html）。一覧・詳細・登録・取り消し。編集画面は無い。
 *
 * 伝票を作る処理と取り消しは AdjustmentRecorder（移動の着荷確定の移動差異とも共用）。
 */
class InventoryAdjustmentController extends Controller
{
    use ReadsSearchConditions;

    public function __construct(private readonly AdjustmentRecorder $recorder) {}

    public function index(Request $request): View|RedirectResponse
    {
        Gate::authorize(PermissionCode::InventoryView->value);

        $query = InventoryAdjustment::query()->with(['warehouse', 'createdBy', 'transfer', 'details.product']);

        if ($number = trim((string) $request->query('adjustment_no'))) {
            $query->where('adjustment_no', 'like', $number.'%');
        }

        if ($from = $request->query('adjustment_date_from')) {
            $query->whereDate('adjustment_date', '>=', $from);
        }

        if ($to = $request->query('adjustment_date_to')) {
            $query->whereDate('adjustment_date', '<=', $to);
        }

        if ($request->filled('warehouse_id')) {
            $query->where('warehouse_id', $request->query('warehouse_id'));
        }

        $reasons = $this->checkedValues($request, 'reason', []);

        if ($reasons !== []) {
            $query->whereIn('reason', $reasons);
        }

        if ($request->filled('product_id')) {
            $query->whereHas('details', fn (Builder $detail) => $detail->where('product_id', $request->query('product_id')));
        }

        // 移動差異だけ（移動の着荷確定で自動で作った調整）。
        if ($this->checkedValues($request, 'from_transfer', []) !== []) {
            $query->whereNotNull('inventory_transfer_id');
        }

        $statuses = $this->checkedValues($request, 'status', $this->defaultStatuses());

        if ($statuses !== []) {
            $query->whereIn('status', $statuses);
        }

        $adjustments = $query->orderByDesc('adjustment_date')->orderByDesc('id')->paginate(20)->withQueryString();

        if ($redirect = ListPage::redirectIfBeyondLast($adjustments, $request)) {
            return $redirect;
        }

        return view('inventory-adjustments.index', [
            'adjustments' => $adjustments,
            'warehouses' => Warehouse::withTrashed()->orderBy('code')->get(),
            'products' => Product::withTrashed()->orderBy('code')->get(),
            'defaultStatuses' => $this->defaultStatuses(),
        ]);
    }

    /**
     * 在庫詳細から開くとき（?inventory_id=）は、倉庫と1行目（商品・ロット）を入れておく
     * （期限切れの在庫を廃棄するときの手間を減らす。design_adjustment.html）。
     */
    public function create(Request $request): View
    {
        Gate::authorize(PermissionCode::InventoryUpdate->value);

        $products = StoreInventoryAdjustmentRequest::selectableProducts();
        $initial = $request->filled('inventory_id') ? Inventory::query()->find($request->query('inventory_id')) : null;

        return view('inventory-adjustments.create', [
            'warehouses' => StoreInventoryAdjustmentRequest::selectableWarehouses(),
            'products' => StockDocumentForm::productOptions($products),
            'lotOptions' => StockDocumentForm::lotOptions($products),
            'stocks' => StockDocumentForm::stockSnapshot(),
            'initialWarehouseId' => $initial?->warehouse_id,
            'initialRows' => $initial === null ? [] : [[
                'product_id' => $initial->product_id,
                'lot_id' => $initial->lot_id,
                'direction' => AdjustmentRecorder::DIRECTION_DECREASE,
            ]],
        ]);
    }

    public function store(StoreInventoryAdjustmentRequest $request): RedirectResponse
    {
        try {
            $adjustment = $this->recorder->register($request->validated(), Auth::user()->company_id, Auth::id());
        } catch (StockOperationException $exception) {
            // 業務エラー（棚卸中・在庫不足・採番の重複が続いた）。入力値を保って戻し、何も登録していないことを伝える。
            return redirect()->route('inventory-adjustments.create')
                ->withInput()
                ->with('error', $exception->getMessage().' 何も登録していません。');
        }

        return redirect()->route('inventory-adjustments.show', $adjustment)->with('status', '在庫調整を登録しました。');
    }

    public function show(InventoryAdjustment $inventoryAdjustment): View
    {
        Gate::authorize(PermissionCode::InventoryView->value);

        $inventoryAdjustment->load(['warehouse', 'createdBy', 'cancelledBy', 'transfer', 'details.product', 'details.lot']);

        return view('inventory-adjustments.show', [
            'adjustment' => $inventoryAdjustment,
            'inventoryIds' => StockDocumentForm::inventoryIdsFor($inventoryAdjustment->warehouse_id, $inventoryAdjustment->details),
        ]);
    }

    public function cancel(CancelInventoryAdjustmentRequest $request, InventoryAdjustment $inventoryAdjustment): RedirectResponse
    {
        $error = $this->recorder->cancel($inventoryAdjustment, (int) $request->validated('version'), Auth::id());

        if ($error !== null) {
            return redirect()->route('inventory-adjustments.show', $inventoryAdjustment)->with('error', $error);
        }

        return redirect()->route('inventory-adjustments.show', $inventoryAdjustment)->with('status', '在庫調整を取り消しました。');
    }

    /**
     * 一覧の状態の初期値：登録済だけ。
     *
     * @return array<int, int>
     */
    private function defaultStatuses(): array
    {
        return [InventoryDocumentStatus::Registered->value];
    }
}
