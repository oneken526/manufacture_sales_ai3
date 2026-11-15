<?php

namespace App\Http\Requests\CustomerDeliveryAddress;

use App\Enums\PermissionCode;
use Illuminate\Foundation\Http\FormRequest;

class UpdateCustomerDeliveryAddressRequest extends FormRequest
{
    /**
     * 納品先は得意先に従属するデータのため、得意先の権限で判定する。
     * 対象の得意先が自社のものかどうかは、ルートのscopeBindings()が担保する。
     */
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(PermissionCode::CustomerUpdate->value);
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => '納品先名',
            'address' => '納品先住所',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'address' => ['required', 'string', 'max:255'],
            'is_default' => ['boolean'],
        ];
    }
}
