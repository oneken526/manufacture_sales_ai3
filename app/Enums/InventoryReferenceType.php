<?php

namespace App\Enums;

/**
 * 在庫の増減がどの伝票から発生したか（inventory_transactions.reference_type）。
 *
 * reference_type と reference_id の組で起因となった伝票を追跡する。
 * 002では参照のみ。値を記録するのは004（出荷・在庫引当）以降。
 */
enum InventoryReferenceType: int
{
    case Order = 1;
    case Shipment = 2;
    case Adjustment = 3;

    public function label(): string
    {
        return match ($this) {
            self::Order => '受注',
            self::Shipment => '出荷',
            self::Adjustment => '棚卸調整',
        };
    }
}
