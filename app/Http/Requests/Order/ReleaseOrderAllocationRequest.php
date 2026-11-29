<?php

namespace App\Http\Requests\Order;

use App\Enums\PermissionCode;
use Illuminate\Foundation\Http\FormRequest;

/**
 * 受注詳細の「引当解除」（ヘッダ＝受注まとめて／引当の内訳の行の「解除」＝受注明細ごと。004b design_order.html「受注詳細」）。
 *
 * order_detail_id が空なら受注の全行。明細がこの受注のものかは、サービスがロックした受注の明細から探して確かめる。
 */
class ReleaseOrderAllocationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(PermissionCode::AllocationExecute->value);
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'version' => 'バージョン',
            'order_detail_id' => '明細',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'version' => ['required', 'integer'],
            'order_detail_id' => ['nullable', 'integer'],
        ];
    }
}
