<?php

namespace App\Http\Requests\InventoryTransfer;

use App\Enums\AdjustmentReason;
use App\Enums\PermissionCode;
use App\Models\InventoryTransfer;
use App\Services\Inventory\StocktakeCutoff;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * 移動の着荷確定（004a design_transfer.html「移動の着荷確定」）。
 *
 * 明細の送信名は移動明細の ID（details[{id}][arrived_quantity]）。この移動の明細の ID だけを受け付け、すべての明細を求める
 * （他の移動の明細を書き換えさせない。行の追加・削除はできない）。
 */
class ArriveInventoryTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(PermissionCode::InventoryUpdate->value);
    }

    private function transfer(): ?InventoryTransfer
    {
        $transfer = $this->route('inventory_transfer');

        return $transfer instanceof InventoryTransfer ? $transfer : null;
    }

    /**
     * 差が無い行の差の理由は送られても使わない（空にする）。
     */
    protected function prepareForValidation(): void
    {
        $details = $this->input('details');

        if (! is_array($details)) {
            return;
        }

        foreach ($details as $id => $row) {
            if (is_array($row) && ($row['shortage_reason'] ?? null) === '') {
                $details[$id]['shortage_reason'] = null;
            }
        }

        $this->merge(['details' => $details]);
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'arrival_date' => '着荷日',
            'details.*.arrived_quantity' => '着いた数',
            'details.*.shortage_reason' => '差の理由',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'arrival_date.before_or_equal' => '着荷日は今日以前の日付にしてください。',
            'arrival_date.after_or_equal' => '着荷日は出庫日以降の日付にしてください。',
            'details.*.arrived_quantity.decimal' => '着いた数は小数2桁までで入力してください。',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $transfer = $this->transfer();
        $rules = [
            'version' => ['required', 'integer'],
            'arrival_date' => ['required', 'date', 'before_or_equal:today'],
            'details' => ['required', 'array'],
        ];

        if ($transfer !== null) {
            $rules['arrival_date'][] = 'after_or_equal:'.$transfer->transfer_date->format('Y-m-d');
        }

        // 行ごとの規則は、この移動の明細の ID ごとに組み立てる（送られなかった明細は必須のエラーになる）。
        foreach ($transfer?->details ?? [] as $detail) {
            $rules["details.{$detail->id}.arrived_quantity"] = ['bail', 'required', 'numeric', 'decimal:0,2'];
            $rules["details.{$detail->id}.shortage_reason"] = ['nullable', 'integer', Rule::in(array_map(fn (AdjustmentReason $reason) => $reason->value, AdjustmentReason::shortageReasons()))];
        }

        return $rules;
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $transfer = $this->transfer();

                if ($transfer === null) {
                    return;
                }

                $details = (array) $this->input('details', []);
                $detailIds = $transfer->details->pluck('id')->map(fn ($id) => (string) $id)->all();

                if (array_diff(array_map('strval', array_keys($details)), $detailIds) !== []) {
                    $validator->errors()->add('details', 'この移動の明細ではない行が送られました。');
                }

                foreach ($transfer->details as $detail) {
                    $key = "details.{$detail->id}";

                    if ($validator->errors()->has("{$key}.arrived_quantity")) {
                        continue;
                    }

                    $arrived = (string) ($details[$detail->id]['arrived_quantity'] ?? '0');

                    if (bccomp($arrived, '0', 2) < 0) {
                        $validator->errors()->add("{$key}.arrived_quantity", '着いた数は0以上で入力してください。');

                        continue;
                    }

                    if (bccomp($arrived, (string) $detail->quantity, 2) > 0) {
                        $validator->errors()->add("{$key}.arrived_quantity", '出した数より多くは入力できません。');

                        continue;
                    }

                    if (! $detail->product?->is_sold_by_weight && bccomp($arrived, bcadd($arrived, '0', 0), 2) !== 0) {
                        $validator->errors()->add("{$key}.arrived_quantity", '量り売りでない商品の数は整数で入力してください。');

                        continue;
                    }

                    if (bccomp($arrived, (string) $detail->quantity, 2) < 0 && empty($details[$detail->id]['shortage_reason'])) {
                        $validator->errors()->add("{$key}.shortage_reason", '着いた数が少ない行は、差の理由を選んでください。');
                    }
                }

                // 着荷日は、移動先で最後に確定した棚卸の棚卸日以降（design.html S7）。
                if (! $validator->errors()->has('arrival_date')) {
                    $error = StocktakeCutoff::dateError($transfer->toWarehouse, (string) $this->input('arrival_date'));

                    if ($error !== null) {
                        $validator->errors()->add('arrival_date', $error);
                    }
                }
            },
        ];
    }
}
