<?php

namespace App\Http\Controllers;

use App\Enums\PermissionCode;
use App\Enums\WarehouseType;
use App\Exceptions\FulfillmentException;
use App\Exceptions\StockOperationException;
use App\Http\Controllers\Concerns\RedirectsFulfillmentFailures;
use App\Http\Requests\ReturnSlip\StoreReturnRequest;
use App\Models\Shipment;
use App\Models\Warehouse;
use App\Services\Fulfillment\ReturnRecorder;
use App\Support\OptionLabel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * 返品の登録（出荷詳細の「＋ 返品」から。004b design_return.html「返品の登録」）。処理の本体は ReturnRecorder。
 *
 * 開ける条件：出荷が出荷済で、返品できる数が残っている明細がある。外れたら出荷詳細へ戻し、理由を赤で出す。
 */
class ShipmentReturnController extends Controller
{
    use RedirectsFulfillmentFailures;

    public function __construct(private readonly ReturnRecorder $recorder) {}

    public function create(Shipment $shipment): View|RedirectResponse
    {
        Gate::authorize(PermissionCode::ReturnCreate->value);

        $shipment->load(['order.customer', 'warehouse', 'deliveryAddress', 'details.orderDetail.product', 'details.inventory.lot.product', 'details.returnDetails.returnSlip']);

        if (! $shipment->isShipped()) {
            return redirect()->route('shipments.show', $shipment)->with('error', '出荷済の出荷だけ返品できます。');
        }

        // 確定数が0より大きい出荷明細だけを出す。
        $lines = $shipment->details->filter(fn ($detail) => bccomp((string) $detail->quantity, '0', 2) > 0)->values();

        if (! $shipment->hasReturnableQuantity()) {
            return redirect()->route('shipments.show', $shipment)->with('error', 'この出荷には返品できる数が残っていません。');
        }

        $warehouses = Warehouse::query()->where('is_active', true)->orderBy('code')->get();

        return view('returns.form', [
            'shipment' => $shipment,
            'lines' => $lines,
            // 良品＝有効な通常の倉庫／不良品＝有効な不良品の倉庫。区分を変えると選択肢と初期値が入れ替わる（Alpine.js）。
            'goodWarehouses' => $warehouses->where('warehouse_type', WarehouseType::Normal)->map(fn ($w) => ['value' => $w->id, 'label' => OptionLabel::of($w)])->values()->all(),
            'defectiveWarehouses' => $warehouses->where('warehouse_type', WarehouseType::Defective)->map(fn ($w) => ['value' => $w->id, 'label' => OptionLabel::of($w)])->values()->all(),
            'defaultGoodWarehouseId' => $shipment->warehouse_id,
            'defaultDefectiveWarehouseId' => ReturnRecorder::defaultDefectiveWarehouseId($shipment->warehouse),
        ]);
    }

    public function store(StoreReturnRequest $request, Shipment $shipment): RedirectResponse
    {
        try {
            $return = $this->recorder->register($shipment, $request->validated(), Auth::id());
        } catch (FulfillmentException|StockOperationException $exception) {
            return $this->fulfillmentFailure($exception, route('shipments.show', $shipment), route('shipments.returns.create', $shipment));
        }

        return redirect()->route('returns.show', $return)->with('status', sprintf('返品 %s を登録しました。', $return->return_no));
    }
}
