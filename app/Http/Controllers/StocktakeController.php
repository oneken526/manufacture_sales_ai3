<?php

namespace App\Http\Controllers;

use App\Enums\PermissionCode;
use App\Enums\StocktakeStatus;
use App\Exceptions\StockOperationException;
use App\Http\Controllers\Concerns\ReadsSearchConditions;
use App\Http\Requests\Stocktake\ChangeStocktakeStatusRequest;
use App\Http\Requests\Stocktake\StoreStocktakeRequest;
use App\Models\Stocktake;
use App\Models\Warehouse;
use App\Services\Inventory\StocktakeRecorder;
use App\Support\ListPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * 実地棚卸（004a design_stocktake.html）。一覧・開始・詳細（棚卸表）・取りやめ。
 * 実数の入力は StocktakeCountController、差の確認・確定は StocktakeReviewController。
 */
class StocktakeController extends Controller
{
    use ReadsSearchConditions;

    public function __construct(private readonly StocktakeRecorder $recorder) {}

    public function index(Request $request): View|RedirectResponse
    {
        Gate::authorize(PermissionCode::InventoryView->value);

        $query = Stocktake::query()->with(['warehouse', 'startedBy', 'confirmedBy'])->withProgress();

        if ($number = trim((string) $request->query('stocktake_no'))) {
            $query->where('stocktake_no', 'like', $number.'%');
        }

        if ($from = $request->query('stocktake_date_from')) {
            $query->whereDate('stocktake_date', '>=', $from);
        }

        if ($to = $request->query('stocktake_date_to')) {
            $query->whereDate('stocktake_date', '<=', $to);
        }

        if ($request->filled('warehouse_id')) {
            $query->where('warehouse_id', $request->query('warehouse_id'));
        }

        $statuses = $this->checkedValues($request, 'status', $this->defaultStatuses());

        if ($statuses !== []) {
            $query->whereIn('status', $statuses);
        }

        // 実施中を先に、そのあと棚卸日の降順 → ID の降順。
        $stocktakes = $query
            ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [StocktakeStatus::InProgress->value])
            ->orderByDesc('stocktake_date')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        if ($redirect = ListPage::redirectIfBeyondLast($stocktakes, $request)) {
            return $redirect;
        }

        return view('stocktakes.index', [
            'stocktakes' => $stocktakes,
            'warehouses' => Warehouse::withTrashed()->orderBy('code')->get(),
            'defaultStatuses' => $this->defaultStatuses(),
        ]);
    }

    public function create(): View
    {
        Gate::authorize(PermissionCode::InventoryUpdate->value);

        return view('stocktakes.create', ['warehouses' => StoreStocktakeRequest::selectableWarehouses()]);
    }

    public function store(StoreStocktakeRequest $request): RedirectResponse
    {
        $data = $request->validated();

        try {
            $stocktake = $this->recorder->start((int) $data['warehouse_id'], $data['note'] ?? null, Auth::user()->company_id, Auth::id());
        } catch (StockOperationException $exception) {
            return redirect()->route('stocktakes.create')
                ->withInput()
                ->with('error', $exception->getMessage().' 何も登録していません。');
        }

        return redirect()->route('stocktakes.show', $stocktake)->with('status', '棚卸を開始しました。');
    }

    /**
     * 棚卸表。実施中は帳簿の数と差を出さない（確定済・取りやめでは出す。design.html D9）。
     */
    public function show(Stocktake $stocktake): View
    {
        Gate::authorize(PermissionCode::InventoryView->value);

        $stocktake->load(['warehouse', 'startedBy', 'confirmedBy', 'cancelledBy', 'details.product', 'details.lot', 'details.countedBy'])
            ->loadCount([
                'details as counted_count' => fn ($detail) => $detail->whereNotNull('counted_quantity'),
            ]);

        return view('stocktakes.show', ['stocktake' => $stocktake]);
    }

    public function cancel(ChangeStocktakeStatusRequest $request, Stocktake $stocktake): RedirectResponse
    {
        $error = $this->recorder->cancel($stocktake, (int) $request->validated('version'), Auth::id());

        if ($error !== null) {
            return redirect()->route('stocktakes.show', $stocktake)->with('error', $error);
        }

        return redirect()->route('stocktakes.show', $stocktake)->with('status', '棚卸を取りやめました。');
    }

    /**
     * 一覧の状態の初期値：実施中・確定済（取りやめを除く）。
     *
     * @return array<int, int>
     */
    private function defaultStatuses(): array
    {
        return [StocktakeStatus::InProgress->value, StocktakeStatus::Confirmed->value];
    }
}
