<?php

namespace App\Http\Requests\Shipment;

use App\Enums\PermissionCode;
use App\Http\Requests\Shipment\Concerns\ValidatesShipmentInstruction;
use App\Models\Order;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * 出荷指示の登録（受注から。004b design_shipment.html）。version は受注の version。
 */
class StoreShipmentRequest extends FormRequest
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
        return array_merge($this->instructionRules(), [
            'warehouse_id' => ['required', 'integer'],
        ]);
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $order = $this->route('order');

                if ($order instanceof Order && ! $validator->errors()->has('warehouse_id')) {
                    $this->validateInstructableLines($validator, $order, (int) $this->input('warehouse_id'));
                }
            },
            fn (Validator $validator) => $this->validateAnyQuantity($validator),
        ];
    }
}
