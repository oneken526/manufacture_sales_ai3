<?php

namespace App\Http\Requests\User;

use App\Enums\PermissionCode;
use App\Models\Office;
use App\Models\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(PermissionCode::UserUpdate->value);
    }

    /**
     * パスワード欄が空欄のまま送信された場合は「変更しない」を意味するため、
     * 空文字列をnullへ正規化してnullableルールが正しくスキップされるようにする。
     */
    protected function prepareForValidation(): void
    {
        if ($this->input('password') === '') {
            $this->merge(['password' => null]);
        }

        if ($this->input('password_confirmation') === '') {
            $this->merge(['password_confirmation' => null]);
        }

        // 空文字で送られた所属拠点は「未選択」として扱う。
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
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->route('user'))],
            'password' => ['nullable', 'string', 'min:8', 'confirmed'],
            'is_retired' => ['boolean'],
            'is_staff' => ['boolean'],
            // 画面のセレクトボックスと同じ条件で検証する。selectable()に現在値を渡すことで、
            // 既に紐づいている拠点が無効化されている場合もその拠点だけは許容される。
            'office_id' => ['nullable', Rule::in(Office::selectable($this->route('user')?->office_id)->pluck('id')->all())],
            'role_ids' => ['array'],
            'role_ids.*' => [Rule::in(Role::pluck('id')->all())],
        ];
    }
}
