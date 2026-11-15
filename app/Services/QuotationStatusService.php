<?php

namespace App\Services;

use App\Enums\LostReason;
use App\Enums\QuotationStatus;
use App\Models\Quotation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * 見積のステータス変更（design.html S4 / design_quotation.html「ステータス変更で更新するカラム」）。
 *
 * ステータスを変える経路をこのメソッド1つに集約し、「遷移可否の検証 → ステータスと付随カラムの更新」
 * を同一トランザクションで行う。コントローラーに遷移の if を散らさないため。
 * 2（提示済）→3（受注確定）も見積詳細からではなく、004以降の変換処理がここを呼ぶ。
 *
 * 業務的な拒否は例外ではなく戻り値で返す（001・002のパターン）。呼び出し側はメッセージを
 * そのままリダイレクト＋with('error', ...) で表示する。
 */
class QuotationStatusService
{
    /**
     * ステータスを変更する。成功したら null、拒否したら画面へ出すメッセージを返す。
     *
     * 遷移可否の検証と競合検知の2つを拒否理由として区別する必要があるため、bool ではなく
     * メッセージを返す形にしている（どちらも業務的な拒否で、利用者への案内が異なる）。
     *
     * $expectedVersion は画面を開いた時点の version。ステータス変更も伝票の更新として扱い、
     * 楽観ロックの対象にする（design.html S6）。
     *
     * 更新するカラムは遷移の組み合わせで決まる。
     *   提示（作成中→提示済）     … 提示日を当日で上書き、提示版数を＋1
     *   作成中へ戻す（提示済→作成中） … 提示日・提示版数はそのまま残す（提示した事実を消さない）
     *   失注（提示済→失注）       … 失注理由と補足をセット
     *   失注を取り消す（失注→提示済） … 失注理由と補足を空へ戻す
     *   受注確定（提示済→受注確定）  … ステータスのみ（変換処理から呼ばれる）
     * いずれの遷移でも version を＋1する（HasOptimisticLockが同じUPDATEで行う）。
     */
    public function change(
        Quotation $quotation,
        QuotationStatus $to,
        int $expectedVersion,
        ?LostReason $lostReason = null,
        ?string $lostNote = null
    ): ?string {
        if (! $quotation->status->canTransitionTo($to)) {
            return sprintf(
                'この見積は「%s」から「%s」へ変更できません。画面を開き直して最新の状態を確認してください。',
                $quotation->status->label(),
                $to->label()
            );
        }

        $attributes = ['status' => $to];

        if ($to === QuotationStatus::Presented && $quotation->status === QuotationStatus::Draft) {
            // 提示。再提示なら提示日を最新で上書きし、提示版数を1つ進める（D6）。
            $attributes['presented_date'] = Carbon::today();
            $attributes['revision_no'] = $quotation->revision_no + 1;
        }

        if ($to === QuotationStatus::Lost) {
            $attributes['lost_reason'] = $lostReason;
            $attributes['lost_note'] = $lostNote;
        }

        if ($to === QuotationStatus::Presented && $quotation->status === QuotationStatus::Lost) {
            // 失注の取り消し。誤操作からの復帰のため理由と補足を空へ戻す。
            $attributes['lost_reason'] = null;
            $attributes['lost_note'] = null;
        }

        $updated = DB::transaction(
            fn (): bool => $quotation->updateWithVersion($attributes, $expectedVersion)
        );

        if (! $updated) {
            return '他のユーザーがこの伝票を更新しました。最新の内容を確認してから操作し直してください。';
        }

        return null;
    }
}
