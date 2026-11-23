<?php

namespace App\Http\Controllers;

use App\Enums\InventoryDocumentStatus;
use App\Enums\PermissionCode;
use App\Exceptions\StockOperationException;
use App\Http\Controllers\Concerns\ReadsSearchConditions;
use App\Http\Requests\InventoryReceipt\CancelInventoryReceiptRequest;
use App\Http\Requests\InventoryReceipt\StoreInventoryReceiptRequest;
use App\Models\InventoryReceipt;
use App\Models\Product;
use App\Models\Warehouse;
use App\Services\Inventory\InventoryReceiptRecorder;
use App\Support\ListPage;
use App\Support\StockDocumentForm;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * 入庫（004a design_receipt.html）。一覧・詳細・登録・取り消し。編集画面は無い（直すときは取り消して登録し直す）。
 *
 * 登録・取り消しの手順（採番・ロット・在庫の更新）は InventoryReceiptRecorder に置く。
 */
class InventoryReceiptController extends Controller
{
    use ReadsSearchConditions;

    public function __construct(private readonly InventoryReceiptRecorder $recorder) {}

    public function index(Request $request): View|RedirectResponse
    {
        Gate::authorize(PermissionCode::InventoryView->value);

        // 自社への絞り込みは BelongsToCompany のグローバルスコープが自動で行う。
        $query = InventoryReceipt::query()->with(['warehouse', 'createdBy', 'details.product']);

        if ($number = trim((string) $request->query('receipt_no'))) {
            $query->where('receipt_no', 'like', $number.'%');
        }

        // 日付範囲は開始・終了をそれぞれ独立した条件として扱う（片側だけでも成立させる）。
        if ($from = $request->query('receipt_date_from')) {
            $query->whereDate('receipt_date', '>=', $from);
        }

        if ($to = $request->query('receipt_date_to')) {
            $query->whereDate('receipt_date', '<=', $to);
        }

        if ($request->filled('warehouse_id')) {
            $query->where('warehouse_id', $request->query('warehouse_id'));
        }

        if ($request->filled('receipt_type')) {
            $query->where('receipt_type', $request->query('receipt_type'));
        }

        // その商品の明細を1行以上持つ入庫（明細は company_id を持たないため、ヘッダの関連から絞る）。
        if ($request->filled('product_id')) {
            $query->whereHas('details', fn (Builder $detail) => $detail->where('product_id', $request->query('product_id')));
        }

        $statuses = $this->checkedValues($request, 'status', $this->defaultStatuses());

        if ($statuses !== []) {
            $query->whereIn('status', $statuses);
        }

        $receipts = $query->orderByDesc('receipt_date')->orderByDesc('id')->paginate(20)->withQueryString();

        if ($redirect = ListPage::redirectIfBeyondLast($receipts, $request)) {
            return $redirect;
        }

        return view('inventory-receipts.index', [
            'receipts' => $receipts,
            // 検索条件の選択肢は、無効・不良品の倉庫、無効・削除済みの商品も含める。
            'warehouses' => Warehouse::withTrashed()->orderBy('code')->get(),
            'products' => Product::withTrashed()->orderBy('code')->get(),
            'defaultStatuses' => $this->defaultStatuses(),
        ]);
    }

    public function create(): View
    {
        Gate::authorize(PermissionCode::InventoryUpdate->value);

        return view('inventory-receipts.create', [
            'warehouses' => StoreInventoryReceiptRequest::selectableWarehouses(),
            'products' => StockDocumentForm::productOptions(StoreInventoryReceiptRequest::selectableProducts()),
        ]);
    }

    public function store(StoreInventoryReceiptRequest $request): RedirectResponse
    {
        try {
            $receipt = $this->recorder->register($request->validated(), Auth::user()->company_id, Auth::id());
        } catch (StockOperationException $exception) {
            // 業務エラー（棚卸中・採番の重複が続いた）。入力値を保って戻し、何も登録していないことを伝える。
            return redirect()->route('inventory-receipts.create')
                ->withInput()
                ->with('error', $exception->getMessage().' 何も登録していません。');
        }

        return redirect()->route('inventory-receipts.show', $receipt)->with('status', '入庫を登録しました。');
    }

    public function show(InventoryReceipt $inventoryReceipt): View
    {
        Gate::authorize(PermissionCode::InventoryView->value);

        $inventoryReceipt->load(['warehouse', 'createdBy', 'cancelledBy', 'details.product', 'details.lot']);

        return view('inventory-receipts.show', [
            'receipt' => $inventoryReceipt,
            // 明細の行から在庫詳細へのリンク（倉庫・商品・ロットの在庫の行）。
            'inventoryIds' => StockDocumentForm::inventoryIdsFor($inventoryReceipt->warehouse_id, $inventoryReceipt->details),
        ]);
    }

    public function cancel(CancelInventoryReceiptRequest $request, InventoryReceipt $inventoryReceipt): RedirectResponse
    {
        $error = $this->recorder->cancel($inventoryReceipt, (int) $request->validated('version'), Auth::id());

        if ($error !== null) {
            return redirect()->route('inventory-receipts.show', $inventoryReceipt)->with('error', $error);
        }

        return redirect()->route('inventory-receipts.show', $inventoryReceipt)->with('status', '入庫を取り消しました。');
    }

    /**
     * 一覧の状態の初期値：登録済だけ（取消済を除く）。
     *
     * @return array<int, int>
     */
    private function defaultStatuses(): array
    {
        return [InventoryDocumentStatus::Registered->value];
    }
}
