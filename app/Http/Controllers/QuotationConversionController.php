<?php

namespace App\Http\Controllers;

use App\Enums\PermissionCode;
use App\Http\Requests\Order\StoreOrderFromQuotationRequest;
use App\Models\Quotation;
use App\Services\CreditChecker;
use App\Services\DocumentDetailBuilder;
use App\Services\QuotationConverter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * 見積→受注変換（design_conversion.html）。
 *
 * 受注には見積に無い項目（受注日・納期・納品先）があるため、それらを入力する確認画面を挟んでから
 * 受注を作る。変換専用の権限は作らず quotation.view ＋ order.create で判定する（共通ルール S10）。
 */
class QuotationConversionController extends Controller
{
    public function __construct(
        private readonly QuotationConverter $converter,
        private readonly CreditChecker $creditChecker,
        private readonly DocumentDetailBuilder $detailBuilder,
    ) {}

    /**
     * 変換の確認画面。
     */
    public function create(Quotation $quotation): View|RedirectResponse
    {
        Gate::authorize(PermissionCode::QuotationView->value);
        Gate::authorize(PermissionCode::OrderCreate->value);

        // 画面のボタンの出し分けとサーバー側の確認を同じ条件にする。直接リクエストされた場合も拒否する。
        $reject = $this->converter->rejectReason($quotation);

        if ($reject !== null) {
            return redirect()->route('quotations.show', $quotation)->with('error', $reject);
        }

        $quotation->load(['customer', 'staff', 'details.product']);
        $customer = $quotation->customer;

        return view('quotations.convert', [
            'quotation' => $quotation,
            // 税率ごとの内訳は保存済みの明細から集計する（見積詳細と同じ形で見せる）。
            'breakdown' => $this->detailBuilder->breakdownOf($quotation->details, $customer->rounding_method),
            // 得意先の与信限度額・現在の使用額・今回の受注額・超過額を具体的に示す（S7）。
            'credit' => $this->creditChecker->statusOf($customer),
            'creditWarning' => $this->creditChecker->warningMessage($customer, (string) $quotation->total_amount),
            // 超過額は記録時と同じ計算（CreditChecker）で求めて渡す。Bladeで計算し直さない（003 review RQ-5）。
            'creditExceeded' => $this->creditChecker->exceededAmount($customer, (string) $quotation->total_amount),
            // 納品先は見積の得意先に紐づくものだけ。既定納品先を先頭にする。
            'deliveryAddressOptions' => $customer->deliveryAddresses()
                ->orderByDesc('is_default')
                ->orderBy('id')
                ->get(),
            'defaultOrderDate' => Carbon::today(),
        ]);
    }

    /**
     * 変換の実行。条件の再確認・与信チェック・受注の作成・見積のステータス更新を
     * 同一トランザクションで行う（QuotationConverter）。
     */
    public function store(StoreOrderFromQuotationRequest $request, Quotation $quotation): RedirectResponse
    {
        $data = $request->validated();

        $result = $this->converter->convert($quotation, $data, (int) $data['version']);

        if ($result['error'] !== null) {
            // 条件不成立・競合は何も作成せず見積詳細へ戻す。
            return redirect()->route('quotations.show', $quotation)->with('error', $result['error']);
        }

        $redirect = redirect()->route('orders.show', $result['order'])
            ->with('status', '見積から受注を作成しました。');

        if ($result['warning'] !== null) {
            // 与信超過。登録は成功しているため成功メッセージと併せて警告を出す（D8）。
            $redirect->with('warning', $result['warning']);
        }

        return $redirect;
    }
}
