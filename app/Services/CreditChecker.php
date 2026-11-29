<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Support\Decimal;

/**
 * 与信チェック（design.html S7 / 付録D8）。
 *
 * 002から「customers.credit_limit は列として保持するのみ。与信限度額と売掛金残高を比較する
 * 与信チェックは003の担当」と申し送られたもの。
 *
 * 超過していても登録は止めず、警告を表示して超過額を記録する（D8）。一律ブロックすると業務が
 * 止まるだけでなく、現場が「与信限度額を一時的に引き上げる」抜け道を使い始め、限度額マスタが
 * 形骸化してかえって実態が見えなくなるため。
 *
 * **005で与信使用額の定義が変わる。** 本来は「売掛金残高（請求済・未入金）＋未請求の受注残」だが、
 * invoices / payments は005で実装されるため003では受注ベースで代替する。差し替えの影響を
 * 1箇所に閉じ込めるため、算出は usedAmount() だけに書く（005はこのメソッドの中身を変える）。
 */
class CreditChecker
{
    /**
     * 与信使用額。003時点の定義は「キャンセル以外の未完了受注の税込合計金額の合計」
     * （ステータス2（受注確定）・5（完了）。1（作成中）と6（キャンセル）は除く。004b で 3・4 を欠番にした）。
     *
     * **005はこのメソッドの中身だけを売掛金残高ベースへ差し替える。** 呼び出し側は変えない。
     */
    public function usedAmount(Customer $customer): string
    {
        $total = Order::query()
            ->where('customer_id', $customer->getKey())
            ->whereIn('status', $this->creditConsumingStatuses())
            ->sum('total_amount');

        // sum() はDECIMALの文字列（該当なしは整数0）を返す。float を経由せずBCMathで小数2桁へ揃える
        // （003 review RQ-5。この値から credit_exceeded_amount が計算され保存されるため）。
        return Decimal::fromAggregate($total);
    }

    /**
     * 与信限度額。未設定（0）はチェック対象外を表すためnullを返す。
     *
     * 002では未設定と「限度額0円」を区別できないため、0は「与信管理の対象外」とみなす（S7）。
     */
    public function limitOf(Customer $customer): ?string
    {
        $limit = (string) ($customer->credit_limit ?? '0');

        return bccomp($limit, '0', 2) > 0 ? $limit : null;
    }

    /**
     * 今回の受注額を加えたときの超過額。超過しない場合と限度額が未設定の場合はnull。
     *
     * 超過額を保存するのは後から再計算できないため（D8）。与信使用額は他の受注の状態変化で
     * 常に動くので、確定した瞬間の超過額はその時点にしか確定できない。
     */
    public function exceededAmount(Customer $customer, string $orderTotal): ?string
    {
        $limit = $this->limitOf($customer);

        if ($limit === null) {
            return null;
        }

        $after = bcadd($this->usedAmount($customer), $orderTotal, 2);
        $exceeded = bcsub($after, $limit, 2);

        return bccomp($exceeded, '0', 2) > 0 ? $exceeded : null;
    }

    /**
     * 超過している場合に画面へ出す警告文。超過していなければnull。
     *
     * 与信限度額・現在の使用額・今回の受注額・超過額を具体的に示す（D8）。
     * 金額だけを示して「確認してください」で終わらせない。
     */
    public function warningMessage(Customer $customer, string $orderTotal): ?string
    {
        $exceeded = $this->exceededAmount($customer, $orderTotal);

        if ($exceeded === null) {
            return null;
        }

        return sprintf(
            '与信限度額を超過します。与信限度額 %s円 ／ 現在の使用額 %s円 ／ 今回の受注額 %s円 ／ 超過額 %s円。登録は可能ですが、超過額が受注に記録されます。',
            // 表示も float を経由させず、記録した超過額と同じ値を出す（003 review RQ-5）。
            Decimal::formatAmount($this->limitOf($customer)),
            Decimal::formatAmount($this->usedAmount($customer)),
            Decimal::formatAmount($orderTotal),
            Decimal::formatAmount($exceeded)
        );
    }

    /**
     * 入力フォームで得意先を選んだ時点に表示する与信の状況（S7「表示」）。
     *
     * 確定操作まで与信の状況に気づけない状態にしないための情報。限度額が未設定の得意先は
     * チェック対象外である旨を示す。
     *
     * @return array{limit: string|null, used: string}
     */
    public function statusOf(Customer $customer): array
    {
        return [
            'limit' => $this->limitOf($customer),
            'used' => $this->usedAmount($customer),
        ];
    }

    /**
     * 複数の得意先の与信状況をまとめて取得する。
     *
     * 受注の入力フォームは得意先を画面上で切り替えるため、選択肢ぶんの与信状況を先に渡しておく。
     * 得意先ごとに usedAmount() を呼ぶとN+1になるので、使用額は1回の集計で求める。
     *
     * @param  iterable<Customer>  $customers
     * @return array<int, array{limit: string|null, used: string}>
     */
    public function statusOfMany(iterable $customers): array
    {
        $ids = [];

        foreach ($customers as $customer) {
            $ids[] = $customer->getKey();
        }

        $used = $ids === [] ? [] : Order::query()
            ->whereIn('customer_id', $ids)
            ->whereIn('status', $this->creditConsumingStatuses())
            ->groupBy('customer_id')
            ->selectRaw('customer_id, SUM(total_amount) as used_total')
            ->pluck('used_total', 'customer_id')
            ->all();

        $statuses = [];

        foreach ($customers as $customer) {
            $statuses[$customer->getKey()] = [
                'limit' => $this->limitOf($customer),
                'used' => Decimal::fromAggregate($used[$customer->getKey()] ?? null),
            ];
        }

        return $statuses;
    }

    /**
     * 与信使用額に数える受注のステータス：受注確定・完了（作成中・キャンセルは数えない。003 S7）。
     * 004b で受注の状態を作り直し、旧「引当済」「一部出荷」を消したため 2・5 になった（004b design.html S2）。
     *
     * usedAmount() と statusOfMany() の2箇所から参照するため、条件をここへ置く
     * （005が定義を差し替えるときに直す箇所を1つにする）。
     *
     * @return array<int, int>
     */
    private function creditConsumingStatuses(): array
    {
        return [
            OrderStatus::Confirmed->value,
            OrderStatus::Completed->value,
        ];
    }
}
