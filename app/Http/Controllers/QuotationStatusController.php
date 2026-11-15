<?php

namespace App\Http\Controllers;

use App\Enums\LostReason;
use App\Enums\QuotationStatus;
use App\Http\Requests\Quotation\UpdateQuotationStatusRequest;
use App\Models\Quotation;
use App\Services\QuotationStatusService;
use Illuminate\Http\RedirectResponse;

/**
 * 見積のステータス変更（提示／作成中へ戻す／失注／失注の取り消し）。
 *
 * ステータスを変える操作はすべてこの1本に集約する。遷移可否の確認と更新を1箇所で行うため
 * （design.html S4 / design_quotation.html「ステータス変更で更新するカラム」）。
 * 2（提示済）→3（受注確定）はここからは行わず、見積→受注変換の処理の一部として更新される。
 */
class QuotationStatusController extends Controller
{
    public function __construct(private readonly QuotationStatusService $statusService) {}

    public function update(UpdateQuotationStatusRequest $request, Quotation $quotation): RedirectResponse
    {
        $data = $request->validated();
        $to = QuotationStatus::from((int) $data['status']);
        // 完了メッセージは遷移元で変わるため、更新前に控える（更新後はstatusが変わっている）。
        $from = $quotation->status;

        $error = $this->statusService->change(
            $quotation,
            $to,
            (int) $data['version'],
            isset($data['lost_reason']) ? LostReason::from((int) $data['lost_reason']) : null,
            $data['lost_note'] ?? null
        );

        if ($error !== null) {
            // 業務的な拒否は例外ではなくリダイレクト＋エラー表示で返す（001・002のパターン）。
            return redirect()->route('quotations.show', $quotation)->with('error', $error);
        }

        return redirect()->route('quotations.show', $quotation)->with('status', $this->successMessage($from, $to));
    }

    /**
     * 操作ごとの完了メッセージ（design_quotation.html「操作と処理」の「完了後」）。
     *
     * 失注の取り消しは「失注 → 提示済」の遷移で、提示の操作と遷移先が同じになるため
     * 変更前のステータスで区別する。
     */
    private function successMessage(QuotationStatus $from, QuotationStatus $to): string
    {
        return match (true) {
            $to === QuotationStatus::Presented && $from === QuotationStatus::Lost => '失注を取り消しました。',
            $to === QuotationStatus::Presented => '提示済にしました。',
            $to === QuotationStatus::Draft => '作成中へ戻しました。',
            $to === QuotationStatus::Lost => '失注にしました。',
            default => 'ステータスを変更しました。',
        };
    }
}
