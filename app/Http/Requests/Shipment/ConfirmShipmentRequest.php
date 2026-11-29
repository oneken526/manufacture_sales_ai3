<?php

namespace App\Http\Requests\Shipment;

use App\Enums\PermissionCode;
use App\Models\Shipment;
use App\Services\Fulfillment\QuantityRules;
use App\Services\Inventory\StocktakeCutoff;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * 出荷確定（1件。004b design_shipment.html「出荷確定」）。
 *
 * 確定数の送信名は出荷明細の ID（lines[{id}][quantity]）。この出荷の明細ごとに必須・0以上・指示数以下・小数の決まりを確かめる。
 * 全行0・期限切れのロット・在庫の数による拒否は、ロック後の値でサービス（ShipmentConfirmer）が確かめる。
 */
class ConfirmShipmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(PermissionCode::ShipmentConfirm->value);
    }

    private function shipment(): ?Shipment
    {
        $shipment = $this->route('shipment');

        return $shipment instanceof Shipment ? $shipment : null;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'shipment_date' => '出荷日',
            'lines.*.quantity' => '確定数',
            'version' => 'バージョン',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'shipment_date.before_or_equal' => '出荷日は今日以前の日付にしてください。',
            'lines.*.quantity.decimal' => '確定数は小数2桁までで入力してください。',
            'lines.*.quantity.min' => '確定数は0以上で入力してください。',
            'lines.*.quantity.regex' => '確定数は0以上の数（小数2桁まで）で入力してください。',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [
            'version' => ['required', 'integer'],
            'shipment_date' => ['required', 'date', 'before_or_equal:today'],
            'lines' => ['required', 'array'],
        ];

        foreach ($this->shipment()?->details ?? [] as $detail) {
            $rules["lines.{$detail->id}.quantity"] = ['bail', 'required', 'numeric', 'decimal:0,2', 'min:0', 'regex:'.QuantityRules::PATTERN];
        }

        return $rules;
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $shipment = $this->shipment();

                if ($shipment === null) {
                    return;
                }

                if (! $validator->errors()->has('shipment_date')) {
                    $error = StocktakeCutoff::dateError($shipment->warehouse, (string) $this->input('shipment_date'));

                    if ($error !== null) {
                        $validator->errors()->add('shipment_date', $error);
                    }
                }

                $total = '0';

                foreach ($shipment->details()->with('orderDetail.product')->get() as $detail) {
                    $key = "lines.{$detail->id}.quantity";

                    if ($validator->errors()->has($key)) {
                        continue;
                    }

                    $quantity = (string) $this->input($key);

                    if (bccomp($quantity, (string) $detail->instructed_quantity, 2) > 0) {
                        $validator->errors()->add($key, '指示数より多くは確定できません。');
                    } elseif (! QuantityRules::isAllowed($detail->orderDetail->product, $quantity)) {
                        $validator->errors()->add($key, QuantityRules::message($detail->orderDetail->product));
                    }

                    $total = bcadd($total, $quantity, 2);
                }

                if (! $validator->errors()->any() && bccomp($total, '0', 2) === 0) {
                    $validator->errors()->add('lines', '確定数が全行0です。出せない場合は出荷指示を取り消してください。');
                }
            },
        ];
    }
}
