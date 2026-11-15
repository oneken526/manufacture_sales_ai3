<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * 在庫。「商品×倉庫」の組み合わせごとに1件だけ存在する。
 *
 * 002ではこのレコードの作成・参照・削除までを扱い、数量（actual_quantity / allocated_quantity）を
 * 動かす処理は実装しない。入庫・出庫・引当・引当解除・棚卸調整はすべて004の担当。
 * そのため002では000のS4が定める悲観ロック（SELECT ... FOR UPDATE）も不要。
 *
 * h_inventoriesは作らない。数量の増減履歴はinventory_transactionsが担う（000のS6）。
 * is_active列も持たない。無効化は商品・倉庫側で行う。
 */
class Inventory extends Model
{
    use BelongsToCompany, SoftDeletes;

    // すべてコントローラーで明示代入するため空のままにする（数量は画面から入力させない）。
    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'actual_quantity' => 'decimal:2',
            'allocated_quantity' => 'decimal:2',
        ];
    }

    /**
     * 有効在庫数（販売可能数）＝ 実在庫数 − 引当残数。
     *
     * 引当済みの数量は実在庫としては存在するが新たな受注には使えないため、
     * 画面表示や受注可否の判定ではこちらを見る。列としては保持せず都度計算する。
     */
    protected function availableQuantity(): Attribute
    {
        return Attribute::get(
            fn (): float => (float) $this->actual_quantity - (float) $this->allocated_quantity
        );
    }

    /**
     * 数量がすべて0か。削除してよいかの判定に使う。
     */
    public function isEmpty(): bool
    {
        return (float) $this->actual_quantity === 0.0 && (float) $this->allocated_quantity === 0.0;
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * 入出庫履歴。inventory_transactionsはcompany_id列を持たないため、
     * 必ずこの関連（＝在庫レコード）を経由して取得すること。
     */
    public function transactions(): HasMany
    {
        return $this->hasMany(InventoryTransaction::class);
    }
}
