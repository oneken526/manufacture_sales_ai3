<?php

namespace App\Http\Controllers;

use App\Enums\InventoryDocumentStatus;
use App\Enums\PermissionCode;
use App\Enums\ReturnCondition;
use App\Exceptions\FulfillmentException;
use App\Exceptions\StockOperationException;
use App\Http\Controllers\Concerns\ReadsSearchConditions;
use App\Http\Requests\ReturnSlip\CancelReturnRequest;
use App\Models\Customer;
use App\Models\Inventory;
use App\Models\ReturnSlip;
use App\Services\Fulfillment\ReturnRecorder;
use App\Support\ListPage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * 返品一覧・返品詳細・返品の取り消し（004b design_return.html）。返品の登録は出荷から（ShipmentReturnController）。
 * クラス名は PHP の予約語 return を避けて ReturnSlip に合わせた。
 */
class ReturnSlipController extends Controller
{
    use ReadsSearchConditions;

    public function __construct(private readonly ReturnRecorder $recorder) {}

    public function index(Request $request): View|RedirectResponse
    {
        Gate::authorize(PermissionCode::ReturnView->value);

        $query = ReturnSlip::query()->with(['shipment.order.customer', 'createdBy', 'details.shipmentDetail.orderDetail']);

        if ($number = trim((string) $request->query('return_no'))) {
            $query->where('return_no', 'like', $number.'%');
        }

        if ($number = trim((string) $request->query('shipment_no'))) {
            $query->whereHas('shipment', fn (Builder $shipment) => $shipment->withTrashed()->where('shipment_no', 'like', $number.'%'));
        }

        if ($request->filled('customer_id')) {
            $query->whereHas('shipment.order', fn (Builder $order) => $order->where('customer_id', $request->query('customer_id')));
        }

        if ($from = $request->query('return_date_from')) {
            $query->whereDate('return_date', '>=', $from);
        }

        if ($to = $request->query('return_date_to')) {
            $query->whereDate('return_date', '<=', $to);
        }

        if ($request->filled('reason')) {
            $query->where('reason', $request->query('reason'));
        }

        $statuses = array_values(array_intersect(
            $this->checkedValues($request, 'status', [InventoryDocumentStatus::Registered->value]),
            InventoryDocumentStatus::values()
        ));

        if ($statuses !== []) {
            $query->whereIn('status', $statuses);
        }

        $returns = $query->orderByDesc('return_date')->orderByDesc('id')->paginate(20)->withQueryString();

        if ($redirect = ListPage::redirectIfBeyondLast($returns, $request)) {
            return $redirect;
        }

        return view('returns.index', [
            'returns' => $returns,
            'customerOptions' => Customer::withTrashed()->orderBy('code')->get(),
            'defaultStatuses' => [InventoryDocumentStatus::Registered->value],
            'defective' => ReturnCondition::Defective,
        ]);
    }

    public function show(ReturnSlip $return): View
    {
        Gate::authorize(PermissionCode::ReturnView->value);

        $return->load(['shipment.order.customer', 'createdBy', 'cancelledBy', 'details.warehouse', 'details.shipmentDetail.orderDetail.product', 'details.shipmentDetail.inventory.lot']);

        // 明細の行から在庫詳細へのリンク（入れた倉庫×商品×元のロットの在庫の行。返品明細のID => 在庫ID）。
        $inventoryIds = [];

        foreach ($return->details as $detail) {
            $source = $detail->shipmentDetail?->inventory;

            if ($source !== null) {
                $inventoryIds[$detail->id] = Inventory::query()
                    ->where('warehouse_id', $detail->warehouse_id)
                    ->where('product_id', $source->product_id)
                    ->where('lot_key', $source->lot_id ?? 0)
                    ->value('id');
            }
        }

        return view('returns.show', ['return' => $return, 'inventoryIds' => $inventoryIds]);
    }

    public function cancel(CancelReturnRequest $request, ReturnSlip $return): RedirectResponse
    {
        try {
            $this->recorder->cancel($return, (int) $request->validated('version'), Auth::id());
        } catch (FulfillmentException|StockOperationException $exception) {
            return redirect()->route('returns.show', $return)->with('error', $exception->getMessage());
        }

        return redirect()->route('returns.show', $return)->with('status', sprintf('返品 %s を取り消しました。', $return->return_no));
    }
}
