<?php

namespace App\Enums;

/**
 * 在庫の増減区分（inventory_transactions.transaction_type）。
 *
 * 002ではこの履歴を参照するだけで、レコードを作る処理は実装しない。
 * 実際に在庫数量を動かすのは004（出荷・在庫引当）の担当。
 */
enum InventoryTransactionType: int
{
    case Receipt = 1;
    case Issue = 2;
    case Allocate = 3;
    case Release = 4;

    public function label(): string
    {
        return match ($this) {
            self::Receipt => '入庫',
            self::Issue => '出庫',
            self::Allocate => '引当',
            self::Release => '引当解除',
        };
    }
}
