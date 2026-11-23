<?php

namespace App\Http\Requests\Stocktake;

use App\Enums\PermissionCode;
use Illuminate\Foundation\Http\FormRequest;

/**
 * 棚卸の確定・取りやめ（004a design_stocktake.html）。画面を開いた時点の version だけを受け取る。
 * どちらも状態を変えて version を＋1する操作で、受け取る値が同じため1つにしている。
 */
class ChangeStocktakeStatusRequest extends FormRequest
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
