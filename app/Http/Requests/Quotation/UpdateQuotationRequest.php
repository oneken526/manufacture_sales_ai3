<?php

namespace App\Http\Requests\Quotation;

use App\Enums\PermissionCode;
use App\Http\Requests\Concerns\ValidatesDocumentDetails;
use App\Models\Customer;
use App\Models\Quotation;
use App\Models\User;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateQuotationRequest extends FormRequest
{
    use ValidatesDocumentDetails;

    public function authorize(): bool
    {
        if (! $this->user()?->can(PermissionCode::QuotationUpdate->value)) {
            return false;
        }

        // 受注確定・失注の見積は編集できない（詳細画面に編集ボタンを出さないのと同じ条件を
        // サーバー側でも確認する。design_quotation.html 入力フォームの「開ける条件」）。
        return $this->quotation()?->isEditable() === true;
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
            'version' => 'バージョン',
        ], $this->detailAttributes());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $quotation = $this->quotation();

        return array_merge([
            'quotation_date' => ['required', 'date'],
            'valid_until' => ['required', 'date', 'after_or_equal:quotation_date'],
            // 編集時は無効化された現在値も選択肢に残すため、現在値を渡して範囲へ含める。
            'customer_id' => [
                'required',
                'integer',
                Rule::in(Customer::selectable($quotation?->customer_id)->pluck('id')->all()),
            ],
            'staff_id' => [
                'required',
                'integer',
                Rule::in(User::selectableStaff($quotation?->staff_id)->pluck('id')->all()),
            ],
            // 画面を開いた時点のバージョン。競合の判定は保存時のUPDATEが行う（design.html S6）。
            'version' => ['required', 'integer'],
        ], $this->detailRules($this->currentDetailIds()));
    }

    public function after(): array
    {
        return [
            fn (Validator $validator) => $this->validateDetailBusinessRules($validator),
        ];
    }

    /**
     * この見積に属する明細のID。他の見積の明細IDを送られても受け付けないようにする。
     *
     * @return array<int, int>
     */
    private function currentDetailIds(): array
    {
        return $this->quotation()?->details()->pluck('id')->all() ?? [];
    }

    /**
     * 既存明細が参照している商品のID。無効化された商品が付いた行も保存できるようにする。
     *
     * @return array<int, int>
     */
    protected function currentDetailProductIds(): array
    {
        return $this->quotation()?->details()->whereNotNull('product_id')->pluck('product_id')->all() ?? [];
    }

    private function quotation(): ?Quotation
    {
        $quotation = $this->route('quotation');

        return $quotation instanceof Quotation ? $quotation : null;
    }
}
