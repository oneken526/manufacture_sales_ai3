<?php

namespace App\Http\Requests\Shipment;

use App\Enums\PermissionCode;
use App\Http\Requests\Shipment\Concerns\ValidatesShipmentInstruction;
use App\Models\Shipment;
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
        return [
            function (Validator $validator): void {
                $shipment = $this->route('shipment');

                if ($shipment instanceof Shipment && $shipment->isInstructed()) {
                    $this->validateInstructableLines($validator, $shipment->order, $shipment->warehouse_id, $shipment);
                }
            },
            fn (Validator $validator) => $this->validateAnyQuantity($validator),
        ];
    }
}
