<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * 在庫の行。ロット管理しない商品は「商品×倉庫」、する商品は「商品×倉庫×ロット」で1行（004a design.html S4）。
 *
 * 一意は生成列 lot_key（IFNULL(lot_id, 0)）を含む UNIQUE(product_id, warehouse_id, lot_key) で守る（D14）。
 * 行は在庫を動かすサービス（App\Services\Inventory\StockMovementService）が自動で作り、数が0になっても
 * 消さない（D12）。deleted_at の列は残すが 004a 以降は削除の操作を持たず、002 で削除された行は
 * 同じ組み合わせを動かすときにサービスが生き返らせる。
 *
 * 数（actual_quantity / allocated_quantity）を書いてよいのはサービスだけ（S2。シーダーと開発データの
 * 直しのスクリプトを除く）。このモデルに数を書き換えるセッター・メソッドを作らないこと。
 *
 * h_inventories は作らない。数の増減の履歴は inventory_transactions が担う（000 S6）。
 */
class Inventory extends Model
{
    use BelongsToCompany, SoftDeletes;

    // 数は画面から入力させず、行の作成もサービスが1項目ずつ明示代入するため空のままにする。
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
     * float を経由すると桁の大きい数で誤差が入るため、decimal:2 の文字列のまま BCMath で引く（S2）。
     */
    protected function availableQuantity(): Attribute
    {
        return Attribute::get(
            fn (): string => bcsub((string) $this->actual_quantity, (string) $this->allocated_quantity, 2)
        );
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
     * ロット。ロット管理しない商品の行は NULL。
     */
    public function lot(): BelongsTo
    {
        return $this->belongsTo(Lot::class);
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
