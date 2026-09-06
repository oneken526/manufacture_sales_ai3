<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * 認証を試行する。is_active=falseのユーザーはEloquentUserProviderの
     * WHERE条件に含めることでログイン不可にする（deleted_atはSoftDeletesの
     * グローバルスコープにより自動的に対象外となる）。
     */
    public function authenticate(): void
    {
        $credentials = $this->only('email', 'password') + ['is_active' => true];

        if (! Auth::attempt($credentials, $this->boolean('remember'))) {
            throw ValidationException::withMessages([
                'email' => trans('auth.failed'),
            ]);
        }

        $this->session()->regenerate();
    }
}
