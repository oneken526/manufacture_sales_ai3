<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Enums\PermissionCode;
use App\Exceptions\FulfillmentException;
use App\Exceptions\StockOperationException;
use App\Http\Controllers\Concerns\RedirectsFulfillmentFailures;
use App\Http\Requests\Shipment\StoreShipmentRequest;
use App\Models\Order;
use App\Models\Shipment;
use App\Models\Warehouse;
use App\Services\Fulfillment\ShipmentInstructor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * 出荷指示の登録（受注から1件。004b design_shipment.html「出荷指示の登録（受注から）・修正」）。
 *
 * 1つの出荷＝1受注×1倉庫（D6）。倉庫は ?warehouse_id= で受け取り、無い・合わないときは、指示していない引当のある倉庫が
 * 1つならそれ、2つ以上なら受注詳細へ戻して倉庫を選ばせる。
 */
class OrderShipmentController extends Controller
{
    use RedirectsFulfillmentFailures;

    public function __construct(private readonly ShipmentInstructor $instructor) {}

    public function create(Request $request, Order $order): View|RedirectResponse
    {
        Gate::authorize(PermissionCode::ShipmentInstruct->value);

        if ($order->status !== OrderStatus::Confirmed) {
            return redirect()->route('orders.show', $order)->with('error', sprintf('「%s」の受注には出荷指示を出せません。', $order->status->label()));
        }

        $order->load(['customer.deliveryAddresses', 'details.allocations.inventory']);
        $warehouseIds = $order->instructableWarehouseIds();
        $requested = (int) $request->query('warehouse_id');

        if (! in_array($requested, $warehouseIds, true)) {
            if ($warehouseIds === []) {
                return redirect()->route('orders.show', $order)->with('error', '出荷指示を出せる引当がありません（指示していない引当がありません）。');
            }

            if (count($warehouseIds) > 1) {
                return redirect()->route('orders.show', $order)->with('error', '出荷指示を出す倉庫を選んでください（倉庫ごとの「＋ 出荷指示」から開きます）。');
            }

            $requested = $warehouseIds[0];
        }

        $shipment = new Shipment;
        // 出荷予定日の初期値：受注の納期が今日以降なら納期、それ以外は今日（S7）。
        $today = Carbon::today();
        $shipment->planned_shipment_date = $order->delivery_date !== null && $order->delivery_date->greaterThanOrEqualTo($today) ? $order->delivery_date : $today;
        // 届け先の初期値：受注の納品先 → 無ければ得意先の既定の納品先（003 申し送り S1）。
        $shipment->delivery_address_id = $order->delivery_address_id
            ?? $order->customer?->deliveryAddresses->firstWhere('is_default', true)?->id;

        return view('shipments.form', [
            'order' => $order,
            'shipment' => $shipment,
            'warehouse' => Warehouse::withTrashed()->findOrFail($requested),
            'lines' => $this->instructor->formLines($order, $requested),
        ]);
    }

    public function store(StoreShipmentRequest $request, Order $order): RedirectResponse
    {
        $data = $request->validated();

        try {
            $shipment = $this->instructor->create($order, (int) $data['warehouse_id'], $data, (int) $data['version'], Auth::id());
        } catch (FulfillmentException|StockOperationException $exception) {
            return $this->fulfillmentFailure($exception, route('orders.show', $order), route('orders.shipments.create', [$order, 'warehouse_id' => $data['warehouse_id']]));
        }

        return redirect()->route('shipments.show', $shipment)->with('status', sprintf('出荷指示 %s を登録しました。', $shipment->shipment_no));
    }
}
