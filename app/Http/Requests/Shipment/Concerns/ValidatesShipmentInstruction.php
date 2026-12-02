<?php

namespace App\Http\Requests\Shipment\Concerns;

use App\Models\Order;
use App\Models\Shipment;
use App\Services\Fulfillment\QuantityRules;
use App\Services\Fulfillment\ShipmentInstructor;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\Validator;

/**
 * 出荷指示の登録・修正で共通の入力検証（004b design_shipment.html「出荷指示の登録（受注から）・修正」）。
 *
 * 送られた値の形に加えて、指示数の上限（指示できる数）・小数の決まり・期限切れのロットを、開いたときの値で確かめて
 * その行の赤い文字にする（出荷確定・打ち切り・返品と同じ）。判定はサービスの ShipmentInstructor::lineError() と同じものを使う。
 * 受注をロックしたあとの値でもサービスがもう一度確かめ、そこで止まったとき（画面を開いたあとに引当が動いた）だけ上部の帯になる。
 * この受注この倉庫の引当の行ではないIDは、ここでは飛ばし、サービスが拒否する。
 * ブラウザの吹き出しで止めないため、数の範囲・必須はここで返し、赤い文字で出す。
 */
trait ValidatesShipmentInstruction
{
    /**
     * @return array<string, mixed>
     */
    protected function instructionRules(): array
    {
        return [
            'planned_shipment_date' => ['required', 'date'],
            'delivery_address_id' => ['nullable', 'integer'],
            'note' => ['nullable', 'string', 'max:500'],
            'version' => ['required', 'integer'],
            'lines' => ['required', 'array'],
            'lines.*.quantity' => ['bail', 'nullable', 'numeric', 'decimal:0,2', 'min:0', 'regex:'.QuantityRules::PATTERN],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'planned_shipment_date' => '出荷予定日',
            'delivery_address_id' => '届け先',
            'note' => '備考',
            'lines' => '明細',
            'lines.*.quantity' => '指示数',
            'version' => 'バージョン',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'lines.*.quantity.decimal' => '指示数は小数2桁までで入力してください。',
            'lines.*.quantity.min' => '指示数は0以上で入力してください。',
            'lines.*.quantity.regex' => '指示数は0以上の数（小数2桁まで）で入力してください。',
        ];
    }

    /**
     * 0より大きい指示数を入れた行ごとに、指示できる数・小数の決まり・期限切れのロットを確かめ、その行のエラーにする。
     * $shipment は修正のとき（指示できる数にこの出荷の指示数を足す）。
     */
    protected function validateInstructableLines(Validator $validator, Order $order, int $warehouseId, ?Shipment $shipment = null): void
    {
        $instructor = app(ShipmentInstructor::class);
        $lines = $instructor->formLines($order, $warehouseId, $shipment)->keyBy(fn (array $line) => $line['allocation']->getKey());
        $today = CarbonImmutable::today();

        foreach ((array) $this->input('lines', []) as $allocationId => $line) {
            $key = "lines.{$allocationId}.quantity";
            $quantity = is_array($line) ? ($line['quantity'] ?? null) : null;
            $formLine = $lines->get((int) $allocationId);

            if ($formLine === null || $validator->errors()->has($key) || ! QuantityRules::isWellFormed($quantity) || bccomp((string) $quantity, '0', 2) === 0) {
                continue;
            }

            $error = $instructor->lineError($formLine['allocation'], (string) $quantity, $formLine['instructable'], $today);

            if ($error !== null) {
                $validator->errors()->add($key, $error);
            }
        }
    }

    /**
     * 指示数が1行も入っていなければ、明細の上にエラーを出す。
     */
    protected function validateAnyQuantity(Validator $validator): void
    {
        foreach ((array) $this->input('lines', []) as $line) {
            $quantity = is_array($line) ? ($line['quantity'] ?? null) : null;

            if (is_numeric($quantity) && bccomp((string) $quantity, '0', 2) > 0) {
                return;
            }
        }

        $validator->errors()->add('lines', '指示数を1行以上入れてください。');
    }
}
