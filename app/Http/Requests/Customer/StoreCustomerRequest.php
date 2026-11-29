<?php

namespace App\Http\Requests\Customer;

use App\Enums\ClosingDay;
use App\Enums\PermissionCode;
use App\Enums\RoundingMethod;
use App\Models\Warehouse;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class StoreCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(PermissionCode::CustomerCreate->value);
    }

    /**
     * 空欄で送られた任意項目はnullとして扱う。
     */
    protected function prepareForValidation(): void
    {
        foreach (['address', 'credit_limit', 'closing_day', 'payment_terms'] as $key) {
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
            'code' => '得意先コード',
            'name' => '得意先名',
            'default_warehouse_id' => '既定の出荷倉庫',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // 得意先コードは会社内で一意。削除済みの行も含めて重複を許さない。
            'code' => [
                'required',
                'string',
                'max:20',
                Rule::unique('customers', 'code')->where('company_id', Auth::user()->company_id),
            ],
            'name' => ['required', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:255'],
            // 列（DECIMAL(15,2)）に合わせて小数2桁まで。3桁目以降は DB が黙って丸めるため受け付けない（2026-11-22。画面の吹き出しで止めない代わり）。
            'credit_limit' => ['bail', 'nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999999.99'],
            // 1〜28と99（月末）のみ許容する。29〜31は月によって存在しないため選択肢に含めない。
            'closing_day' => ['nullable', 'integer', Rule::in(ClosingDay::values())],
            'payment_terms' => ['nullable', 'string', 'max:100'],
            'rounding_method' => ['required', 'integer', Rule::in(RoundingMethod::values())],
            // 既定の出荷倉庫（004b design.html S3）。有効な通常の倉庫（保存済みの倉庫が無効ならそれも可）。
            'default_warehouse_id' => ['nullable', 'integer', Rule::in(Warehouse::query()->shippable()->selectable(null)->pluck('id')->all())],
            'is_group_company' => ['boolean'],
            'is_inactive' => ['boolean'],
        ];
    }
}
