<?php

namespace App\Http\Requests\User;

use App\Enums\PermissionCode;
use App\Models\Office;
use App\Models\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(PermissionCode::UserCreate->value);
    }

    /**
     * 空文字で送られた所属拠点は「未選択」として扱う。
     */
    protected function prepareForValidation(): void
    {
        if ($this->input('office_id') === '') {
            $this->merge(['office_id' => null]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'is_retired' => ['boolean'],
            'is_staff' => ['boolean'],
            // 画面のセレクトボックスと同じ条件（自社かつ有効な拠点）で検証する。
            'office_id' => ['nullable', Rule::in(Office::selectable()->pluck('id')->all())],
            'role_ids' => ['array'],
            'role_ids.*' => [Rule::in(Role::pluck('id')->all())],
        ];
    }
}
