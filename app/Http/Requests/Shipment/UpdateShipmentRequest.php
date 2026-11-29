<?php

namespace App\Http\Requests\Shipment;

use App\Enums\PermissionCode;
use App\Http\Requests\Shipment\Concerns\ValidatesShipmentInstruction;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * 出荷指示の修正（出荷指示済のとき。004b design_shipment.html）。version は出荷の version。
 */
class UpdateShipmentRequest extends FormRequest
{
    use ValidatesShipmentInstruction;

    public function authorize(): bool
    {
        return (bool) $this->user()?->can(PermissionCode::ShipmentInstruct->value);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->instructionRules();
    }

    public function after(): array
    {
        return [fn (Validator $validator) => $this->validateAnyQuantity($validator)];
    }
}
