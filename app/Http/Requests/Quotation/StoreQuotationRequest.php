<?php

namespace App\Http\Requests\Quotation;

use App\Enums\PermissionCode;
use App\Http\Requests\Concerns\ValidatesDocumentDetails;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreQuotationRequest extends FormRequest
{
    use ValidatesDocumentDetails;

    public function authorize(): bool
    {
        return (bool) $this->user()?->can(PermissionCode::QuotationCreate->value);
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        // 明細の各項目の表示名は明細規則と同じトレイトで管理する（003 review RQ-7）。
        return array_merge([
            'quotation_date' => '見積日',
            'valid_until' => '有効期限',
            'customer_id' => '得意先',
            'staff_id' => '担当者',
            'details' => '明細',
        ], $this->detailAttributes());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_merge([
            'quotation_date' => ['required', 'date'],
            // 有効期限は見積日より前にできない（有効期限切れの見積を最初から作らせない）。
            'valid_until' => ['required', 'date', 'after_or_equal:quotation_date'],
            // 画面のセレクトボックスと同じ範囲で検証する（002のレビューRQ-2）。
            'customer_id' => ['required', 'integer', Rule::in(Customer::selectable()->pluck('id')->all())],
            'staff_id' => ['required', 'integer', Rule::in(User::selectableStaff()->pluck('id')->all())],
        ], $this->detailRules());
    }

    /**
     * 区分ごとの数値の範囲と伝票全体の整合は、型の検証が通った後に確認する。
     */
    public function after(): array
    {
        return [
            fn (Validator $validator) => $this->validateDetailBusinessRules($validator),
        ];
    }

    /**
     * 新規作成では既存明細が無いため、商品の選択肢は有効な商品だけになる。
     *
     * @return array<int, int>
     */
    protected function currentDetailProductIds(): array
    {
        return [];
    }
}
