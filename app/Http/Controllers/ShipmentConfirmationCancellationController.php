<?php

namespace App\Http\Controllers;

use App\Exceptions\FulfillmentException;
use App\Exceptions\StockOperationException;
use App\Http\Requests\Shipment\CancelShipmentConfirmationRequest;
use App\Models\Shipment;
use App\Services\Fulfillment\ShipmentConfirmer;
use Illuminate\Http\RedirectResponse;

/**
 * 出荷確定の取り消し（004b design_shipment.html「出荷確定の取り消し」）。
 *
 * 取り消せない理由（取り消していない返品・棚卸の条件・棚卸中）は、ボタンは出したまま、押したときに赤で出す（004a の取り消しと同じ）。
 */
class ShipmentConfirmationCancellationController extends Controller
{
    public function __construct(private readonly ShipmentConfirmer $confirmer) {}

    public function store(CancelShipmentConfirmationRequest $request, Shipment $shipment): RedirectResponse
    {
        try {
            $this->confirmer->cancelConfirmation($shipment, (int) $request->validated('version'));
        } catch (FulfillmentException|StockOperationException $exception) {
            return redirect()->route('shipments.show', $shipment)->with('error', $exception->getMessage());
        }

        return redirect()->route('shipments.show', $shipment)->with('status', sprintf('出荷 %s の確定を取り消しました。出荷指示済に戻っています。', $shipment->shipment_no));
    }
}
