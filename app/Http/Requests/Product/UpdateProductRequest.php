<?php

namespace App\Http\Requests\Product;

use App\Enums\PermissionCode;
use App\Enums\TaxCategory;
use App\Http\Requests\Product\Concerns\ValidatesLotSettings;
use App\Models\Product;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class UpdateProductRequest extends FormRequest
{
    use ValidatesLotSettings;

    public function authorize(): bool
    {
        return (bool) $this->user()?->can(PermissionCode::ProductUpdate->value);
    }

    /**
     * 空欄で送られた任意項目はnullとして扱う。
     */
    protected function prepareForValidation(): void
    {
        foreach (['spec', 'standard_price', 'cost_price', 'category'] as $key) {
            if ($this->input($key) === '') {
                $this->merge([$key => null]);
            }
        }

        $this->normalizeLotSettingInput();
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'code' => '商品コード',
            'name' => '商品名',
            ...$this->lotSettingAttributes(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'code' => [
                'required',
                'string',
                'max:20',
                Rule::unique('products', 'code')
                    ->where('company_id', Auth::user()->company_id)
                    ->ignore($this->route('product')),
            ],
            'name' => ['required', 'string', 'max:100'],
            'spec' => ['nullable', 'string', 'max:100'],
            'unit' => ['required', 'string', 'max:20'],
            // 列（DECIMAL(15,2)）に合わせて小数2桁まで。3桁目以降は DB が黙って丸めるため受け付けない（2026-11-22。画面の吹き出しで止めない代わり）。
            'standard_price' => ['bail', 'nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999999.99'],
            'cost_price' => ['bail', 'nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999999.99'],
            'tax_category' => ['required', 'integer', Rule::in(TaxCategory::values())],
            // チェックボックスのため、外したときは送られてこない（false として扱う）。
            'is_sold_by_weight' => ['boolean'],
            'category' => ['nullable', 'string', 'max:50'],
            'is_inactive' => ['boolean'],
            ...$this->lotSettingRules(),
        ];
    }

    /**
     * 伝票から参照されている商品のコード変更を拒否する（003 design.html S9①）。
     *
     * 参照が無いうちは自由に変更できる。伝票は商品をIDで参照しているためコードを変えても
     * 紐付けは切れないが、帳票・連携先・利用者の記憶はコードで商品を特定しているため、
     * 取引が始まった後にコードが変わると過去の伝票と突き合わせられなくなる。
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $record = $this->route('product');

                if (! $record instanceof Product || $validator->errors()->has('code')) {
                    return;
                }

                if ((string) $this->input('code') !== (string) $record->code && $record->isReferencedByDocuments()) {
                    $validator->errors()->add(
                        'code',
                        '伝票（見積・受注・入庫・在庫調整・移動・棚卸）から参照されているため、商品コードは変更できません。'
                    );
                }
            },
            // 在庫の記録がある商品はロット管理を切り替えられない（004a design.html S5）。在庫の行がロットの有無で
            // 分かれてしまうため。期限の必須・間近の日数はいつでも変えられる（変えたあとの入庫から効く）。
            function (Validator $validator): void {
                $record = $this->route('product');

                if (! $record instanceof Product || $validator->errors()->has('is_lot_managed')) {
                    return;
                }

                if ($this->boolean('is_lot_managed') !== (bool) $record->is_lot_managed && $record->hasInventoryRecords()) {
                    $validator->errors()->add('is_lot_managed', '在庫の記録がある商品は、ロット管理の設定を変更できません。');
                }
            },
        ];
    }
}
