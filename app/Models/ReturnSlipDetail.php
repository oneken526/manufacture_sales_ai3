<?php

namespace App\Models;

use App\Enums\ReturnCondition;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 返品明細（テーブル return_details。004b design.html S9）。出荷明細ごとに、良品・不良品と入れた倉庫・数を持つ。
 *
 * ロットは出荷明細の在庫の行から決まる（元のロットへ戻す）。
 * company_id を持たないため、必ず返品（ReturnSlip::details()）を経由して取得する。
 */
class ReturnSlipDetail extends Model
{
    protected $table = 'return_details';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'line_no' => 'integer',
            'condition' => ReturnCondition::class,
            'quantity' => 'decimal:2',
        ];
    }

    public function returnSlip(): BelongsTo
    {
        return $this->belongsTo(ReturnSlip::class, 'return_id');
    }

    public function shipmentDetail(): BelongsTo
    {
        return $this->belongsTo(ShipmentDetail::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class)->withTrashed();
    }
}
