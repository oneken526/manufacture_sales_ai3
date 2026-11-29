<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 引当の行（004b design.html S5 / D15）。「受注明細×在庫の行」ごとに、今押さえている数（quantity）と、
 * そのうち出荷指示を出した数（instructed_quantity）を持つ。quantity が0になったら行を消す。
 *
 * 行を作る・数を変える・消すのは 004b の引当・出荷のサービス（App\Services\Fulfillment）だけ。受注明細の引当数・
 * 在庫の行の引当残数と同じトランザクションで合わせる（どれか1つだけを動かす経路を作らない）。
 *
 * company_id を持たないため、必ず受注明細（＝受注）を経由して取得する（横断注意）。
 */
class InventoryAllocation extends Model
{
    // すべてサービスが1項目ずつ明示代入する。
    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:2',
            'instructed_quantity' => 'decimal:2',
            'allocated_at' => 'datetime',
        ];
    }

    /**
     * 指示していない分（＝引当解除・出荷指示に使える分）＝ quantity − instructed_quantity。
     */
    protected function uninstructedQuantity(): Attribute
    {
        return Attribute::get(
            fn (): string => bcsub((string) $this->quantity, (string) $this->instructed_quantity, 2)
        );
    }

    /**
     * 「受注明細×在庫の行」の引当の行（UNIQUE。無ければ null）。出荷指示の取り消し・出荷確定・確定の取り消し・引当で使う。
     * company_id を持たないため、呼び出し側は自社の受注明細・出荷明細から ID を渡すこと。
     */
    public static function findFor(int $orderDetailId, int $inventoryId): ?self
    {
        return self::query()
            ->where('order_detail_id', $orderDetailId)
            ->where('inventory_id', $inventoryId)
            ->first();
    }

    public function orderDetail(): BelongsTo
    {
        return $this->belongsTo(OrderDetail::class);
    }

    public function inventory(): BelongsTo
    {
        return $this->belongsTo(Inventory::class);
    }
}
