<?php

namespace App\Http\Requests\Order;

use App\Enums\OrderStatus;
use App\Enums\PermissionCode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * 受注のステータス変更（受注確定／作成中へ戻す／キャンセル）の入力検証。
 *
 * 遷移可否そのものの判定はOrderStatusServiceが持つ（遷移表をenumへ集約し、検証・更新・履歴の追記を
 * 1箇所で行うため。design.html S4）。ここでは送られた値の形だけを見る。
 */
class UpdateOrderStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(PermissionCode::OrderUpdate->value);
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'status' => 'ステータス',
            'version' => 'バージョン',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // 画面から動かせるのは 1→2 / 2→1 / 1→6 / 2→6 の4つ。完了（5）との行き来（2→5・5→2）は出荷確定・打ち切り・
            // 確定の取り消しが自動で行うため、この経路では受け取らない（004b design.html S2）。5→2 の拒否は
            // OrderStatus::allowsManualTransitionTo() で行う（受注確定の値は受け付けるため）。
            'status' => [
                'required',
                'integer',
                Rule::in([
                    OrderStatus::Draft->value,
                    OrderStatus::Confirmed->value,
                    OrderStatus::Cancelled->value,
                ]),
            ],
            'version' => ['required', 'integer'],
        ];
    }
}
