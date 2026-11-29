<?php

namespace App\Http\Requests\Order;

use App\Enums\PermissionCode;
use App\Models\Order;
use App\Services\Fulfillment\OrderCloser;
use App\Services\Fulfillment\QuantityRules;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * 打ち切り（004b design_order.html「打ち切り」の入力項目）。
 *
 * 打ち切る数の送信名は受注明細の ID（lines[{id}][quantity]）。空＝打ち切らない。0より大きく打ち切れる数以下・小数の決まりを確かめ、
 * 1行も入っていなければ「打ち切る数を入れてください」。理由は必須（200文字）。ロック後の値での確かめはサービス（OrderCloser）。
 */
class CloseOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(PermissionCode::OrderUpdate->value);
    }

    private function order(): ?Order
    {
        $order = $this->route('order');

        return $order instanceof Order ? $order : null;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'reason' => '理由',
            'lines.*.quantity' => '打ち切る数',
            'version' => 'バージョン',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'lines.*.quantity.decimal' => '打ち切る数は小数2桁までで入力してください。',
            'lines.*.quantity.gt' => '打ち切る数は0より大きい数で入力してください。',
            'lines.*.quantity.regex' => '打ち切る数は0より大きい数（小数2桁まで）で入力してください。',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'version' => ['required', 'integer'],
            'reason' => ['required', 'string', 'max:200'],
            'lines' => ['nullable', 'array'],
            'lines.*.quantity' => ['bail', 'nullable', 'numeric', 'decimal:0,2', 'gt:0', 'regex:'.QuantityRules::PATTERN],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $order = $this->order();

                if ($order === null) {
                    return;
                }

                $details = $order->details()->with(['allocations', 'product'])->get()->keyBy('id');
                $any = false;

                foreach ((array) $this->input('lines', []) as $detailId => $line) {
                    $key = "lines.{$detailId}.quantity";
                    $value = is_array($line) ? ($line['quantity'] ?? null) : null;

                    if ($value === null || $value === '' || $validator->errors()->has($key)) {
                        continue;
                    }

                    $any = true;
                    $detail = $details->get((int) $detailId);

                    if ($detail === null) {
                        $validator->errors()->add('lines', 'この受注の明細ではない行が送られました。');

                        continue;
                    }

                    if (bccomp((string) $value, OrderCloser::closableQuantity($detail), 2) > 0) {
                        $validator->errors()->add($key, '打ち切れる数より多くは入力できません。');
                    } elseif (! QuantityRules::isAllowed($detail->product, (string) $value)) {
                        $validator->errors()->add($key, QuantityRules::message($detail->product));
                    }
                }

                if (! $any && ! $validator->errors()->has('lines.*')) {
                    $validator->errors()->add('lines', '打ち切る数を入れてください。');
                }
            },
        ];
    }
}
