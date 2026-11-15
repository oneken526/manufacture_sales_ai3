<?php

namespace App\Http\Requests\Role;

use App\Enums\PermissionCode;
use Illuminate\Foundation\Http\FormRequest;

class UpdateRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(PermissionCode::RoleUpdate->value);
    }

    /**
     * nameは全画面共通のattributesでは「氏名」になっているため、ロール用の表示名で上書きする。
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'ロール名',
        ];
    }
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:50'],
            'description' => ['nullable', 'string', 'max:255'],
        ];
    }
}
