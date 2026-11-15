<?php

namespace App\Models;

use App\Models\Concerns\HasHistoryLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * 得意先の納品先。1得意先に対して複数持てる。
 *
 * このテーブルはcompany_id列を持たないためBelongsToCompanyを適用できない。
 * スコープは「必ず親の得意先を経由して取得する」ことで担保しており、ルートも得意先配下に
 * ネストしてscopeBindings()を使う（spec S2）。このモデルを直接クエリしないこと。
 *
 * is_active列も持たない。無効化は削除（deleted_at）で表現する（issues D6）。
 */
class CustomerDeliveryAddress extends Model
{
    use HasHistoryLog, SoftDeletes;

    // customer_id・is_defaultは意図的にfillableへ含めない。
    protected $fillable = [
        'name',
        'address',
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    protected function historyTable(): string
    {
        return 'h_customer_delivery_addresses';
    }

    protected function historyForeignKey(): array
    {
        return ['customer_delivery_address_id' => $this->getKey()];
    }

    protected function historySnapshot(): array
    {
        return [
            'customer_id' => $this->customer_id,
            'name' => $this->name,
            'address' => $this->address,
            'is_default' => $this->is_default,
        ];
    }
}
