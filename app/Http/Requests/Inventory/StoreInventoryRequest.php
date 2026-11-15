<?php

namespace App\Http\Requests\Inventory;

use App\Enums\PermissionCode;
use App\Models\Product;
use App\Models\Warehouse;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInventoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(PermissionCode::InventoryCreate->value);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // 画面のセレクトボックスと同じ条件（自社かつ有効）で検証する。
            //
            // 重複判定からは削除済み（deleted_at）の行を除外する。削除済みの組み合わせは
            // エラーにせず、コントローラー側でその行を復活させる運用のため（issues D11 / review RQ-4）。
            // 生きている行同士の重複はここと、DBの複合ユニーク制約の両方で防ぐ。
            'product_id' => [
                'required',
                Rule::in(Product::selectable()->pluck('id')->all()),
                Rule::unique('inventories', 'product_id')
                    ->where('warehouse_id', $this->input('warehouse_id'))
                    ->whereNull('deleted_at'),
            ],
            'warehouse_id' => ['required', Rule::in(Warehouse::selectable()->pluck('id')->all())],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'product_id.unique' => 'この商品と倉庫の組み合わせの在庫レコードは既に登録されています。',
        ];
    }
}
