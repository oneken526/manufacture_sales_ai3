<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * 在庫の履歴の区分（inventory_transactions.transaction_type。004a design.html S3）。
 *
 * 数量は符号付きで保存する（D13）。実在庫は区分1・2・5〜9の合計、引当残数は区分3・4の合計で
 * 再現できる。取り消しは同じ区分の逆向きの行（reversal_of_id 付き）で表し、取り消し専用の区分は作らない。
 *
 * 2〜4・9 は 004b（出荷・引当・返品）が使う。値と意味を変えないこと（004a 横断注意）。
 */
enum InventoryTransactionType: int
{
    use HasOptions;

    case Receipt = 1;
    case Issue = 2;
    case Allocate = 3;
    case Release = 4;
    case Adjustment = 5;
    case TransferOut = 6;
    case TransferIn = 7;
    case Stocktake = 8;
    case ReturnReceipt = 9;

    public function label(): string
    {
        return match ($this) {
            self::Receipt => '入庫',
            self::Issue => '出庫',
            self::Allocate => '引当',
            self::Release => '引当解除',
            self::Adjustment => '在庫調整',
            self::TransferOut => '移動出庫',
            self::TransferIn => '移動入庫',
            self::Stocktake => '棚卸調整',
            self::ReturnReceipt => '返品入庫',
        };
    }

    /**
     * 引当残数（allocated_quantity）を動かす区分か。false なら実在庫（actual_quantity）を動かす。
     *
     * 在庫を動かすサービスがどちらの列を増減するかと、在庫詳細の「（引当）」の添え書きがこれを使う。
     * 出荷確定（区分2）で引当残数も同時に減らす表し方は 004b で決める（design.html S3）。
     */
    public function affectsAllocated(): bool
    {
        return match ($this) {
            self::Allocate, self::Release => true,
            default => false,
        };
    }
}
