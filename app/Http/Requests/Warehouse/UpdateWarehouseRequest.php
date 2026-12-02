<?php

namespace App\Http\Requests\Warehouse;

use App\Enums\PermissionCode;
use App\Enums\WarehouseType;
use App\Models\Office;
use App\Models\Warehouse;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class UpdateWarehouseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(PermissionCode::WarehouseUpdate->value);
    }

    /**
     * 空文字で送られた所属拠点は「未選択」として扱う。
     */
    protected function prepareForValidation(): void
    {
        if ($this->input('office_id') === '') {
            $this->merge(['office_id' => null]);
        }
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'code' => '倉庫コード',
            'name' => '倉庫名',
            'warehouse_type' => '倉庫の区分',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $warehouse = $this->route('warehouse');

        return [
            'code' => [
                'required',
                'string',
                'max:20',
                Rule::unique('warehouses', 'code')
                    ->where('company_id', Auth::user()->company_id)
                    ->ignore($warehouse),
            ],
            'name' => ['required', 'string', 'max:100'],
            // 画面のセレクトボックスと同じ条件で検証する。selectable()に現在値を渡すことで、
            // 既に紐づいている拠点が無効化されている場合もその拠点だけは許容される。
            'office_id' => ['nullable', Rule::in(Office::selectable($warehouse?->office_id)->pluck('id')->all())],
            // 画面が送るのは「無効にする」チェックボックス（is_inactive）。
            'is_inactive' => ['boolean'],
            // 1:通常 / 2:不良品（004a design.html S6）。
            'warehouse_type' => ['required', 'integer', Rule::in(WarehouseType::values())],
        ];
    }

    /**
     * 在庫の記録がある倉庫は区分を変えられない（004a design.html S6）。通常の在庫と不良品の在庫が混ざるため。
     */
    public function after(): array
    {
        return [
            // 伝票から参照されている倉庫のコード変更を拒否する（004a design.html S9。商品・得意先と同じ考え方）。
            function (Validator $validator): void {
                $record = $this->route('warehouse');

                if (! $record instanceof Warehouse || $validator->errors()->has('code')) {
                    return;
                }

                if ((string) $this->input('code') !== (string) $record->code && $record->isReferencedByDocuments()) {
                    $validator->errors()->add('code', '伝票（入庫・在庫調整・移動・棚卸・受注・出荷・返品）から参照されているため、倉庫コードは変更できません。');
                }
            },
            function (Validator $validator): void {
                $record = $this->route('warehouse');

                if (! $record instanceof Warehouse || $validator->errors()->has('warehouse_type')) {
                    return;
                }

                if ((int) $this->input('warehouse_type') !== $record->warehouse_type?->value && $record->hasInventoryRecords()) {
                    $validator->errors()->add('warehouse_type', '在庫の記録がある倉庫は、区分を変更できません。');
                }
            },
        ];
    }
}
