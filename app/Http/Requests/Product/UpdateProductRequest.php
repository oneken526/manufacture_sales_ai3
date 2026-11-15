<?php

namespace App\Http\Requests\Product;

use App\Enums\PermissionCode;
use App\Enums\TaxCategory;
use App\Models\Product;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class UpdateProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(PermissionCode::ProductUpdate->value);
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
            'code' => [
                'required',
                'string',
                'max:20',
                Rule::unique('products', 'code')
                    ->where('company_id', Auth::user()->company_id)
                    ->ignore($this->route('product')),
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

    /**
     * 伝票から参照されている商品のコード変更を拒否する（003 design.html S9①）。
     *
     * 参照が無いうちは自由に変更できる。伝票は商品をIDで参照しているためコードを変えても
     * 紐付けは切れないが、帳票・連携先・利用者の記憶はコードで商品を特定しているため、
     * 取引が始まった後にコードが変わると過去の伝票と突き合わせられなくなる。
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $record = $this->route('product');

                if (! $record instanceof Product || $validator->errors()->has('code')) {
                    return;
                }

                if ((string) $this->input('code') !== (string) $record->code && $record->isReferencedByDocuments()) {
                    $validator->errors()->add(
                        'code',
                        '伝票（見積・受注）から参照されているため、商品コードは変更できません。'
                    );
                }
            },
        ];
    }
}
