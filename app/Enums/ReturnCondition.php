<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * 返品の明細の良品・不良品（return_details.condition。004b design.html S9）。
 *
 * 良品は通常の倉庫、不良品は不良品の倉庫へ入れる（倉庫の区分が合わなければ拒否する）。
 * 不良品の倉庫の在庫は引当の対象にならない（004a D10）。
 */
enum ReturnCondition: int
{
    use HasOptions;

    case Good = 1;
    case Defective = 2;

    public function label(): string
    {
        return match ($this) {
            self::Good => '良品',
            self::Defective => '不良品',
        };
    }

    /**
     * 入れる倉庫に求める区分。
     */
    public function warehouseType(): WarehouseType
    {
        return match ($this) {
            self::Good => WarehouseType::Normal,
            self::Defective => WarehouseType::Defective,
        };
    }
}
