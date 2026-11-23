<?php

namespace App\Http\Requests\InventoryTransfer;

use App\Enums\PermissionCode;
use Illuminate\Foundation\Http\FormRequest;

/**
 * 移動の取り消し（004a design_transfer.html「移動詳細」）。画面を開いた時点の version だけを受け取る。
 */
class CancelInventoryTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(PermissionCode::InventoryUpdate->value);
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
