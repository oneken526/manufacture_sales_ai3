<?php

namespace App\Http\Requests\Warehouse;

use App\Enums\PermissionCode;
use App\Models\Office;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class UpdateWarehouseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(PermissionCode::WarehouseUpdate->value);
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
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'code' => '倉庫コード',
            'name' => '倉庫名',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $warehouse = $this->route('warehouse');

        return [
            'code' => [
                'required',
                'string',
                'max:20',
                Rule::unique('warehouses', 'code')
                    ->where('company_id', Auth::user()->company_id)
                    ->ignore($warehouse),
            ],
            'name' => ['required', 'string', 'max:100'],
            // 画面のセレクトボックスと同じ条件で検証する。selectable()に現在値を渡すことで、
            // 既に紐づいている拠点が無効化されている場合もその拠点だけは許容される。
            'office_id' => ['nullable', Rule::in(Office::selectable($warehouse?->office_id)->pluck('id')->all())],
            // 画面が送るのは「無効にする」チェックボックス（is_inactive）。
            'is_inactive' => ['boolean'],
        ];
    }
}
