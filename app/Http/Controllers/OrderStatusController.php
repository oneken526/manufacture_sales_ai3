<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Exceptions\FulfillmentException;
use App\Exceptions\StockOperationException;
use App\Http\Requests\Order\UpdateOrderStatusRequest;
use App\Models\Order;
use App\Services\CreditChecker;
use App\Services\Fulfillment\OrderProgress;
use App\Services\Fulfillment\OrderReverter;
use App\Services\OrderStatusService;
use App\Support\Decimal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

/**
 * 受注のステータス変更（受注確定／作成中へ戻す／キャンセル）。
 *
 * ステータスを変える操作はすべてこの1本に集約する。遷移可否の確認・ステータス更新・履歴の追記を
 * 1箇所で行うため（design.html S4 / design_order.html「ステータス変更で更新するカラム」）。
 * 004の在庫引当・出荷、005の請求、007の承認も同じ入口を経由させる。
 *
 * 与信チェック（受注確定時）はフェーズ4で追加する。確定の経路をここに1本化してあるため、
 * CreditCheckerの呼び出しと credit_exceeded_amount の受け渡しをこのメソッドへ足すだけで済む。
 *
 * 004b：完了（5）との行き来は自動の遷移（OrderProgress）だけが行い、この画面からは送らせない。
 * 受注確定の前に、区分1の全行に出荷倉庫があるかを確かめる（004b design.html S2・S3）。
 */
class OrderStatusController extends Controller
{
    public function __construct(
        private readonly OrderStatusService $statusService,
        private readonly CreditChecker $creditChecker,
        private readonly OrderReverter $reverter,
        private readonly OrderProgress $progress,
    ) {}

    public function update(UpdateOrderStatusRequest $request, Order $order): RedirectResponse
    {
        $data = $request->validated();
        $to = OrderStatus::from((int) $data['status']);

        // 画面から動かせるのは 1→2・1→6・2→1・2→6 だけ。完了（5）との行き来は出荷確定・打ち切り・確定の取り消しが
        // 自動で行う（004b design.html S2）。受け付ける値に受注確定（2）があるため、完了の受注からの 5→2 をここで止める。
        if (! $order->status->allowsManualTransitionTo($to)) {
            return redirect()->route('orders.show', $order)->with('error', sprintf(
                'この受注は「%s」から「%s」へ変更できません。画面を開き直して最新の状態を確認してください。',
                $order->status->label(),
                $to->label()
            ));
        }

        // 受注確定の前に、区分1の全行に出荷倉庫があるかを確かめる（004b design.html S3）。
        if ($to === OrderStatus::Confirmed) {
            $missing = $order->lineNosWithoutWarehouse();

            if ($missing !== []) {
                return redirect()->route('orders.show', $order)->with('error', sprintf(
                    '出荷倉庫が入っていない行があります（%s）。受注を編集して出荷倉庫を選んでください。',
                    implode('・', array_map(fn (int $lineNo) => '行 '.$lineNo, $missing))
                ));
            }
        }

        // 作成中へ戻す・キャンセルは、出荷が始まる前だけ。引当があれば同じトランザクションで外す（004b design.html S8）。
        // 引当の解除はコントローラーに書かず、状態の変更と引当の解除をまとめたサービスに置く（design_order.html）。
        if ($to === OrderStatus::Draft || $to === OrderStatus::Cancelled) {
            try {
                $released = $this->reverter->revert($order, $to, (int) $data['version']);
            } catch (FulfillmentException|StockOperationException $exception) {
                return redirect()->route('orders.show', $order)->with('error', $exception->getMessage());
            }

            $message = $this->successMessage($to);

            if ($released->lineCount > 0) {
                $message .= sprintf('引当 %d 行（合計 %s）を外して在庫に戻しました。', $released->lineCount, Decimal::formatQuantity($released->total));
            }

            return redirect()->route('orders.show', $order)->with('status', $message);
        }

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

        // 受注確定と同じトランザクションで進み具合を決め直す（引当状況・出荷状況を S2 の決め方に合わせる。004b）。
        $error = DB::transaction(function () use ($order, $to, $data, $extra): ?string {
            $error = $this->statusService->change($order, $to, (int) $data['version'], $extra);

            if ($error === null) {
                $this->progress->refresh($order);
            }

            return $error;
        });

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
