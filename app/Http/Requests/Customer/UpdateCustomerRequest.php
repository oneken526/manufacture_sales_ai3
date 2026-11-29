<?php

namespace App\Http\Requests\Customer;

use App\Enums\ClosingDay;
use App\Enums\PermissionCode;
use App\Enums\RoundingMethod;
use App\Models\Customer;
use Illuminate\Contracts\Validation\Validator;
use App\Models\Warehouse;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class UpdateCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(PermissionCode::CustomerUpdate->value);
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
            'code' => [
                'required',
                'string',
                'max:20',
                Rule::unique('customers', 'code')
                    ->where('company_id', Auth::user()->company_id)
                    ->ignore($this->route('customer')),
            ],
            'name' => ['required', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:255'],
            // 列（DECIMAL(15,2)）に合わせて小数2桁まで。3桁目以降は DB が黙って丸めるため受け付けない（2026-11-22。画面の吹き出しで止めない代わり）。
            'credit_limit' => ['bail', 'nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999999.99'],
            'closing_day' => ['nullable', 'integer', Rule::in(ClosingDay::values())],
            'payment_terms' => ['nullable', 'string', 'max:100'],
            'rounding_method' => ['required', 'integer', Rule::in(RoundingMethod::values())],
            // 既定の出荷倉庫（004b design.html S3）。有効な通常の倉庫（保存済みの倉庫が無効ならそれも可）。
            'default_warehouse_id' => ['nullable', 'integer', Rule::in(Warehouse::query()->shippable()->selectable($this->route('customer')?->default_warehouse_id)->pluck('id')->all())],
            'is_group_company' => ['boolean'],
            'is_inactive' => ['boolean'],
        ];
    }

    /**
     * 伝票から参照されている得意先のコード変更を拒否する（003 design.html S9①）。
     *
     * 参照が無いうちは自由に変更できる。伝票は得意先をIDで参照しているためコードを変えても
     * 紐付けは切れないが、帳票・連携先・利用者の記憶はコードで得意先を特定しているため、
     * 取引が始まった後にコードが変わると過去の伝票と突き合わせられなくなる。
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $record = $this->route('customer');

                if (! $record instanceof Customer || $validator->errors()->has('code')) {
                    return;
                }

                if ((string) $this->input('code') !== (string) $record->code && $record->isReferencedByDocuments()) {
                    $validator->errors()->add(
                        'code',
                        '伝票（見積・受注）から参照されているため、得意先コードは変更できません。'
                    );
                }
            },
        ];
    }
}
