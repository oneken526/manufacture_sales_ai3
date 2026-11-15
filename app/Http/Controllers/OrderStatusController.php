<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Http\Requests\Order\UpdateOrderStatusRequest;
use App\Models\Order;
use App\Services\CreditChecker;
use App\Services\OrderStatusService;
use Illuminate\Http\RedirectResponse;

/**
 * 受注のステータス変更（受注確定／作成中へ戻す／キャンセル）。
 *
 * ステータスを変える操作はすべてこの1本に集約する。遷移可否の確認・ステータス更新・履歴の追記を
 * 1箇所で行うため（design.html S4 / design_order.html「ステータス変更で更新するカラム」）。
 * 004の在庫引当・出荷、005の請求、007の承認も同じ入口を経由させる。
 *
 * 与信チェック（受注確定時）はフェーズ4で追加する。確定の経路をここに1本化してあるため、
 * CreditCheckerの呼び出しと credit_exceeded_amount の受け渡しをこのメソッドへ足すだけで済む。
 */
class OrderStatusController extends Controller
{
    public function __construct(
        private readonly OrderStatusService $statusService,
        private readonly CreditChecker $creditChecker,
    ) {}

    public function update(UpdateOrderStatusRequest $request, Order $order): RedirectResponse
    {
        $data = $request->validated();
        $to = OrderStatus::from((int) $data['status']);

        // 受注確定（1（作成中）→2（受注確定））のときだけ与信チェックを通す（共通ルール S7）。
        // 超過していても止めず、確定時点の超過額を記録して警告を出す（D8）。差し戻して再確定した
        // 場合もこの経路を通るため、変更後の金額であらためてチェックが走り超過額が上書きされる。
        $warning = null;
        $extra = [];

        if ($to === OrderStatus::Confirmed) {
            $total = (string) $order->total_amount;
            $extra['credit_exceeded_amount'] = $this->creditChecker->exceededAmount($order->customer, $total);
            $warning = $this->creditChecker->warningMessage($order->customer, $total);
        }

        $error = $this->statusService->change($order, $to, (int) $data['version'], $extra);

        if ($error !== null) {
            // 業務的な拒否は例外ではなくリダイレクト＋エラー表示で返す（001・002のパターン）。
            return redirect()->route('orders.show', $order)->with('error', $error);
        }

        $redirect = redirect()->route('orders.show', $order)->with('status', $this->successMessage($to));

        if ($warning !== null) {
            $redirect->with('warning', $warning);
        }

        return $redirect;
    }

    /**
     * 操作ごとの完了メッセージ（design_order.html「操作と処理」の「完了後」）。
     */
    private function successMessage(OrderStatus $to): string
    {
        return match ($to) {
            OrderStatus::Confirmed => '受注確定しました。',
            OrderStatus::Draft => '作成中へ戻しました。',
            OrderStatus::Cancelled => '受注をキャンセルしました。',
            default => 'ステータスを変更しました。',
        };
    }
}
