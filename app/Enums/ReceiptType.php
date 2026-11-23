<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * 入庫の区分（inventory_receipts.receipt_type。004a design_receipt.html）。
 *
 * 仕入れ先・発注は持たない（D6）。外の仕入システムで買った物が届いたときは仕入入庫、
 * それ以外（見本の受け入れなど）はその他にする。
 */
enum ReceiptType: int
{
    use HasOptions;

    case Purchase = 1;
    case Other = 2;

    public function label(): string
    {
        return match ($this) {
            self::Purchase => '仕入入庫',
            self::Other => 'その他',
        };
    }
}
