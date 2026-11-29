<?php

namespace App\Services\Inventory;

use App\Enums\InventoryReferenceType;
use App\Enums\InventoryTransactionType;

/**
 * 在庫を動かすサービスの入口ごとの決まり（004a design.html S2・S3・S8）。
 *
 * 入口ごとに「履歴の区分」「関連元」「動かせる向き」「棚卸中に止めるか」「有効在庫を確かめるか」を
 * この1か所の表で決め、中の処理（倉庫の確認・行の用意・ロック・履歴）は StockMovementService で共通にする。
 * 004b で引当・引当解除・出荷確定・返品入庫を足した（区分 2〜4・9、関連元 1・2・7。004b design.html S6）。
 * 出荷確定（Ship）だけは1つの在庫の行に「出庫（区分2）」と「引当解除（区分4）」の2行を書く入口で、
 * transactionType() は使わず、StockMovementService::ship() が2つの区分を書く（D12）。
 */
enum StockMovementKind
{
    case Receipt;
    case Adjustment;
    case TransferOut;
    case TransferIn;
    case Stocktake;
    case Allocate;
    case Release;
    case Ship;
    case ReturnReceipt;

    public function transactionType(): InventoryTransactionType
    {
        return match ($this) {
            self::Receipt => InventoryTransactionType::Receipt,
            self::Adjustment => InventoryTransactionType::Adjustment,
            self::TransferOut => InventoryTransactionType::TransferOut,
            self::TransferIn => InventoryTransactionType::TransferIn,
            self::Stocktake => InventoryTransactionType::Stocktake,
            self::Allocate => InventoryTransactionType::Allocate,
            self::Release => InventoryTransactionType::Release,
            // 出荷確定は出庫と引当解除の2行（ship() が両方を書く）。表の上では実在庫を動かす出庫を代表にする。
            self::Ship => InventoryTransactionType::Issue,
            self::ReturnReceipt => InventoryTransactionType::ReturnReceipt,
        };
    }

    public function referenceType(): InventoryReferenceType
    {
        return match ($this) {
            self::Receipt => InventoryReferenceType::Receipt,
            self::Adjustment => InventoryReferenceType::Adjustment,
            self::TransferOut, self::TransferIn => InventoryReferenceType::Transfer,
            self::Stocktake => InventoryReferenceType::Stocktake,
            self::Allocate, self::Release => InventoryReferenceType::Order,
            self::Ship => InventoryReferenceType::Shipment,
            self::ReturnReceipt => InventoryReferenceType::SalesReturn,
        };
    }

    /**
     * 渡せる数の向き。1＝増やすだけ、-1＝減らすだけ、0＝どちらも。
     */
    public function allowedSign(): int
    {
        return match ($this) {
            self::Receipt, self::TransferIn, self::Allocate, self::ReturnReceipt => 1,
            self::TransferOut, self::Release, self::Ship => -1,
            self::Adjustment, self::Stocktake => 0,
        };
    }

    /**
     * 棚卸中の倉庫で止めるか（S8）。棚卸の確定は、その棚卸自身が「実施中」のため止めない。
     * 引当・引当解除は実物を動かさないため止めない（004b design.html S4・S6）。
     */
    public function stopsDuringStocktake(): bool
    {
        return ! in_array($this, [self::Stocktake, self::Allocate, self::Release], true);
    }

    /**
     * 減らしたあとの有効在庫が0以上かを確かめるか（S2 の4番目）。棚卸の確定は数えた数をそのまま正とする（S8）。
     * 引当解除・出荷確定は有効在庫が減らない（解除は増え、出荷確定は変わらない）ため、確かめても止まらない。
     * この2つは代わりに「引当残数・実在庫がマイナスにならない」をサービスが確かめる（004b design.html S6。全入口に共通）。
     */
    public function checksAvailability(): bool
    {
        return $this !== self::Stocktake;
    }

    /**
     * 更新したあとの実在庫・引当残数がマイナスにならないことを確かめるか（004b design.html S6）。
     * 棚卸の確定は数えた数をそのまま正とするため確かめない（004a S8）。ほかの入口と取り消しは確かめる。
     */
    public function checksNegative(): bool
    {
        return $this !== self::Stocktake;
    }
}
