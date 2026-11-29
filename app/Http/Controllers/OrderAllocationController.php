<?php

namespace App\Http\Controllers;

use App\Exceptions\FulfillmentException;
use App\Exceptions\StockOperationException;
use App\Http\Requests\Order\AllocateOrderRequest;
use App\Http\Requests\Order\ReleaseOrderAllocationRequest;
use App\Models\Order;
use App\Services\Fulfillment\AllocationResult;
use App\Services\Fulfillment\OrderAllocator;
use Illuminate\Http\RedirectResponse;

/**
 * 受注詳細の在庫引当・引当解除（004b design_order.html「受注詳細」・design.html S4・S5）。
 *
 * 処理の本体は OrderAllocator（一括引当と共用）。ここは入力を渡し、結果を受注詳細へ知らせるだけ。
 * 在庫が足りないことは正常な結果で、全部引き当てたときは通常の知らせ、一部・引き当てられないときは注意の色で出す（S4）。
 * 業務エラー（競合・状態の違い・在庫の数による拒否）は赤い文字で出し、「何も登録していません。」を添える（S11）。
 */
class OrderAllocationController extends Controller
{
    public function __construct(private readonly OrderAllocator $allocator) {}

    public function store(AllocateOrderRequest $request, Order $order): RedirectResponse
    {
        try {
            $result = $this->allocator->allocate($order, (int) $request->validated('version'));
        } catch (FulfillmentException|StockOperationException $exception) {
            return $this->rejected($order, $exception->getMessage());
        }

        if (! $result->applicable) {
            return $this->rejected($order, $result->reason);
        }

        $redirect = redirect()->route('orders.show', $order);

        return $result->kind() === AllocationResult::ALL
            ? $redirect->with('status', $result->message())
            : $redirect->with('warning', $result->message());
    }

    public function release(ReleaseOrderAllocationRequest $request, Order $order): RedirectResponse
    {
        $detailId = $request->validated('order_detail_id');

        try {
            $result = $this->allocator->release($order, (int) $request->validated('version'), $detailId === null ? null : (int) $detailId);
        } catch (FulfillmentException|StockOperationException $exception) {
            return $this->rejected($order, $exception->getMessage());
        }

        return redirect()->route('orders.show', $order)->with('status', $result->message());
    }

    private function rejected(Order $order, string $message): RedirectResponse
    {
        return redirect()->route('orders.show', $order)->with('error', $message.' 何も登録していません。');
    }
}
