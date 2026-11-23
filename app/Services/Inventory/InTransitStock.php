<?php

namespace App\Services\Inventory;

use App\Enums\InventoryTransferStatus;
use App\Models\Inventory;
use App\Support\Decimal;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * 移動中（入荷待ち）の数（004a design_transfer.html「テーブルと保存するカラム」の注記・design_inventory.html）。
 *
 * 状態が「移動中」の移動の明細を「移動先・商品・ロット」で合計して求める。在庫の行の列には持たない（D8）。
 * 有効在庫には含めない。在庫一覧・在庫詳細・ロットの画面が同じ集計を使うため、ここに置く。
 *
 * 移動の明細は company_id を持たないが、移動先の倉庫（在庫の行の倉庫・自社の倉庫）で絞るため他社の行は混ざらない。
 */
class InTransitStock
{
    /**
     * 渡した在庫の行ごとの移動中の数（在庫ID => 小数2桁の文字列）。1回の集計で取る（行ごとに問い合わせない）。
     *
     * @param  iterable<int, Inventory>  $inventories
     * @return array<int, string>
     */
    public static function quantitiesFor(iterable $inventories): array
    {
        $inventories = collect($inventories);

        if ($inventories->isEmpty()) {
            return [];
        }

        $sums = self::inTransitDetails()
            ->whereIn('t.to_warehouse_id', $inventories->pluck('warehouse_id')->unique()->values()->all())
            ->whereIn('d.product_id', $inventories->pluck('product_id')->unique()->values()->all())
            ->groupBy('t.to_warehouse_id', 'd.product_id', 'd.lot_id')
            ->selectRaw('t.to_warehouse_id as warehouse_id, d.product_id, d.lot_id, SUM(d.quantity) as quantity')
            ->get()
            ->keyBy(fn ($row) => StockLine::keyOf((int) $row->warehouse_id, (int) $row->product_id, $row->lot_id === null ? null : (int) $row->lot_id));

        $quantities = [];

        foreach ($inventories as $inventory) {
            $row = $sums->get(StockLine::keyOf($inventory->warehouse_id, $inventory->product_id, $inventory->lot_id));
            $quantities[$inventory->getKey()] = Decimal::fromAggregate($row?->quantity);
        }

        return $quantities;
    }

    /**
     * 在庫の行のクエリに「移動中の数がある」の条件を足す（在庫一覧の「在庫0を表示しない」で使う）。
     */
    public static function whereInventoryHasInTransit(Builder $inventories, string $boolean = 'and'): Builder
    {
        return $inventories->whereExists(function (QueryBuilder $query) {
            self::applyInTransit($query)
                ->selectRaw('1')
                ->whereColumn('t.to_warehouse_id', 'inventories.warehouse_id')
                ->whereColumn('d.product_id', 'inventories.product_id')
                // 生成列 lot_key（ロット無しは0）と同じ形にそろえて比べる。
                ->whereRaw('COALESCE(d.lot_id, 0) = inventories.lot_key');
        }, $boolean);
    }

    /**
     * ロットのクエリに「移動中のロット」の条件を足す（ロット一覧の「在庫のあるロットだけ」で使う）。
     */
    public static function whereLotHasInTransit(Builder $lots, string $boolean = 'and'): Builder
    {
        return $lots->whereExists(function (QueryBuilder $query) {
            self::applyInTransit($query)
                ->selectRaw('1')
                ->whereColumn('d.lot_id', 'lots.id');
        }, $boolean);
    }

    private static function inTransitDetails(): QueryBuilder
    {
        return self::applyInTransit(DB::query());
    }

    private static function applyInTransit(QueryBuilder $query): QueryBuilder
    {
        return $query->from('inventory_transfer_details as d')
            ->join('inventory_transfers as t', 't.id', '=', 'd.inventory_transfer_id')
            ->where('t.status', InventoryTransferStatus::InTransit->value);
    }
}
