<?php

namespace App\Http\Requests\Quotation;

use App\Enums\LostReason;
use App\Enums\PermissionCode;
use App\Enums\QuotationStatus;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * 見積のステータス変更（提示／作成中へ戻す／失注／失注の取り消し）の入力検証。
 *
 * 遷移可否そのものの判定はQuotationStatusServiceが持つ（遷移表をenumへ集約し、検証と更新を
 * 1箇所で行うため。design.html S4）。ここでは送られた値の形と、失注理由の必須条件を見る。
 */
class UpdateQuotationStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(PermissionCode::QuotationUpdate->value);
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'status' => 'ステータス',
            'lost_reason' => '失注理由',
            'lost_note' => '失注理由の補足',
            'version' => 'バージョン',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $lost = QuotationStatus::Lost->value;
        $other = LostReason::Other->value;

        return [
            // 2（提示済）→3（受注確定）は変換処理が行うため、この経路では受け取らない。
            'status' => [
                'required',
                'integer',
                Rule::in([
                    QuotationStatus::Draft->value,
                    QuotationStatus::Presented->value,
                    QuotationStatus::Lost->value,
                ]),
            ],
            // 失注へ遷移する操作のときだけ必須。
            'lost_reason' => [
                'nullable',
                'integer',
                "required_if:status,{$lost}",
                Rule::in(LostReason::values()),
            ],
            // 「その他」を選んだ場合は補足も必須（集計上のブラックボックスを防ぐ。D6）。
            'lost_note' => [
                'nullable',
                'string',
                'max:500',
                "required_if:lost_reason,{$other}",
            ],
            'version' => ['required', 'integer'],
        ];
    }

    /**
     * 区分の値（ステータス・失注理由）をエラー文で表示名として出す（2026-10-16 ユーザー判断）。
     *
     * required_if の :value には条件にした項目の値がそのまま入るため、登録しないと
     * 「ステータスが4の場合」「失注理由が9の場合」と出る（明細の区分と同じ対応。003 review RQ-7）。
     * FormRequest が検証の前に呼ぶフック。
     */
    public function withValidator(Validator $validator): void
    {
        $validator->addCustomValues([
            'status' => QuotationStatus::options(),
            'lost_reason' => LostReason::options(),
        ]);
    }
}
