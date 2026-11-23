<?php

namespace App\Http\Requests\InventoryReceipt;

use App\Enums\PermissionCode;
use Illuminate\Foundation\Http\FormRequest;

/**
 * 入庫の取り消し（004a design_receipt.html「入庫詳細」）。画面を開いた時点の version だけを受け取る。
 */
class CancelInventoryReceiptRequest extends FormRequest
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
