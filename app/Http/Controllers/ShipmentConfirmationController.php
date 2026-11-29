<?php

namespace App\Http\Controllers;

use App\Enums\PermissionCode;
use App\Exceptions\FulfillmentException;
use App\Exceptions\StockOperationException;
use App\Http\Controllers\Concerns\RedirectsFulfillmentFailures;
use App\Http\Requests\Shipment\ConfirmShipmentRequest;
use App\Models\Shipment;
use App\Services\Fulfillment\ShipmentConfirmer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * 出荷確定（1件。004b design_shipment.html「出荷確定」）。処理の本体は ShipmentConfirmer（まとめて確定と共用）。
 */
class ShipmentConfirmationController extends Controller
{
    use RedirectsFulfillmentFailures;

    public function __construct(private readonly ShipmentConfirmer $confirmer) {}

    public function create(Shipment $shipment): View|RedirectResponse
    {
        Gate::authorize(PermissionCode::ShipmentConfirm->value);

        if (! $shipment->isInstructed()) {
            return redirect()->route('shipments.show', $shipment)->with('error', 'この出荷はすでに確定しています。');
        }

        $shipment->load(['order.customer', 'warehouse', 'details.orderDetail.product', 'details.inventory.lot.product']);

        return view('shipments.confirm', [
            'shipment' => $shipment,
            // 棚卸中の倉庫は画面の上に帯を出す（確定のボタンは出す。押すとサービスで止まる）。
            'stocktake' => $shipment->warehouse?->inProgressStocktake(),
        ]);
    }

    public function store(ConfirmShipmentRequest $request, Shipment $shipment): RedirectResponse
    {
        $data = $request->validated();

        try {
            $completed = $this->confirmer->confirm($shipment, $data['lines'], $data['shipment_date'], (int) $data['version'], Auth::id());
        } catch (FulfillmentException|StockOperationException $exception) {
            return $this->fulfillmentFailure($exception, route('shipments.show', $shipment), route('shipments.confirmation.create', $shipment));
        }

        $message = sprintf('出荷 %s を確定しました。', $shipment->shipment_no);

        if ($completed) {
            $message .= sprintf('受注 %s が完了しました。', $shipment->order()->value('order_no'));
        }

        return redirect()->route('shipments.show', $shipment)->with('status', $message);
    }
}
