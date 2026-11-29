<?php

namespace App\Http\Requests\Order;

use App\Enums\PermissionCode;
use App\Http\Requests\Concerns\ValidatesDocumentDetails;
use App\Http\Requests\Concerns\ValidatesOrderWarehouses;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOrderRequest extends FormRequest
{
    use ValidatesDocumentDetails, ValidatesOrderWarehouses;

    public function authorize(): bool
    {
        return (bool) $this->user()?->can(PermissionCode::OrderCreate->value);
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        // 明細の各項目の表示名は明細規則と同じトレイトで管理する（003 review RQ-7）。
        return array_merge([
            'order_date' => '受注日',
            'delivery_date' => '納期',
            'customer_id' => '得意先',
            'delivery_address_id' => '納品先',
            'staff_id' => '担当者',
            'details' => '明細',
        ], $this->detailAttributes(), $this->warehouseAttributes());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_merge([
            'order_date' => ['required', 'date'],
            // 納期は受注日より前にできない（過去日を警告なしに通さない）。
            'delivery_date' => ['required', 'date', 'after_or_equal:order_date'],
            'customer_id' => ['required', 'integer', Rule::in(Customer::selectable()->pluck('id')->all())],
            // 納品先は選択中の得意先に紐づくものだけ。他の得意先配下のIDを受け付けない
            // （customer_delivery_addressesはcompany_idを持たないため必ず得意先を経由する）。
            'delivery_address_id' => ['nullable', 'integer', Rule::in($this->selectableDeliveryAddressIds())],
            'staff_id' => ['required', 'integer', Rule::in(User::selectableStaff()->pluck('id')->all())],
        ], $this->detailRules(), $this->warehouseRules(null));
    }

    public function after(): array
    {
        return [
            fn (Validator $validator) => $this->validateDetailBusinessRules($validator),
        ];
    }

    /**
     * 入力された得意先に紐づく納品先のID。得意先が未選択・不正な場合は空になり、
     * 納品先を送っていればそこでエラーになる（得意先側のエラーも別に出る）。
     *
     * @return array<int, int>
     */
    protected function selectableDeliveryAddressIds(): array
    {
        $customer = Customer::find($this->input('customer_id'));

        return $customer === null ? [] : $customer->deliveryAddresses()->pluck('id')->all();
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
