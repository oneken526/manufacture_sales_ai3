<?php

namespace App\Http\Requests\InventoryAdjustment;

use App\Enums\PermissionCode;
use Illuminate\Foundation\Http\FormRequest;

/**
 * 在庫調整の取り消し（004a design_adjustment.html「在庫調整詳細」）。画面を開いた時点の version だけを受け取る。
 */
class CancelInventoryAdjustmentRequest extends FormRequest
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
