<?php

namespace App\Http\Requests\AllocationBatch;

use App\Enums\PermissionCode;
use App\Models\Warehouse;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * 一括引当の実行（004b design_allocation_batch.html「実行の条件」）。
 *
 * 納期（この日まで）は空可。倉庫は空＝すべて、入れたら自社の通常の倉庫（無効も含む）。
 */
class RunAllocationBatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(PermissionCode::AllocationBatch->value);
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'delivery_date_to' => '納期（この日まで）',
            'warehouse_id' => '倉庫',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'delivery_date_to' => ['nullable', 'date'],
            'warehouse_id' => ['nullable', 'integer', Rule::in(Warehouse::query()->shippable()->pluck('id')->all())],
        ];
    }
}
