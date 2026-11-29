<?php

namespace App\Http\Requests\Concerns;

use App\Models\Order;
use Illuminate\Validation\Rule;

/**
 * 受注の出荷倉庫（ヘッダの既定・明細の行ごと）の入力検証（004b design.html S3・design_order.html「受注の入力」）。
 *
 * 選べるのは自社の有効な通常の倉庫（不良品の倉庫は出さない）。編集する受注がすでに持っている倉庫は、
 * 無効にしたあとでも選択肢に残す（002 の scopeSelectableIncluding と同じ考え方）。画面の選択肢
 * （OrderController::formViewData）と同じ範囲を Order::shippingWarehouseOptions() から取る。
 * 作成中は空でも保存できる。区分2・3 の行の値は保存のときに空にする（DocumentDetailBuilder）。
 */
trait ValidatesOrderWarehouses
{
    /**
     * @return array<string, mixed>
     */
    protected function warehouseRules(?Order $order): array
    {
        $allowed = Rule::in(Order::shippingWarehouseOptions($order)->pluck('id')->all());

        return [
            'warehouse_id' => ['nullable', 'integer', $allowed],
            'details.*.warehouse_id' => ['nullable', 'integer', $allowed],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function warehouseAttributes(): array
    {
        return [
            'warehouse_id' => '出荷倉庫',
            'details.*.warehouse_id' => '出荷倉庫',
        ];
    }
}
