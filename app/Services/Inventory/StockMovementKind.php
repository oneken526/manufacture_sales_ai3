<?php

namespace App\Services\Inventory;

use App\Enums\InventoryReferenceType;
use App\Enums\InventoryTransactionType;

/**
 * 在庫を動かすサービスの入口ごとの決まり（004a design.html S2・S3・S8）。
 *
 * 入口ごとに「履歴の区分」「関連元」「動かせる向き」「棚卸中に止めるか」「有効在庫を確かめるか」を
 * この1か所の表で決め、中の処理（倉庫の確認・行の用意・ロック・履歴）は StockMovementService で共通にする。
 * 004b は引当・引当解除・出庫・返品入庫をここへ足す（区分 2〜4・9、関連元 1・2・7）。
 */
enum StockMovementKind
{
    case Receipt;
    case Adjustment;
    case TransferOut;
    case TransferIn;
    case Stocktake;

    public function transactionType(): InventoryTransactionType
    {
        return match ($this) {
            self::Receipt => InventoryTransactionType::Receipt,
            self::Adjustment => InventoryTransactionType::Adjustment,
            self::TransferOut => InventoryTransactionType::TransferOut,
            self::TransferIn => InventoryTransactionType::TransferIn,
            self::Stocktake => InventoryTransactionType::Stocktake,
        };
    }

    public function referenceType(): InventoryReferenceType
    {
        return match ($this) {
            self::Receipt => InventoryReferenceType::Receipt,
            self::Adjustment => InventoryReferenceType::Adjustment,
            self::TransferOut, self::TransferIn => InventoryReferenceType::Transfer,
            self::Stocktake => InventoryReferenceType::Stocktake,
        };
    }

    /**
     * 渡せる数の向き。1＝増やすだけ、-1＝減らすだけ、0＝どちらも。
     */
    public function allowedSign(): int
    {
        return match ($this) {
            self::Receipt, self::TransferIn => 1,
            self::TransferOut => -1,
            self::Adjustment, self::Stocktake => 0,
        };
    }

    /**
     * 棚卸中の倉庫で止めるか（S8）。棚卸の確定は、その棚卸自身が「実施中」のため止めない。
     */
    public function stopsDuringStocktake(): bool
    {
        return $this !== self::Stocktake;
    }

    /**
     * 減らしたあとの有効在庫が0以上かを確かめるか（S2 の4番目）。棚卸の確定は数えた数をそのまま正とする（S8）。
     */
    public function checksAvailability(): bool
    {
        return $this !== self::Stocktake;
    }
}
