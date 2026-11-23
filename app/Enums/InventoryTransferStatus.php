<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * 倉庫間移動の状態（inventory_transfers.status。004a design_transfer.html「移動の流れ」）。
 *
 * 1:移動中 → 2:着荷済。移動中のうちだけ 3:取消済 にできる。着荷確定は取り消せない。
 */
enum InventoryTransferStatus: int
{
    use HasOptions;

    case InTransit = 1;
    case Arrived = 2;
    case Cancelled = 3;

    public function label(): string
    {
        return match ($this) {
            self::InTransit => '移動中',
            self::Arrived => '着荷済',
            self::Cancelled => '取消済',
        };
    }
}
