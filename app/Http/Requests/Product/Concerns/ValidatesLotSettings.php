<?php

namespace App\Http\Requests\Product\Concerns;

/**
 * 商品のロット管理の設定（004a design.html S5・design_inventory.html「商品マスタの入力フォーム」）の入力チェック。
 * 新規登録と編集で同じ規則のため、Store/UpdateProductRequest の両方から使う。
 *
 * ロット管理しない商品の期限の必須・期限間近の日数は、画面では無効にして送らない。保存時はコントローラーが
 * false／NULL にそろえる（ProductController::fillFromRequest）。
 */
trait ValidatesLotSettings
{
    /**
     * @return array<string, array<int, string>>
     */
    protected function lotSettingRules(): array
    {
        return [
            // チェックボックスのため、外したときは送られてこない（false として扱う）。
            'is_lot_managed' => ['boolean'],
            'expiry_required' => ['boolean'],
            // 空なら30日。1〜999 の整数。
            'expiry_warning_days' => ['nullable', 'integer', 'min:1', 'max:999'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function lotSettingAttributes(): array
    {
        return [
            'is_lot_managed' => 'ロット管理',
            'expiry_required' => '賞味期限の必須',
            'expiry_warning_days' => '期限間近とする日数',
        ];
    }

    protected function normalizeLotSettingInput(): void
    {
        if ($this->input('expiry_warning_days') === '') {
            $this->merge(['expiry_warning_days' => null]);
        }
    }
}
