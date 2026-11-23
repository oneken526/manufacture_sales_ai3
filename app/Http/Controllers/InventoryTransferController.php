<?php

namespace App\Http\Controllers;

use App\Enums\InventoryTransferStatus;
use App\Enums\PermissionCode;
use App\Exceptions\StockOperationException;
use App\Http\Controllers\Concerns\ReadsSearchConditions;
use App\Http\Requests\InventoryTransfer\CancelInventoryTransferRequest;
use App\Http\Requests\InventoryTransfer\StoreInventoryTransferRequest;
use App\Models\InventoryTransfer;
use App\Models\Product;
use App\Models\Warehouse;
use App\Services\Inventory\InventoryTransferRecorder;
use App\Support\ListPage;
use App\Support\StockDocumentForm;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * 倉庫間移動（004a design_transfer.html）。一覧・詳細・出庫（登録）・取り消し。着荷確定は InventoryTransferArrivalController。
 */
class InventoryTransferController extends Controller
{
    use ReadsSearchConditions;

    public function __construct(private readonly InventoryTransferRecorder $recorder) {}

    public function index(Request $request): View|RedirectResponse
    {
        Gate::authorize(PermissionCode::InventoryView->value);

        $query = InventoryTransfer::query()
            ->with(['fromWarehouse', 'toWarehouse', 'createdBy', 'details.product'])
            // 着いた数が少なかった明細があるか（「差異あり」のバッジと検索条件）。
            ->withExists(['details as has_shortage' => fn (Builder $detail) => $detail->whereColumn('arrived_quantity', '<', 'quantity')]);

        if ($number = trim((string) $request->query('transfer_no'))) {
            $query->where('transfer_no', 'like', $number.'%');
        }

        if ($from = $request->query('transfer_date_from')) {
            $query->whereDate('transfer_date', '>=', $from);
        }

        if ($to = $request->query('transfer_date_to')) {
            $query->whereDate('transfer_date', '<=', $to);
        }

        if ($request->filled('from_warehouse_id')) {
            $query->where('from_warehouse_id', $request->query('from_warehouse_id'));
        }

        if ($request->filled('to_warehouse_id')) {
            $query->where('to_warehouse_id', $request->query('to_warehouse_id'));
        }

        if ($request->filled('product_id')) {
            $query->whereHas('details', fn (Builder $detail) => $detail->where('product_id', $request->query('product_id')));
        }

        $statuses = $this->checkedValues($request, 'status', $this->defaultStatuses());

        if ($statuses !== []) {
            $query->whereIn('status', $statuses);
        }

        if ($this->checkedValues($request, 'has_shortage', []) !== []) {
            $query->whereHas('details', fn (Builder $detail) => $detail->whereColumn('arrived_quantity', '<', 'quantity'));
        }

        // 移動中を先に、その中は出庫日の昇順（古い移動中ほど上。着いていないものに気づけるように）。
        // 着荷済・取消済は出庫日の降順（design_transfer.html「移動一覧」）。
        $inTransit = InventoryTransferStatus::InTransit->value;
        $transfers = $query
            ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [$inTransit])
            ->orderByRaw('CASE WHEN status = ? THEN transfer_date END ASC', [$inTransit])
            ->orderByDesc('transfer_date')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        if ($redirect = ListPage::redirectIfBeyondLast($transfers, $request)) {
            return $redirect;
        }

        $warehouseOptions = Warehouse::withTrashed()->orderBy('code')->get();

        return view('inventory-transfers.index', [
            'transfers' => $transfers,
            'warehouses' => $warehouseOptions,
            'products' => Product::withTrashed()->orderBy('code')->get(),
            'defaultStatuses' => $this->defaultStatuses(),
        ]);
    }

    public function create(): View
    {
        Gate::authorize(PermissionCode::InventoryUpdate->value);

        $products = StoreInventoryTransferRequest::selectableProducts();

        return view('inventory-transfers.create', [
            'warehouses' => StoreInventoryTransferRequest::selectableWarehouses(),
            'products' => StockDocumentForm::productOptions($products),
            'lotOptions' => StockDocumentForm::lotOptions($products),
            'stocks' => StockDocumentForm::stockSnapshot(),
        ]);
    }

    public function store(StoreInventoryTransferRequest $request): RedirectResponse
    {
        try {
            $transfer = $this->recorder->register($request->validated(), Auth::user()->company_id, Auth::id());
        } catch (StockOperationException $exception) {
            // 業務エラー（移動元が棚卸中・在庫不足・採番の重複が続いた）。入力値を保って戻す。
            return redirect()->route('inventory-transfers.create')
                ->withInput()
                ->with('error', $exception->getMessage().' 何も登録していません。');
        }

        return redirect()->route('inventory-transfers.show', $transfer)
            ->with('status', '移動を登録しました。着いたら着荷確定をしてください。');
    }

    public function show(InventoryTransfer $inventoryTransfer): View
    {
        Gate::authorize(PermissionCode::InventoryView->value);

        $inventoryTransfer->load(['fromWarehouse', 'toWarehouse', 'createdBy', 'arrivedBy', 'cancelledBy', 'details.product', 'details.lot', 'shortageAdjustments']);

        return view('inventory-transfers.show', ['transfer' => $inventoryTransfer]);
    }

    public function cancel(CancelInventoryTransferRequest $request, InventoryTransfer $inventoryTransfer): RedirectResponse
    {
        $error = $this->recorder->cancel($inventoryTransfer, (int) $request->validated('version'), Auth::id());

        if ($error !== null) {
            return redirect()->route('inventory-transfers.show', $inventoryTransfer)->with('error', $error);
        }

        return redirect()->route('inventory-transfers.show', $inventoryTransfer)->with('status', '移動を取り消しました。');
    }

    /**
     * 一覧の状態の初期値：移動中・着荷済（取消済を除く）。
     *
     * @return array<int, int>
     */
    private function defaultStatuses(): array
    {
        return [InventoryTransferStatus::InTransit->value, InventoryTransferStatus::Arrived->value];
    }
}
