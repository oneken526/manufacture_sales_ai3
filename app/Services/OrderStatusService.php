<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * 受注のステータス変更（design.html S4 / design_order.html「ステータス変更で更新するカラム」）。
 *
 * ステータスを変える経路をこのクラスに集約し、「遷移可否の検証 → ステータス更新 → 履歴の追記」を
 * 同一トランザクションで行う。履歴の記録漏れを防ぐため、**004の在庫引当・出荷、005の請求、
 * 007の承認もこのメソッドを経由させる**（004b の完了との行き来（2→5・5→2）は、受注の進み具合の決め直し
 * App\Services\Fulfillment\OrderProgress がここを通して行う）。
 *
 * 与信超過額のような遷移に付随する更新は、呼び出し側が $extraAttributes で渡す。与信使用額の
 * 算出はフェーズ4のCreditCheckerが持ち、このクラスは金額の意味を知らない。
 *
 * 業務的な拒否は例外ではなく戻り値で返す（001・002のパターン）。見積の
 * QuotationStatusServiceと同じ形にしてある。
 */
class OrderStatusService
{
    /**
     * ステータスを変更する。成功したら null、拒否したら画面へ出すメッセージを返す。
     *
     * 遷移可否の検証と競合検知の2つを拒否理由として区別する必要があるため、bool ではなく
     * メッセージを返す形にしている（どちらも業務的な拒否で、利用者への案内が異なる）。
     *
     * 遷移が許可されていない場合は何も更新せず、履歴も残さない。
     *
     * @param  array<string, mixed>  $extraAttributes  遷移に付随して更新するカラム（例 credit_exceeded_amount）
     */
    public function change(
        Order $order,
        OrderStatus $to,
        int $expectedVersion,
        array $extraAttributes = []
    ): ?string {
        if (! $order->status->canTransitionTo($to)) {
            return sprintf(
                'この受注は「%s」から「%s」へ変更できません。画面を開き直して最新の状態を確認してください。',
                $order->status->label(),
                $to->label()
            );
        }

        $from = $order->status;

        $updated = DB::transaction(function () use ($order, $from, $to, $expectedVersion, $extraAttributes): bool {
            $applied = $order->updateWithVersion(
                array_merge($extraAttributes, ['status' => $to]),
                $expectedVersion
            );

            if (! $applied) {
                return false;
            }

            $this->recordHistory($order, $from, $to);

            return true;
        });

        if (! $updated) {
            return Order::CONFLICT_MESSAGE;
        }

        return null;
    }

    /**
     * 受注の新規登録時に履歴の1行目を記録する（変更前はNULL）。
     *
     * 履歴への書き込みをこのクラスへ集約するため、登録処理から直接インサートしない
     * （design.html S4「新規作成時（作成中への初期設定）は変更前をNULLとして1行目を記録する」）。
     */
    public function recordInitial(Order $order): void
    {
        $this->recordHistory($order, null, $order->status);
    }

    /**
     * 履歴を1行追記する。更新はせず追記のみ（監査証跡）。
     */
    private function recordHistory(Order $order, ?OrderStatus $from, OrderStatus $to): void
    {
        $history = new OrderStatusHistory();
        // 全カラムをサーバーが決めるためfillableを持たない。1項目ずつ明示代入する。
        $history->order_id = $order->getKey();
        $history->from_status = $from;
        $history->to_status = $to;
        $history->changed_by = Auth::id();
        $history->changed_at = Carbon::now();
        $history->save();
    }
}
