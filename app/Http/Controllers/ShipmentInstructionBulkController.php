<?php

namespace App\Http\Controllers;

use App\Enums\DetailType;
use App\Enums\OrderStatus;
use App\Enums\PermissionCode;
use App\Http\Requests\Shipment\StoreBulkShipmentInstructionRequest;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Warehouse;
use App\Services\Fulfillment\ShipmentInstructor;
use App\Support\OptionLabel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * 出荷指示の一括作成（004b design_shipment.html「出荷指示の一括作成」）。
 *
 * 倉庫（必須）・納期（この日まで）・得意先で対象の受注を探し、選んだ受注ごとに出荷指示を作る（1受注＝1出荷＝1トランザクション）。
 * 処理の本体は ShipmentInstructor::bulkCreate()。数を減らして一部だけ先に出したいときは、作ったあとに出荷指示を修正する。
 */
class ShipmentInstructionBulkController extends Controller
{
    /** 一覧に出す上限。超えたら「条件を絞ってください」を出して先頭の分だけ出す。 */
    private const LIMIT = 200;

    public function __construct(private readonly ShipmentInstructor $instructor) {}

    public function create(Request $request): View
    {
        Gate::authorize(PermissionCode::ShipmentInstruct->value);

        $warehouses = Warehouse::query()->shippable()->orderBy('code')->get();
        $warehouseId = $request->filled('warehouse_id') ? (int) $request->query('warehouse_id') : null;
        $warehouse = $warehouseId === null ? null : $warehouses->firstWhere('id', $warehouseId);
        $rows = collect();
        $overLimit = false;

        if ($warehouse !== null) {
            $orders = $this->targetQuery($warehouse->id, $request)->limit(self::LIMIT + 1)->get();
            $overLimit = $orders->count() > self::LIMIT;

            $orders = $orders->take(self::LIMIT)->values();
            $summaries = $this->instructor->bulkSummaries($orders->pluck('id')->all(), $warehouse->id);
            $rows = $orders->map(fn (Order $order) => ['order' => $order, 'summary' => $summaries[$order->id]]);
        }

        return view('shipment-instructions.bulk', [
            'warehouseOptions' => $warehouses->mapWithKeys(fn (Warehouse $item) => [$item->id => OptionLabel::of($item)])->all(),
            'customerOptions' => Customer::withTrashed()->orderBy('code')->get(),
            'warehouse' => $warehouse,
            'rows' => $rows,
            'overLimit' => $overLimit,
            'limit' => self::LIMIT,
        ]);
    }

    public function store(StoreBulkShipmentInstructionRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $result = $this->instructor->bulkCreate(array_map('intval', $data['order_ids']), (int) $data['warehouse_id'], $data['planned_shipment_date'], Auth::id());

        $redirect = redirect()->route('shipment-instructions.bulk.create');

        if ($result['created'] !== []) {
            $redirect->with('status', sprintf(
                '出荷指示を %d 件作りました（%s から %s）。',
                count($result['created']),
                $result['created'][0],
                $result['created'][count($result['created']) - 1]
            ));
        }

        if ($result['failed'] !== []) {
            $redirect->with('bulk_failed', $result['failed']);
        }

        return $redirect;
    }

    /**
     * 対象の受注：受注確定で、その倉庫を指す引当の行に、期限切れでないロットの指示していない分がある受注（S10）。
     * 期限切れの除外は SQL で行い、200件の上限・「条件を絞ってください」の判定が画面の行数とずれないようにする。
     * 並びは納期の昇順（空は最後）→ 受注日 → 受注番号。
     */
    private function targetQuery(int $warehouseId, Request $request): Builder
    {
        $today = CarbonImmutable::today()->format('Y-m-d');

        return Order::query()
            ->with(['customer.deliveryAddresses', 'deliveryAddress'])
            ->where('status', OrderStatus::Confirmed->value)
            ->whereHas('details', fn (Builder $detail) => $detail
                ->where('detail_type', DetailType::Product->value)
                ->whereHas('allocations', fn (Builder $allocation) => $allocation
                    ->whereColumn('instructed_quantity', '<', 'quantity')
                    ->whereHas('inventory', fn (Builder $inventory) => $inventory
                        ->where('warehouse_id', $warehouseId)
                        // 期限切れ＝賞味期限 < 今日（Lot::expiryStatus() と同じ境界）。ロット無し・期限が空は対象。
                        ->where(fn (Builder $lot) => $lot
                            ->whereNull('lot_id')
                            ->orWhereHas('lot', fn (Builder $query) => $query->whereNull('expiry_date')->orWhere('expiry_date', '>=', $today))))))
            ->when($request->filled('delivery_date_to'), fn (Builder $query) => $query->whereNotNull('delivery_date')->whereDate('delivery_date', '<=', $request->query('delivery_date_to')))
            ->when($request->filled('customer_id'), fn (Builder $query) => $query->where('customer_id', $request->query('customer_id')))
            ->orderByRaw('delivery_date IS NULL')
            ->orderBy('delivery_date')
            ->orderBy('order_date')
            ->orderBy('order_no');
    }
}
