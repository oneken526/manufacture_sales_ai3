<?php

namespace App\Http\Controllers;

use App\Enums\PermissionCode;
use App\Exceptions\FulfillmentException;
use App\Exceptions\StockOperationException;
use App\Http\Controllers\Concerns\RedirectsFulfillmentFailures;
use App\Http\Requests\Order\CloseOrderRequest;
use App\Models\Order;
use App\Services\Fulfillment\OrderCloser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * 打ち切り（004b design_order.html「打ち切り」）。処理の本体は OrderCloser。
 *
 * 開ける条件（受注確定・出荷が始まっている・受注残のある区分1の行がある）が外れたら、受注詳細へ戻して理由を赤で出す。
 */
class OrderClosingController extends Controller
{
    use RedirectsFulfillmentFailures;

    public function __construct(private readonly OrderCloser $closer) {}

    public function create(Order $order): View|RedirectResponse
    {
        Gate::authorize(PermissionCode::OrderUpdate->value);

        $order->load(['customer', 'details.allocations', 'details.product']);

        if ($reason = $this->closer->rejectReason($order)) {
            return redirect()->route('orders.show', $order)->with('error', $reason);
        }

        return view('orders.closing', ['order' => $order]);
    }

    public function store(CloseOrderRequest $request, Order $order): RedirectResponse
    {
        $data = $request->validated();

        try {
            $completed = $this->closer->close($order, $data['lines'] ?? [], $data['reason'], (int) $data['version'], Auth::id());
        } catch (FulfillmentException|StockOperationException $exception) {
            return $this->fulfillmentFailure($exception, route('orders.show', $order), route('orders.closing.create', $order));
        }

        $count = count(array_filter($data['lines'] ?? [], fn ($line) => is_array($line) && ($line['quantity'] ?? null) !== null && $line['quantity'] !== ''));
        $message = sprintf('%d 行を打ち切りました。', $count);

        if ($completed) {
            $message .= '受注が完了しました。';
        }

        return redirect()->route('orders.show', $order)->with('status', $message);
    }
}
