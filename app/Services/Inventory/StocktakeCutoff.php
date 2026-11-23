<?php

namespace App\Services\Inventory;

use App\Models\Stocktake;
use App\Models\Warehouse;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * 最後に確定した棚卸による、伝票の日付と取り消しの決まり（004a design.html S7）。
 *
 * - 伝票の日付は、その倉庫で最後に確定した棚卸の棚卸日以降でなければならない（棚卸で数を確かめた日より前の
 *   動きを後から足すと、棚卸の結果が崩れるため）。棚卸日と同じ日付は登録できる。
 * - その倉庫で最後に確定した棚卸を開始する前に登録した伝票は取り消せない（その伝票の動きは棚卸で数えた数に
 *   含まれているため）。
 *
 * 入庫・在庫調整・移動・棚卸の4伝票が使うため、FormRequest（日付）とコントローラー（取り消し）から呼べる形で
 * ここに置く。棚卸中の停止（S8）は在庫を動かすサービスが確かめるため、ここでは扱わない。
 */
class StocktakeCutoff
{
    /**
     * 伝票の日付が決まりに反するときのエラーの文。反しなければ null。
     */
    public static function dateError(Warehouse $warehouse, CarbonInterface|string $date): ?string
    {
        $stocktake = Stocktake::latestConfirmedFor($warehouse);

        if ($stocktake === null) {
            return null;
        }

        $documentDate = CarbonImmutable::parse($date)->format('Y-m-d');
        $stocktakeDate = $stocktake->stocktake_date->format('Y-m-d');

        if ($documentDate >= $stocktakeDate) {
            return null;
        }

        return sprintf(
            '%sは %s の棚卸を確定しているため、それより前の日付では登録できません。',
            $warehouse->name,
            $stocktakeDate
        );
    }

    /**
     * 伝票を取り消せないときのエラーの文（最後に確定した棚卸を開始する前に登録した伝票）。取り消せれば null。
     *
     * $registeredAt は伝票を登録した日時（created_at）。棚卸の開始の日時は棚卸の created_at。
     */
    public static function cancelError(Warehouse $warehouse, CarbonInterface $registeredAt): ?string
    {
        $stocktake = Stocktake::latestConfirmedFor($warehouse);

        if ($stocktake === null || $registeredAt->greaterThanOrEqualTo($stocktake->created_at)) {
            return null;
        }

        return sprintf(
            'この伝票は %s の棚卸（%s）より前に登録したため取り消せません。数が違う場合は在庫調整で直してください。',
            $warehouse->name,
            $stocktake->stocktake_no
        );
    }
}
