<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * 実地棚卸の状態（stocktakes.status。004a design_stocktake.html「棚卸の流れ」）。
 *
 * 実施中のあいだは、その倉庫の実物が動く操作が止まる（design.html S8）。
 */
enum StocktakeStatus: int
{
    use HasOptions;

    case InProgress = 1;
    case Confirmed = 2;
    case Cancelled = 3;

    public function label(): string
    {
        return match ($this) {
            self::InProgress => '実施中',
            self::Confirmed => '確定済',
            self::Cancelled => '取りやめ',
        };
    }
}
