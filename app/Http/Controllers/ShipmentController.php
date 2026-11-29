<?php

namespace App\Http\Controllers;

use App\Enums\PermissionCode;
use App\Enums\ShipmentStatus;
use App\Exceptions\FulfillmentException;
use App\Exceptions\StockOperationException;
use App\Http\Controllers\Concerns\ReadsSearchConditions;
use App\Http\Controllers\Concerns\RedirectsFulfillmentFailures;
use App\Http\Requests\Shipment\CancelShipmentRequest;
use App\Http\Requests\Shipment\UpdateShipmentRequest;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\Warehouse;
use App\Services\Fulfillment\ShipmentInstructor;
use App\Support\ListPage;
use App\Support\OptionLabel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * 出荷一覧・出荷詳細・出荷指示の修正と取り消し（004b design_shipment.html）。
 *
 * 出荷指示の登録は受注から（OrderShipmentController）、出荷確定は ShipmentConfirmationController、確定の取り消しは
 * ShipmentConfirmationCancellationController。処理の本体は app/Services/Fulfillment のサービスに置き、ここは入力を渡すだけ。
 */
class ShipmentController extends Controller
{
    use ReadsSearchConditions, RedirectsFulfillmentFailures;

    public function __construct(private readonly ShipmentInstructor $instructor) {}

    public function index(Request $request): View|RedirectResponse
    {
        Gate::authorize(PermissionCode::ShipmentView->value);

        // 自社への絞り込みは BelongsToCompany、取り消した出荷指示（論理削除）を出さないのは SoftDeletes が行う。
        $query = Shipment::query()->with(['order.customer', 'warehouse', 'deliveryAddress', 'details.orderDetail', 'details.inventory.lot.product']);

        if ($number = trim((string) $request->query('shipment_no'))) {
            $query->where('shipment_no', 'like', $number.'%');
        }

        if ($number = trim((string) $request->query('order_no'))) {
            $query->whereHas('order', fn (Builder $order) => $order->where('order_no', 'like', $number.'%'));
        }

        if ($request->filled('customer_id')) {
            $query->whereHas('order', fn (Builder $order) => $order->where('customer_id', $request->query('customer_id')));
        }

        if ($request->filled('warehouse_id')) {
            $query->where('warehouse_id', $request->query('warehouse_id'));
        }

        // 日付範囲は開始・終了をそれぞれ独立した条件として扱う（片側だけでも成立させる）。
        foreach (['planned_date' => 'planned_shipment_date', 'shipment_date' => 'shipment_date'] as $name => $column) {
            if ($from = $request->query($name.'_from')) {
                $query->whereDate($column, '>=', $from);
            }

            if ($to = $request->query($name.'_to')) {
                $query->whereDate($column, '<=', $to);
            }
        }

        $statuses = array_values(array_intersect(
            $this->checkedValues($request, 'status', $this->defaultStatuses()),
            ShipmentStatus::values()
        ));

        if ($statuses !== []) {
            $query->whereIn('status', $statuses);
        }

        // その商品の出荷明細を1行以上持つ出荷（明細は company_id を持たないため、ヘッダの関連から絞る）。
        if ($request->filled('product_id')) {
            $query->whereHas('details.orderDetail', fn (Builder $detail) => $detail->where('product_id', $request->query('product_id')));
        }

        // 今日出すものが上に来る（出荷予定日の昇順 → 出荷番号の昇順）。
        $shipments = $query->orderBy('planned_shipment_date')->orderBy('shipment_no')->paginate(20)->withQueryString();

        if ($redirect = ListPage::redirectIfBeyondLast($shipments, $request)) {
            return $redirect;
        }

        return view('shipments.index', [
            'shipments' => $shipments,
            // 検索条件の選択肢は、無効・削除済みも含める（過去の出荷を探すため）。倉庫は通常の倉庫だけ。
            'customerOptions' => Customer::withTrashed()->orderBy('code')->get(),
            'warehouseOptions' => Warehouse::withTrashed()->shippable()->orderBy('code')->get()
                ->mapWithKeys(fn (Warehouse $warehouse) => [$warehouse->id => OptionLabel::of($warehouse)])->all(),
            'productOptions' => Product::withTrashed()->orderBy('code')->get(),
            'defaultStatuses' => $this->defaultStatuses(),
        ]);
    }

    public function show(Shipment $shipment): View
    {
        Gate::authorize(PermissionCode::ShipmentView->value);

        $shipment->load([
            'order.customer', 'warehouse', 'deliveryAddress', 'createdBy', 'confirmedBy',
            'details.orderDetail.product', 'details.inventory.lot.product', 'details.returnDetails.returnSlip',
            'returns',
        ]);

        return view('shipments.show', ['shipment' => $shipment]);
    }

    public function edit(Shipment $shipment): View|RedirectResponse
    {
        Gate::authorize(PermissionCode::ShipmentInstruct->value);

        if (! $shipment->isInstructed()) {
            return redirect()->route('shipments.show', $shipment)->with('error', '確定した出荷は修正できません。');
        }

        $shipment->load(['order.customer.deliveryAddresses', 'warehouse']);

        return view('shipments.form', [
            'order' => $shipment->order,
            'shipment' => $shipment,
            'warehouse' => $shipment->warehouse,
            'lines' => $this->instructor->formLines($shipment->order, $shipment->warehouse_id, $shipment),
        ]);
    }

    public function update(UpdateShipmentRequest $request, Shipment $shipment): RedirectResponse
    {
        try {
            $this->instructor->update($shipment, $request->validated(), (int) $request->validated('version'));
        } catch (FulfillmentException|StockOperationException $exception) {
            return $this->fulfillmentFailure($exception, route('shipments.show', $shipment), route('shipments.edit', $shipment));
        }

        return redirect()->route('shipments.show', $shipment)->with('status', '出荷指示を更新しました。');
    }

    /**
     * 出荷指示の取り消し（出荷指示済のとき。論理削除）。完了後は受注詳細へ。
     */
    public function destroy(CancelShipmentRequest $request, Shipment $shipment): RedirectResponse
    {
        try {
            $this->instructor->cancel($shipment, (int) $request->validated('version'), Auth::id());
        } catch (FulfillmentException|StockOperationException $exception) {
            return redirect()->route('shipments.show', $shipment)->with('error', $exception->getMessage());
        }

        return redirect()->route('orders.show', $shipment->order_id)->with('status', sprintf('出荷指示 %s を取り消しました。', $shipment->shipment_no));
    }

    /**
     * 一覧の状態の初期値：出荷指示済だけ。
     *
     * @return array<int, int>
     */
    private function defaultStatuses(): array
    {
        return [ShipmentStatus::Instructed->value];
    }
}
