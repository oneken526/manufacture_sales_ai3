<?php

namespace App\Http\Requests\Order;

use App\Enums\PermissionCode;
use Illuminate\Foundation\Http\FormRequest;

/**
 * 受注詳細の「在庫引当」（004b design_order.html「受注詳細」）。
 *
 * 送るのは画面を開いたときの受注の version だけ。引き当てる行・数はサーバーがロック後の値で決める（S4）。
 */
class AllocateOrderRequest extends FormRequest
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
        return ['version' => 'バージョン'];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'version' => ['required', 'integer'],
        ];
    }
}
