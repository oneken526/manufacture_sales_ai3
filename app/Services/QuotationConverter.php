<?php

namespace App\Services;

use App\Enums\DetailType;
use App\Enums\OrderStatus;
use App\Enums\QuotationStatus;
use App\Models\Order;
use App\Models\Quotation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * 見積から受注への変換（design_conversion.html「操作と処理」）。
 *
 * 見積は「提案」、受注は「契約」であり、この操作が両者の境目になる。見積と受注の2伝票にまたがる
 * 広いトランザクション境界を持ち、途中で失敗すると「見積のステータスだけ進んで受注が無い」
 * 不整合になるため、すべてを同一トランザクションで行い、失敗時は何も作成されていない状態へ戻す。
 *
 * 単価も税率も取り直さず見積明細をそのままコピーする。提示額で契約が成立するため、変換の時点で
 * 価格マスタを引き直すと「得意先へ提示した金額」と「受注の金額」が無言で食い違う。
 *
 * 変換直後の受注は「作成中」。変換と受注確定は別の操作で、確定は受注詳細から行う。
 */
class QuotationConverter
{
    public function __construct(
        private readonly CreditChecker $creditChecker,
        private readonly QuotationStatusService $quotationStatusService,
        private readonly OrderStatusService $orderStatusService,
    ) {}

    /**
     * 変換を実行する。
     *
     * 戻り値は order（成功した受注）／error（拒否した理由。見積詳細へ戻して表示する）／
     * warning（与信超過の警告。登録は成功している）の3つ。業務的な拒否は例外ではなく
     * 戻り値で返す（001・002のパターン）。
     *
     * $input は変換画面の入力値（order_date / delivery_date / delivery_address_id）。
     *
     * @param  array<string, mixed>  $input
     * @return array{order: Order|null, error: string|null, warning: string|null}
     */
    public function convert(Quotation $quotation, array $input, int $expectedVersion): array
    {
        /*
         * 業務的な拒否（条件不成立・競合）でも作成済みのデータを巻き戻す必要があるため、
         * DB::transaction()のクロージャではなく明示的なトランザクション制御を使う
         * （クロージャから普通に return するとコミットされてしまう）。
         */
        DB::beginTransaction();

        try {
            // 1. 変換条件の再確認。画面を表示した後に条件が変わっている場合に備える。
            $error = $this->rejectReason($quotation);

            if ($error !== null) {
                DB::rollBack();

                return ['order' => null, 'error' => $error, 'warning' => null];
            }

            // 2. 与信チェック。超過していても止めず、超過額を記録して警告を返す（D8）。
            $customer = $quotation->customer;
            $orderTotal = (string) $quotation->total_amount;
            $exceeded = $this->creditChecker->exceededAmount($customer, $orderTotal);
            $warning = $this->creditChecker->warningMessage($customer, $orderTotal);

            // 3〜6. 受注番号の採番・ヘッダと明細の作成・ステータス履歴の1行目。
            //    外側のトランザクションの内側で呼ぶため、番号が重複したときのリトライは効かない
            //    （同じスナップショットを読むため。HasDocumentNumber::saveWithDocumentNumber() 参照）。
            //    重複時は全体を巻き戻し、利用者にもう一度変換してもらう（003 review RQ-4）。
            $order = $this->buildOrder($quotation, $input, $exceeded);

            $saved = $order->saveWithDocumentNumber(
                Carbon::parse($input['order_date']),
                function (Order $saved) use ($quotation): void {
                    $this->copyDetails($quotation, $saved);
                    $this->orderStatusService->recordInitial($saved);
                }
            );

            if (! $saved) {
                DB::rollBack();

                return [
                    'order' => null,
                    'error' => '受注番号の採番が他の登録と重複しました。もう一度変換してください。',
                    'warning' => null,
                ];
            }

            // 7. 見積のステータスを3（受注確定）へ更新する。見積の競合はここで検知され、
            //    不一致なら作成した受注ごと巻き戻る（共通ルール S6）。
            $statusError = $this->quotationStatusService->change(
                $quotation,
                QuotationStatus::Ordered,
                $expectedVersion
            );

            if ($statusError !== null) {
                DB::rollBack();

                return ['order' => null, 'error' => $statusError, 'warning' => null];
            }

            DB::commit();

            return ['order' => $order, 'error' => null, 'warning' => $warning];
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }
    }

    /**
     * 変換できない理由。変換できる場合はnull。
     *
     * 画面のボタンの出し分けとサーバー側の確認を同じ条件にする（design_conversion.html）。
     */
    public function rejectReason(Quotation $quotation): ?string
    {
        if ($quotation->status === QuotationStatus::Ordered) {
            return 'この見積は既に受注へ変換されています。';
        }

        if ($quotation->status !== QuotationStatus::Presented) {
            return sprintf(
                '「%s」の見積は受注へ変換できません。提示済の見積だけが変換できます。',
                $quotation->status->label()
            );
        }

        if ($quotation->isExpired()) {
            // 有効期限切れを変換できないのは、価格条件が古くなっている可能性があるため。
            return '有効期限が切れています。有効期限を延長して再提示してください。';
        }

        return null;
    }

    /**
     * 受注ヘッダを組み立てる。1項目ずつ明示代入する（fillは使わない）。
     *
     * @param  array<string, mixed>  $input
     */
    private function buildOrder(Quotation $quotation, array $input, ?string $exceeded): Order
    {
        $order = new Order();
        $order->company_id = Auth::user()->company_id;
        $order->quotation_id = $quotation->getKey();
        // 得意先・担当者は見積の値をコピーする（変換画面では変更させない）。
        $order->customer_id = $quotation->customer_id;
        $order->staff_id = $quotation->staff_id;
        // 受注日・納期・納品先は変換画面での入力値（受注にしか無い項目のため）。
        $order->order_date = $input['order_date'];
        $order->delivery_date = $input['delivery_date'];
        $order->delivery_address_id = $input['delivery_address_id'] ?? null;
        // 出荷倉庫は得意先の既定の出荷倉庫（空なら空）。変換の画面では入れず、変換のあとに受注を編集して直す（004b design.html S3）。
        $order->warehouse_id = $quotation->customer?->defaultShippingWarehouseId();
        $order->status = OrderStatus::Draft;
        // 明細をそのままコピーするため、計算し直しても同じ値になる。同一であることを明示的に保証する。
        $order->subtotal_amount = $quotation->subtotal_amount;
        $order->tax_amount = $quotation->tax_amount;
        $order->total_amount = $quotation->total_amount;
        $order->credit_exceeded_amount = $exceeded;
        $order->version = 1;

        return $order;
    }

    /**
     * 見積明細を受注明細へそのままコピーする。
     *
     * 単価も税率も取り直さない。区分もそのまま引き継ぐため、値引き行・備考行は受注でも同じ形で残る
     * （D13）。出荷済数・請求済数は0のまま（列の既定値）。
     * 区分1の行の出荷倉庫は受注ヘッダの出荷倉庫（＝得意先の既定の出荷倉庫）を入れ、区分2・3 は空（004b design.html S3）。
     */
    private function copyDetails(Quotation $quotation, Order $order): void
    {
        foreach ($quotation->details as $detail) {
            $orderDetail = $order->details()->make();
            $orderDetail->forceFill([
                'line_no' => $detail->line_no,
                'detail_type' => $detail->detail_type,
                'product_id' => $detail->product_id,
                'product_name' => $detail->product_name,
                'unit' => $detail->unit,
                'quantity' => $detail->quantity,
                'unit_price' => $detail->unit_price,
                'discount_amount' => $detail->discount_amount,
                'amount' => $detail->amount,
                'tax_category' => $detail->tax_category,
                'tax_rate' => $detail->tax_rate,
                'warehouse_id' => $detail->detail_type === DetailType::Product ? $order->warehouse_id : null,
            ]);
            $orderDetail->save();
        }
    }
}
