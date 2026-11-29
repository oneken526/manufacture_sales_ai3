<?php

namespace App\Http\Requests\Shipment;

use App\Enums\PermissionCode;
use Illuminate\Foundation\Http\FormRequest;

/**
 * まとめて確定（出荷一覧のチェックボックス。004b design_shipment.html「まとめて確定」）。
 *
 * 出荷日は選んだ出荷すべてに入れる（必須・今日以前）。最後に確定した棚卸の日より前かは倉庫ごとに違うため、出荷ごとにサービスが
 * 確かめ、確定できなかった出荷として理由を残す。
 */
class BulkConfirmShipmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(PermissionCode::ShipmentConfirm->value);
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'shipment_date' => '出荷日',
            'shipment_ids' => '出荷',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'shipment_ids.required' => '確定する出荷を選んでください。',
            'shipment_date.before_or_equal' => '出荷日は今日以前の日付にしてください。',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'shipment_date' => ['required', 'date', 'before_or_equal:today'],
            'shipment_ids' => ['required', 'array'],
            'shipment_ids.*' => ['integer'],
        ];
    }
}
