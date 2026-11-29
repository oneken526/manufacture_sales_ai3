<?php

namespace App\Http\Controllers;

use App\Http\Requests\Shipment\BulkConfirmShipmentRequest;
use App\Services\Fulfillment\ShipmentConfirmer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;

/**
 * まとめて確定（出荷一覧から。004b design_shipment.html「まとめて確定」）。処理の本体は ShipmentConfirmer::bulkConfirm()。
 *
 * 完了後は出荷一覧（覚えた条件のまま）に結果を出す。確定できなかったものがあれば赤の帯で理由を出す。
 */
class ShipmentBulkConfirmationController extends Controller
{
    public function __construct(private readonly ShipmentConfirmer $confirmer) {}

    public function store(BulkConfirmShipmentRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $result = $this->confirmer->bulkConfirm(array_map('intval', $data['shipment_ids']), $data['shipment_date'], Auth::id());

        $redirect = redirect()->route('shipments.index');
        $message = sprintf('%d 件を確定しました。', count($result['confirmed']));

        if ($result['completed'] !== []) {
            $message .= sprintf('完了した受注：%s。', implode('・', $result['completed']));
        }

        $redirect->with('status', $message);

        if ($result['failed'] !== []) {
            $redirect->with('bulk_failed', $result['failed']);
        }

        return $redirect;
    }
}
