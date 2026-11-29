<?php

namespace App\Http\Requests\Shipment;

use App\Enums\PermissionCode;
use App\Models\Warehouse;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * 出荷指示の一括作成の実行（004b design_shipment.html「出荷指示の一括作成」）。
 *
 * 受注がこの会社のもので、その倉庫に指示していない引当があるかは、受注ごとにロック後の値でサービスが確かめる（無ければ理由を残して飛ばす）。
 */
class StoreBulkShipmentInstructionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(PermissionCode::ShipmentInstruct->value);
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'warehouse_id' => '倉庫',
            'planned_shipment_date' => '出荷予定日',
            'order_ids' => '受注',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['order_ids.required' => '出荷指示を作る受注を選んでください。'];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'warehouse_id' => ['required', 'integer', Rule::in(Warehouse::query()->shippable()->pluck('id')->all())],
            'planned_shipment_date' => ['required', 'date'],
            'order_ids' => ['required', 'array'],
            'order_ids.*' => ['integer'],
        ];
    }
}
