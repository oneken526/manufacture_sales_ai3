<?php

namespace App\Http\Requests\Office;

use App\Enums\PermissionCode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class UpdateOfficeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(PermissionCode::OfficeUpdate->value);
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'code' => '拠点コード',
            'name' => '拠点名',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'code' => [
                'required',
                'string',
                'max:20',
                Rule::unique('offices', 'code')
                    ->where('company_id', Auth::user()->company_id)
                    ->ignore($this->route('office')),
            ],
            'name' => ['required', 'string', 'max:100'],
            // 画面が送るのは「無効にする」チェックボックス（is_inactive）。
            'is_inactive' => ['boolean'],
        ];
    }
}
