<?php

namespace App\Http\Requests\Shipment;

use App\Enums\PermissionCode;
use Illuminate\Foundation\Http\FormRequest;

/**
 * 出荷確定の取り消し（shipment.confirm。004b design_shipment.html「出荷確定の取り消し」）。
 * 送るのは画面を開いたときの出荷の version だけ。
 */
class CancelShipmentConfirmationRequest extends FormRequest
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
        return ['version' => 'バージョン'];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['version' => ['required', 'integer']];
    }
}
