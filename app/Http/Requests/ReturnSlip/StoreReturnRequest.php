<?php

namespace App\Http\Requests\ReturnSlip;

use App\Enums\PermissionCode;
use App\Enums\ReturnCondition;
use App\Enums\ReturnReason;
use App\Models\Shipment;
use App\Models\Warehouse;
use App\Services\Fulfillment\QuantityRules;
use App\Services\Fulfillment\ReturnRecorder;
use App\Services\Inventory\StocktakeCutoff;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * 返品の登録（出荷から。004b design_return.html「返品の登録」）。
 *
 * 明細の送信名は出荷明細の ID（lines[{id}][quantity|condition|warehouse_id]）。数を入れた行だけ、良品／不良品と入れる倉庫を求める。
 * 返品できる数の上限は、出荷をロックしたあとの値でサービス（ReturnRecorder）がもう一度確かめる。
 */
class StoreReturnRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(PermissionCode::ReturnCreate->value);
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
            'return_date' => '返品日',
            'reason' => '理由',
            'note' => '備考',
            'lines.*.quantity' => '返品する数',
            'lines.*.condition' => '良品／不良品',
            'lines.*.warehouse_id' => '入れる倉庫',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'return_date.before_or_equal' => '返品日は今日以前の日付にしてください。',
            'return_date.after_or_equal' => '返品日は元の出荷日以降の日付にしてください。',
            'note.required_if' => '理由が「その他」のときは備考を入れてください。',
            'lines.*.quantity.decimal' => '返品する数は小数2桁までで入力してください。',
            'lines.*.quantity.min' => '返品する数は0以上で入力してください。',
            'lines.*.quantity.regex' => '返品する数は0以上の数（小数2桁まで）で入力してください。',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [
            'return_date' => ['required', 'date', 'before_or_equal:today'],
            'reason' => ['required', 'integer', Rule::in(ReturnReason::values())],
            'note' => ['nullable', 'string', 'max:500', 'required_if:reason,'.ReturnReason::Other->value],
            'lines' => ['required', 'array'],
            'lines.*.quantity' => ['bail', 'nullable', 'numeric', 'decimal:0,2', 'min:0', 'regex:'.QuantityRules::PATTERN],
            'lines.*.condition' => ['nullable', 'integer', Rule::in(ReturnCondition::values())],
            'lines.*.warehouse_id' => ['nullable', 'integer'],
        ];

        if ($date = $this->shipment()?->shipment_date) {
            $rules['return_date'][] = 'after_or_equal:'.$date->format('Y-m-d');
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

                $details = $shipment->details()->with(['orderDetail.product', 'returnDetails.returnSlip'])->get()->keyBy('id');
                $warehouses = Warehouse::query()->where('is_active', true)->get()->keyBy('id');
                $any = false;

                foreach ((array) $this->input('lines', []) as $detailId => $line) {
                    $key = "lines.{$detailId}";
                    $quantity = is_array($line) ? ($line['quantity'] ?? null) : null;

                    if (ReturnRecorder::isBlankQuantity($quantity) || $validator->errors()->has("{$key}.quantity")) {
                        continue;
                    }

                    $any = true;
                    $detail = $details->get((int) $detailId);

                    if ($detail === null) {
                        $validator->errors()->add('lines', 'この出荷の明細ではない行が送られました。');

                        continue;
                    }

                    // 1行の確かめは登録のサービスと同じ関数（同じ判定・同じ文）。
                    $warehouse = $warehouses->get((int) ($line['warehouse_id'] ?? 0));
                    $error = ReturnRecorder::lineError($detail, (string) $quantity, ReturnCondition::tryFrom((int) ($line['condition'] ?? 0)), $warehouse);

                    if ($error !== null) {
                        $validator->errors()->add("{$key}.{$error['field']}", $error['message']);
                    } elseif (! $validator->errors()->has('return_date') && ($dateError = StocktakeCutoff::dateError($warehouse, (string) $this->input('return_date'))) !== null) {
                        $validator->errors()->add('return_date', $dateError);
                    }
                }

                if (! $any && ! $validator->errors()->has('lines.*')) {
                    $validator->errors()->add('lines', '返品する数を入れてください。');
                }
            },
        ];
    }
}
