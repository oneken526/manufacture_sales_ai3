<?php

namespace App\Http\Requests\InventoryTransfer;

use App\Enums\PermissionCode;
use App\Http\Requests\Concerns\ValidatesStockDetails;
use App\Models\Product;
use App\Models\Warehouse;
use App\Services\Inventory\StocktakeCutoff;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * 移動の出庫（登録）（004a design_transfer.html「移動の出庫（登録）」）。
 *
 * 明細の共通の規則は ValidatesStockDetails（ロットは既存のロットの選択）。移動元の有効在庫まで出せるかは、
 * 保存のときに在庫を動かすサービスがロックしたあとの値で確かめる。
 */
class StoreInventoryTransferRequest extends FormRequest
{
    use ValidatesStockDetails;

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
     * 選べる倉庫：自社の有効な倉庫（通常・不良品の両方。通常→不良品、不良品→通常のどちらも移せる。design.html S6）。
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Warehouse>
     */
    public static function selectableWarehouses()
    {
        return Warehouse::query()->where('is_active', true)->orderBy('code')->get();
    }

    /**
     * 選べる商品：自社の商品（無効な商品も可。片付けるため。design.html S7）。
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Product>
     */
    public static function selectableProducts()
    {
        return Product::query()->orderBy('code')->get();
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return array_merge([
            'transfer_date' => '出庫日',
            'from_warehouse_id' => '移動元',
            'to_warehouse_id' => '移動先',
            'note' => '備考',
            'details.*.lot_id' => 'ロット',
        ], $this->stockDetailAttributes());
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return array_merge([
            'transfer_date.before_or_equal' => '出庫日は今日以前の日付にしてください。',
            'to_warehouse_id.different' => '移動元と移動先に同じ倉庫は選べません。',
        ], $this->stockDetailMessages());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $warehouseIds = self::selectableWarehouses()->pluck('id')->all();

        return array_merge([
            'transfer_date' => ['required', 'date', 'before_or_equal:today'],
            'from_warehouse_id' => ['required', 'integer', Rule::in($warehouseIds)],
            'to_warehouse_id' => ['required', 'integer', Rule::in($warehouseIds), 'different:from_warehouse_id'],
            'note' => ['nullable', 'string', 'max:500'],
            'details.*.lot_id' => ['nullable', 'integer'],
        ], $this->stockDetailRules(self::selectableProducts()->pluck('id')->all()));
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $this->validateStockDetailRows($validator, fn (array $row, Product $product) => self::selectedLotKey($row, $product));
                $this->validateSelectedLots($validator);

                // 出庫日は、移動元で最後に確定した棚卸の棚卸日以降（design.html S7）。
                if (! $validator->errors()->hasAny(['transfer_date', 'from_warehouse_id'])) {
                    $warehouse = Warehouse::query()->find($this->input('from_warehouse_id'));
                    $error = $warehouse === null ? null : StocktakeCutoff::dateError($warehouse, (string) $this->input('transfer_date'));

                    if ($error !== null) {
                        $validator->errors()->add('transfer_date', $error);
                    }
                }
            },
        ];
    }
}
