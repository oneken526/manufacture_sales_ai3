<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ReadsSearchConditions;
use App\Enums\DetailType;
use App\Enums\OrderAllocationStatus;
use App\Enums\OrderShipmentStatus;
use App\Enums\OrderStatus;
use App\Enums\PermissionCode;
use App\Http\Requests\Order\StoreOrderRequest;
use App\Http\Requests\Order\UpdateOrderRequest;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\CreditChecker;
use App\Services\DocumentDetailBuilder;
use App\Services\DocumentDetailSync;
use App\Services\Fulfillment\OrderProgress;
use App\Services\OrderStatusService;
use App\Support\ListPage;
use App\Support\OptionLabel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class OrderController extends Controller
{
    use ReadsSearchConditions;

    public function __construct(
        private readonly DocumentDetailBuilder $detailBuilder,
        private readonly DocumentDetailSync $detailSync,
        private readonly OrderStatusService $statusService,
        private readonly CreditChecker $creditChecker,
        private readonly OrderProgress $progress,
    ) {}

    public function index(Request $request): View|RedirectResponse
    {
        Gate::authorize(PermissionCode::OrderView->value);

        // 自社への絞り込みはBelongsToCompanyのグローバルスコープが自動で行う。
        $query = Order::query()->with(['customer', 'staff']);

        if ($number = trim((string) $request->query('order_no'))) {
            // 前方一致。SO202609 で2026年9月の受注に絞れる（design.html S8）。
            $query->where('order_no', 'like', $number.'%');
        }

        if ($request->filled('customer_id')) {
            $query->where('customer_id', $request->query('customer_id'));
        }

        // 日付範囲は開始・終了をそれぞれ独立した条件として扱う（片側だけでも成立させる）。
        if ($from = $request->query('order_date_from')) {
            $query->whereDate('order_date', '>=', $from);
        }

        if ($to = $request->query('order_date_to')) {
            $query->whereDate('order_date', '<=', $to);
        }

        if ($from = $request->query('delivery_date_from')) {
            $query->whereDate('delivery_date', '>=', $from);
        }

        if ($to = $request->query('delivery_date_to')) {
            $query->whereDate('delivery_date', '<=', $to);
        }

        // 今の enum に無い値（旧「引当済」3・「一部出荷」4。条件を覚えたセッションに残りうる）は無視する（004b design.html S1・S2）。
        $checked = $this->checkedValues($request, 'status', $this->defaultStatuses());
        $statuses = $this->knownValues($checked, OrderStatus::values());

        // 送られた値がすべて今の enum に無い値なら、既定（作成中・受注確定・完了）に戻す（絞り込みなしにしてキャンセルまで出さない）。
        if ($checked !== [] && $statuses === []) {
            $statuses = $this->defaultStatuses();
        }

        if ($statuses !== []) {
            $query->whereIn('status', $statuses);
        }

        // 引当状況・出荷状況（004b）。未選択なら絞り込まない。列にバッジが出るステータスの受注だけに当てる
        // （作成中・キャンセルは常に未引当・未出荷で、表示は「—」のため。表示と絞り込みの結果をそろえる）。
        $allocationStatuses = $this->knownValues($this->checkedValues($request, 'allocation_status', []), OrderAllocationStatus::values());

        if ($allocationStatuses !== []) {
            $query->whereIn('allocation_status', $allocationStatuses)
                ->whereIn('status', array_map(fn (OrderStatus $status) => $status->value, OrderAllocationStatus::meaningfulFor()));
        }

        $shipmentStatuses = $this->knownValues($this->checkedValues($request, 'shipment_status', []), OrderShipmentStatus::values());

        if ($shipmentStatuses !== []) {
            $query->whereIn('shipment_status', $shipmentStatuses)
                ->whereIn('status', array_map(fn (OrderStatus $status) => $status->value, OrderShipmentStatus::meaningfulFor()));
        }

        // 出荷倉庫（004b）：その倉庫を出荷倉庫に持つ区分1の行が1行以上ある受注。
        if ($request->filled('warehouse_id')) {
            $warehouseId = (int) $request->query('warehouse_id');
            $query->whereHas('details', fn ($details) => $details
                ->where('detail_type', DetailType::Product->value)
                ->where('warehouse_id', $warehouseId));
        }

        if ($request->filled('staff_id')) {
            $query->where('staff_id', $request->query('staff_id'));
        }

        if ($this->isChecked($request, 'credit_exceeded')) {
            // 与信超過額が記録されている受注だけに絞る（専用画面は作らない。D8）。
            $query->whereNotNull('credit_exceeded_amount');
        }

        // ORDER BYには必ず一意列（id）を含める。
        $orders = $query->orderByDesc('order_date')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        // 覚えたページが削除などで最後のページを超えたら、最後のページを出す（design.html S8）。
        if ($redirect = ListPage::redirectIfBeyondLast($orders, $request)) {
            return $redirect;
        }

        return view('orders.index', [
            'orders' => $orders,
            // 検索条件の選択肢は入力フォームと違い無効化されたものも含める。
            // 得意先はコンボボックスで「コード 名称」を表示し、削除済みに印を付けるためモデルで渡す。
            'customerOptions' => Customer::withTrashed()->orderBy('code')->get(),
            'staffOptions' => User::where('is_staff', true)->orderBy('name')->pluck('name', 'id')->all(),
            // 出荷倉庫の検索は、無効・不良品も除かない全倉庫（過去の受注を探すため。design_order.html「受注一覧」）。
            'warehouseOptions' => Warehouse::withTrashed()->orderBy('code')->get()
                ->mapWithKeys(fn (Warehouse $warehouse) => [$warehouse->id => OptionLabel::of($warehouse)])
                ->all(),
            'defaultStatuses' => $this->defaultStatuses(),
        ]);
    }

    public function create(): View
    {
        Gate::authorize(PermissionCode::OrderCreate->value);

        $order = new Order();
        $order->order_date = Carbon::today();
        // 納期の初期値は空（受注日のような既定値を置かない。design_order.html）。
        $order->staff_id = Auth::user()->is_staff ? Auth::id() : null;

        return view('orders.form', $this->formViewData($order));
    }

    public function store(StoreOrderRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $customer = Customer::findOrFail($data['customer_id']);
        $prepared = $this->detailBuilder->build($data['details'], $customer->rounding_method, withWarehouse: true);

        $order = new Order();
        $order->company_id = Auth::user()->company_id;
        // 直接受注のため変換元の見積は持たない（見積からの変換はフェーズ4）。
        $order->quotation_id = null;
        $order->customer_id = $customer->getKey();
        $order->staff_id = $data['staff_id'];
        $order->order_date = $data['order_date'];
        $order->delivery_date = $data['delivery_date'];
        $order->delivery_address_id = $data['delivery_address_id'] ?? null;
        $order->warehouse_id = $data['warehouse_id'] ?? null;
        $order->status = OrderStatus::Draft;
        $order->subtotal_amount = $prepared['amounts']['subtotal'];
        $order->tax_amount = $prepared['amounts']['tax'];
        $order->total_amount = $prepared['amounts']['total'];
        $order->credit_exceeded_amount = null;
        $order->version = 1;

        $saved = $order->saveWithDocumentNumber(
            Carbon::parse($data['order_date']),
            function (Order $saved) use ($prepared): void {
                $this->detailSync->sync($saved->details(), $prepared['rows']);
                // ステータス履歴の1行目（変更前はNULL）を同じトランザクションで記録する（S4）。
                $this->statusService->recordInitial($saved);
            }
        );

        if (! $saved) {
            return redirect()->route('orders.create')
                ->withInput()
                ->with('error', '受注番号の採番が他の登録と重複しました。もう一度保存してください。');
        }

        return redirect()->route('orders.show', $order)->with('status', '受注を登録しました。');
    }

    public function show(Order $order): View
    {
        Gate::authorize(PermissionCode::OrderView->value);

        $order->load(['customer', 'staff', 'deliveryAddress', 'warehouse', 'quotation', 'details.product', 'details.warehouse', 'details.allocations.inventory.warehouse', 'details.allocations.inventory.lot.product', 'statusHistories.changedBy', 'shipments.warehouse', 'shipments.details', 'detailClosings.orderDetail', 'detailClosings.closedBy', 'returnSlips.shipment']);

        return view('orders.show', [
            'order' => $order,
            // 「＋ 出荷指示」を倉庫ごとに出す（指示していない引当のある倉庫。004b design_order.html「受注詳細」）。
            // 出荷が始まったか（作成中へ戻す・キャンセル／打ち切りのボタンの出し分け。S8）。
            'shipmentStarted' => $order->hasShipmentStarted(),
            'instructableWarehouses' => Warehouse::withTrashed()->whereIn('id', $order->instructableWarehouseIds())->orderBy('code')->get(),
            // 打ち切りのボタン（打ち切りの画面を開ける条件と同じ。S8）。
            'closable' => $order->closingRejectReason() === null,
            // 作成中へ戻す・キャンセル・引当解除の確認の文に出す行数・合計。
            'allocatedTotals' => $order->allocatedTotals(),
            'releasableTotals' => $order->releasableTotals(),
            // 税率ごとの内訳は保存済みの明細から集計する。金額の3列は保存された値をそのまま表示する。
            'breakdown' => $this->detailBuilder->breakdownOf($order->details, $order->customer->rounding_method),
        ]);
    }

    public function edit(Order $order): View|RedirectResponse
    {
        Gate::authorize(PermissionCode::OrderUpdate->value);

        if (! $order->isEditable()) {
            // 確定済みの受注は「作成中へ戻す」を経由させる（D12）。
            return redirect()->route('orders.show', $order)->with(
                'error',
                sprintf('「%s」の受注は編集できません。内容を変更するには作成中へ戻してください。', $order->status->label())
            );
        }

        $order->load(['details.product']);

        return view('orders.form', $this->formViewData($order));
    }

    public function update(UpdateOrderRequest $request, Order $order): RedirectResponse
    {
        $data = $request->validated();
        $customer = Customer::findOrFail($data['customer_id']);
        $prepared = $this->detailBuilder->build($data['details'], $customer->rounding_method, withWarehouse: true);

        $updated = DB::transaction(function () use ($order, $data, $customer, $prepared): bool {
            $applied = $order->updateWithVersion([
                'customer_id' => $customer->getKey(),
                'staff_id' => $data['staff_id'],
                'order_date' => $data['order_date'],
                'delivery_date' => $data['delivery_date'],
                'delivery_address_id' => $data['delivery_address_id'] ?? null,
                'warehouse_id' => $data['warehouse_id'] ?? null,
                'subtotal_amount' => $prepared['amounts']['subtotal'],
                'tax_amount' => $prepared['amounts']['tax'],
                'total_amount' => $prepared['amounts']['total'],
            ], (int) $data['version']);

            if (! $applied) {
                return false;
            }

            // 明細は差分更新する。出荷済数・請求済数は編集保存で触らない（004・005が更新する値）。
            $this->detailSync->sync($order->details(), $prepared['rows']);

            // 明細が変わるため進み具合を決め直す（作成中は 未引当／未出荷。004b design.html S2）。
            // ステータスは変わらないため履歴は追記しない（design_order.html「保存（編集）」）。
            $this->progress->refresh($order);

            return true;
        });

        if (! $updated) {
            // 競合時は入力値を復元しない（design.html S6）。
            return redirect()->route('orders.show', $order)->with(
                'error',
                Order::CONFLICT_MESSAGE
            );
        }

        return redirect()->route('orders.show', $order)->with('status', '受注を更新しました。');
    }

    public function destroy(Order $order): RedirectResponse
    {
        Gate::authorize(PermissionCode::OrderDelete->value);

        if (! $order->isDeletable()) {
            // 確定後は削除ではなくキャンセルを使う（伝票として残すため）。
            return redirect()->route('orders.show', $order)->with(
                'error',
                '作成中以外の受注は削除できません。確定済みの受注はキャンセルしてください。'
            );
        }

        $order->delete();

        return redirect()->route('orders.index')->with('status', '受注を削除しました。');
    }

    /**
     * 入力フォームへ渡す選択肢。画面のセレクトボックスとFormRequestの検証を同じ範囲に揃える。
     *
     * @return array<string, mixed>
     */
    private function formViewData(Order $order): array
    {
        $currentProductIds = $order->exists
            ? $order->details()->whereNotNull('product_id')->pluck('product_id')->all()
            : [];

        // 納品先は得意先ごとに持つため、得意先と一緒に読み込む（得意先ごとに問い合わせるとN+1になる）。
        // 既定納品先を先頭にし、以降は登録順（design_order.html「選択肢」）。
        $customers = Customer::selectable($order->customer_id)
            ->with(['deliveryAddresses' => fn ($query) => $query->orderByDesc('is_default')->orderBy('id')])
            ->orderBy('code')
            ->get();

        return [
            'order' => $order,
            'customerOptions' => $customers,
            'staffOptions' => User::selectableStaff($order->staff_id)->orderBy('name')->get(),
            // サーバー側の検証（ValidatesDocumentDetails）と同じスコープで範囲を決める。
            'productOptions' => Product::selectableIncluding($currentProductIds)->orderBy('code')->get(),
            // 出荷倉庫（ヘッダ・区分1の行。004b design.html S3）。FormRequest の検証と同じ範囲。
            'warehouseOptions' => Order::shippingWarehouseOptions($order)->get(),
            // 得意先を選んだときにヘッダへ入れる既定の出荷倉庫（得意先ID => 倉庫ID。無効にした倉庫は入れない）。
            'customerWarehouses' => $this->customerDefaultWarehouses($customers),
            // 納品先は得意先ごとに持つ。得意先を変えたら選択肢を入れ替えるため、全得意先分を画面へ渡す。
            // customer_delivery_addressesはcompany_idを持たないため、必ず得意先経由で取得する。
            // 得意先を選んだ時点に与信限度額と現在の使用額を表示する（確定操作まで気づけない状態に
            // しないため。design.html S7）。得意先は画面上で切り替わるので選択肢ぶんを先に渡す。
            'creditStatuses' => $this->creditChecker->statusOfMany($customers),
            'deliveryAddressOptions' => $customers->mapWithKeys(fn (Customer $customer) => [
                $customer->id => $customer->deliveryAddresses
                    ->map(fn ($address) => $address->only(['id', 'name', 'is_default']))
                    ->values(),
            ])->all(),
        ];
    }

    /**
     * 得意先ID => 受注の出荷倉庫の初期値（得意先の既定の出荷倉庫。無効・不良品・削除した倉庫なら null）。
     * Customer::defaultShippingWarehouseId() と同じ判定を、使える倉庫のIDを1回だけ読んで行う（得意先ごとに問い合わせない）。
     *
     * @param  Collection<int, Customer>  $customers
     * @return array<int, int|null>
     */
    private function customerDefaultWarehouses(Collection $customers): array
    {
        $usable = array_flip(Warehouse::query()->shippable()->where('is_active', true)->pluck('id')->all());

        return $customers->mapWithKeys(fn (Customer $customer) => [
            $customer->id => isset($usable[$customer->default_warehouse_id]) ? (int) $customer->default_warehouse_id : null,
        ])->all();
    }

    /**
     * 検索条件の値のうち、今の enum にある値だけを残す（無い値は無視する。004b design.html S1）。
     *
     * @param  array<int, int>  $values
     * @param  array<int, int>  $known
     * @return array<int, int>
     */
    private function knownValues(array $values, array $known): array
    {
        return array_values(array_intersect($values, $known));
    }

    /**
     * 既定で絞り込むステータス：作成中・受注確定・完了。キャンセルを除外する（003 design.html S8・004b design.html S2）。
     *
     * @return array<int, int>
     */
    private function defaultStatuses(): array
    {
        return [
            OrderStatus::Draft->value,
            OrderStatus::Confirmed->value,
            OrderStatus::Completed->value,
        ];
    }
}
