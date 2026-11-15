<?php

namespace App\Http\Requests\Order;

use App\Enums\PermissionCode;
use App\Models\Quotation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * 見積→受注変換の実行（design_conversion.html「画面項目（入力するもの）」）。
 *
 * 入力させるのは受注にしか無い項目（受注日・納期・納品先）だけ。得意先・担当者・明細は見積の
 * 値をそのままコピーするため受け取らない（変換画面で明細を編集できるようにすると「得意先へ
 * 提示した見積」と「受注の内容」が無言で食い違う）。
 *
 * 変換専用の権限は作らず、quotation.view ＋ order.create の両方で判定する（共通ルール S10）。
 * 変換できる条件（提示済・有効期限が本日以降）の確認はQuotationConverterが行う。画面を表示した
 * 後に条件が変わっている場合に備えて実行時に再確認するため、ここでは見ない。
 */
class StoreOrderFromQuotationRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return (bool) $user?->can(PermissionCode::QuotationView->value)
            && (bool) $user?->can(PermissionCode::OrderCreate->value);
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'order_date' => '受注日',
            'delivery_date' => '納期',
            'delivery_address_id' => '納品先',
            'version' => 'バージョン',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'order_date' => ['required', 'date'],
            'delivery_date' => ['required', 'date', 'after_or_equal:order_date'],
            // 見積の得意先に紐づく納品先だけ。得意先は変換画面で変更できないため見積から引く。
            'delivery_address_id' => ['nullable', 'integer', Rule::in($this->selectableDeliveryAddressIds())],
            // 画面を開いた時点の見積のバージョン。競合の判定は見積のステータス更新が行う（S6）。
            'version' => ['required', 'integer'],
        ];
    }

    /**
     * 見積の得意先に紐づく納品先のID。
     *
     * customer_delivery_addressesはcompany_idを持たないため、必ず親の得意先を経由して取得する
     * （他の得意先配下のIDを指定された場合に通らないようにする）。
     *
     * @return array<int, int>
     */
    private function selectableDeliveryAddressIds(): array
    {
        $customer = $this->quotation()?->customer;

        return $customer === null ? [] : $customer->deliveryAddresses()->pluck('id')->all();
    }

    private function quotation(): ?Quotation
    {
        $quotation = $this->route('quotation');

        return $quotation instanceof Quotation ? $quotation : null;
    }
}
