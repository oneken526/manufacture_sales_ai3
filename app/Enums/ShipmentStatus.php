<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * 出荷の状態（shipments.status。004b design.html S7 / D6）。
 *
 * 出荷指示済のあいだは在庫が動かず、引当の行の指示数だけが動く。出荷済になると実在庫・引当残数が減る。
 * 確定前の出荷指示を取り消すと論理削除（状態は出荷指示済のまま）。出荷確定の取り消しで出荷指示済に戻る。
 */
enum ShipmentStatus: int
{
    use HasOptions;

    case Instructed = 1;
    case Shipped = 2;

    public function label(): string
    {
        return match ($this) {
            self::Instructed => '出荷指示済',
            self::Shipped => '出荷済',
        };
    }
}
