<?php

namespace App\Http\Requests\Product;

use App\Enums\PermissionCode;
use App\Enums\TaxCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class StoreProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(PermissionCode::ProductCreate->value);
    }

    /**
     * 空欄で送られた任意項目はnullとして扱う。
     */
    protected function prepareForValidation(): void
    {
        foreach (['spec', 'standard_price', 'cost_price', 'category'] as $key) {
            if ($this->input($key) === '') {
                $this->merge([$key => null]);
            }
        }
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'code' => '商品コード',
            'name' => '商品名',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // 商品コードは会社内で一意。削除済みの行も含めて重複を許さない。
            'code' => [
                'required',
                'string',
                'max:20',
                Rule::unique('products', 'code')->where('company_id', Auth::user()->company_id),
            ],
            'name' => ['required', 'string', 'max:100'],
            'spec' => ['nullable', 'string', 'max:100'],
            'unit' => ['required', 'string', 'max:20'],
            'standard_price' => ['nullable', 'numeric', 'min:0', 'max:9999999999999.99'],
            'cost_price' => ['nullable', 'numeric', 'min:0', 'max:9999999999999.99'],
            'tax_category' => ['required', 'integer', Rule::in(TaxCategory::values())],
            // チェックボックスのため、外したときは送られてこない（false として扱う）。
            'is_sold_by_weight' => ['boolean'],
            'category' => ['nullable', 'string', 'max:50'],
            'is_inactive' => ['boolean'],
        ];
    }
}
