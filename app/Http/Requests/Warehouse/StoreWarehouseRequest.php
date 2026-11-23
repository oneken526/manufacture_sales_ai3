<?php

namespace App\Http\Requests\Warehouse;

use App\Enums\PermissionCode;
use App\Enums\WarehouseType;
use App\Models\Office;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class StoreWarehouseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(PermissionCode::WarehouseCreate->value);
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
            'warehouse_type' => '倉庫の区分',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // 倉庫コードは会社内で一意。削除済みの行も含めて重複を許さない。
            'code' => [
                'required',
                'string',
                'max:20',
                Rule::unique('warehouses', 'code')->where('company_id', Auth::user()->company_id),
            ],
            'name' => ['required', 'string', 'max:100'],
            // 画面のセレクトボックスと同じ条件（自社かつ有効な拠点）で検証する。
            // グローバルスコープで自社に限定され、selectable()で無効な拠点が除かれる。
            'office_id' => ['nullable', Rule::in(Office::selectable()->pluck('id')->all())],
            // 画面が送るのは「無効にする」チェックボックス（is_inactive）。
            'is_inactive' => ['boolean'],
            // 1:通常 / 2:不良品（004a design.html S6）。
            'warehouse_type' => ['required', 'integer', Rule::in(WarehouseType::values())],
        ];
    }
}
