<?php

namespace App\Http\Requests\Stocktake;

use App\Enums\PermissionCode;
use App\Models\Stocktake;
use App\Models\Warehouse;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * 棚卸の開始（004a design_stocktake.html「棚卸の開始」）。棚卸日は送らせず、サーバーが当日を入れる。
 *
 * 「実施中の棚卸は倉庫ごとに1つ」は、ここで先に確かめて入力エラーにし、保存のときに倉庫の行をロックしてから改めて確かめる。
 */
class StoreStocktakeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(PermissionCode::InventoryUpdate->value);
    }

    protected function prepareForValidation(): void
    {
        if ($this->input('note') === '') {
            $this->merge(['note' => null]);
        }
    }

    /**
     * 選べる倉庫：自社の有効な倉庫（通常・不良品の両方）。
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Warehouse>
     */
    public static function selectableWarehouses()
    {
        return Warehouse::query()->where('is_active', true)->orderBy('code')->get();
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['warehouse_id' => '倉庫', 'note' => '備考'];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'warehouse_id' => ['required', 'integer', Rule::in(self::selectableWarehouses()->pluck('id')->all())],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('warehouse_id')) {
                    return;
                }

                $inProgress = Stocktake::query()->where('warehouse_id', $this->input('warehouse_id'))->inProgress()->first();

                if ($inProgress !== null) {
                    $validator->errors()->add('warehouse_id', sprintf('この倉庫は棚卸中です（%s）。', $inProgress->stocktake_no));
                }
            },
        ];
    }
}
