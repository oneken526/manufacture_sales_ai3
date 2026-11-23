<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * 入庫・在庫調整の状態（inventory_receipts.status / inventory_adjustments.status。004a design.html S7）。
 *
 * どちらも登録した時点で在庫が動く1段階の伝票で、直すときは取り消して登録し直す。
 * 状態の意味が同じため、2つの伝票で共用する。
 */
enum InventoryDocumentStatus: int
{
    use HasOptions;

    case Registered = 1;
    case Cancelled = 2;

    public function label(): string
    {
        return match ($this) {
            self::Registered => '登録済',
            self::Cancelled => '取消済',
        };
    }
}
