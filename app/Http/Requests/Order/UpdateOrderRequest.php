<?php

namespace App\Http\Requests\Order;

use App\Enums\PermissionCode;
use App\Http\Requests\Concerns\ValidatesDocumentDetails;
use App\Http\Requests\Concerns\ValidatesOrderWarehouses;
use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOrderRequest extends FormRequest
{
    use ValidatesDocumentDetails, ValidatesOrderWarehouses;

    public function authorize(): bool
    {
        if (! $this->user()?->can(PermissionCode::OrderUpdate->value)) {
            return false;
        }

        // 編集できるのは作成中のときだけ。確定済みの受注は「作成中へ戻す」を経由させる（D12）。
        // 詳細画面に編集ボタンを出さないのと同じ条件をサーバー側でも確認する。
        return $this->order()?->isEditable() === true;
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
            'version' => 'バージョン',
        ], $this->detailAttributes(), $this->warehouseAttributes());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $order = $this->order();

        return array_merge([
            'order_date' => ['required', 'date'],
            'delivery_date' => ['required', 'date', 'after_or_equal:order_date'],
            // 編集時は無効化された現在値も選択肢に残すため、現在値を渡して範囲へ含める。
            'customer_id' => [
                'required',
                'integer',
                Rule::in(Customer::selectable($order?->customer_id)->pluck('id')->all()),
            ],
            'delivery_address_id' => ['nullable', 'integer', Rule::in($this->selectableDeliveryAddressIds())],
            'staff_id' => [
                'required',
                'integer',
                Rule::in(User::selectableStaff($order?->staff_id)->pluck('id')->all()),
            ],
            'version' => ['required', 'integer'],
        ], $this->detailRules($this->currentDetailIds()), $this->warehouseRules($order));
    }

    public function after(): array
    {
        return [
            fn (Validator $validator) => $this->validateDetailBusinessRules($validator),
            // 出荷済・請求済・引当のある明細行の削除・数量減少は拒否する（安全のための確認。004b design.html S8）。
            fn (Validator $validator) => $this->validateShippedDetails($validator),
        ];
    }

    /**
     * 出荷済数・請求済数・引当数が0でない明細行を守る（003 design.html S6「削除の制限」・004b design.html S8）。
     *
     * 作成中へ戻せるのは出荷が始まる前だけで、戻すときに引当も外れるため通常は働かない。安全のための確認として残す
     * （004b で引当数の条件を足した。申し送り 003_S6）。
     */
    private function validateShippedDetails(Validator $validator): void
    {
        $order = $this->order();

        if ($order === null) {
            return;
        }

        $submitted = collect($this->input('details'))
            ->filter(fn ($row) => is_array($row) && ! empty($row['id']))
            ->keyBy(fn ($row) => (int) $row['id']);

        foreach ($order->details as $detail) {
            if (! $detail->hasShipped() && ! $detail->hasInvoiced() && ! $detail->hasAllocated()) {
                continue;
            }

            $row = $submitted->get($detail->getKey());

            if ($row === null) {
                $validator->errors()->add(
                    'details',
                    sprintf('%d行目（%s）は出荷済・請求済または引当済のため削除できません。', $detail->line_no, $detail->product_name)
                );

                continue;
            }

            if (bccomp((string) ($row['quantity'] ?? '0'), (string) $detail->quantity, 2) < 0) {
                $validator->errors()->add(
                    'details',
                    sprintf('%d行目（%s）は出荷済・請求済または引当済のため数量を減らせません。', $detail->line_no, $detail->product_name)
                );
            }
        }
    }

    /**
     * この受注に属する明細のID。他の受注の明細IDを送られても受け付けないようにする。
     *
     * @return array<int, int>
     */
    private function currentDetailIds(): array
    {
        return $this->order()?->details()->pluck('id')->all() ?? [];
    }

    /**
     * 入力された得意先に紐づく納品先のID。
     *
     * @return array<int, int>
     */
    protected function selectableDeliveryAddressIds(): array
    {
        $customer = Customer::find($this->input('customer_id'));

        return $customer === null ? [] : $customer->deliveryAddresses()->pluck('id')->all();
    }

    /**
     * 既存明細が参照している商品のID。無効化された商品が付いた行も保存できるようにする。
     *
     * @return array<int, int>
     */
    protected function currentDetailProductIds(): array
    {
        return $this->order()?->details()->whereNotNull('product_id')->pluck('product_id')->all() ?? [];
    }

    private function order(): ?Order
    {
        $order = $this->route('order');

        return $order instanceof Order ? $order : null;
    }
}
