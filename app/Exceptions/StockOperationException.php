<?php

namespace App\Exceptions;

use App\Enums\InventoryReferenceType;
use App\Models\Inventory;
use App\Models\Stocktake;
use App\Support\Decimal;
use RuntimeException;

/**
 * 在庫を動かすサービスが返す業務エラー（004a design.html S2・S7・S8）。
 *
 * 在庫不足・棚卸中・取り消すと有効在庫がマイナスになる、のように利用者の操作で起きる拒否を表す。
 * サービスはトランザクションを開かないため、この例外が呼び出し側のトランザクションを巻き戻す。
 * コントローラーは捕らえて、「何も登録していません」と分かる文面でリダイレクト＋with('error', ...) にする
 * （入力フォームなら入力値を保ったまま戻す）。DB の接続断などのシステムエラーはこの例外にしない。
 */
class StockOperationException extends RuntimeException
{
    /** 減らしたあとの有効在庫がマイナスになる（S2）。 */
    public const INSUFFICIENT_STOCK = 'insufficient_stock';

    /** 動かす倉庫に実施中の棚卸がある（S8）。 */
    public const STOCKTAKE_IN_PROGRESS = 'stocktake_in_progress';

    /** 取り消すと有効在庫がマイナスになる（S7）。 */
    public const CANCEL_WOULD_GO_NEGATIVE = 'cancel_would_go_negative';

    /** 伝票番号・ロット番号の採番が他の登録と重複し、やり直しても解消しなかった（003 S2 と同じ考え方）。 */
    public const REGISTRATION_CONFLICT = 'registration_conflict';

    /** 減らしたあとの実在庫がマイナスになる（004b の出荷確定。design.html S6）。 */
    public const ACTUAL_WOULD_GO_NEGATIVE = 'actual_would_go_negative';

    /** 減らしたあとの引当残数がマイナスになる（004b の引当解除・出荷確定。design.html S6）。 */
    public const ALLOCATED_WOULD_GO_NEGATIVE = 'allocated_would_go_negative';

    private function __construct(
        string $message,
        public readonly string $reason,
        public readonly ?Inventory $inventory = null,
        public readonly ?Stocktake $stocktake = null,
    ) {
        parent::__construct($message);
    }

    /**
     * 「{商品名}（{ロット番号}）の在庫が足りません。有効在庫 {n}、必要 {m}」（S2）。
     */
    public static function insufficientStock(Inventory $inventory, string $available, string $required): self
    {
        return new self(
            sprintf(
                '%sの在庫が足りません。有効在庫 %s、必要 %s',
                self::stockLabel($inventory),
                Decimal::formatQuantity($available),
                Decimal::formatQuantity($required)
            ),
            self::INSUFFICIENT_STOCK,
            inventory: $inventory,
        );
    }

    /**
     * 「{商品}（{ロット}）の実在庫が足りません。実在庫 n、出荷 m」（004b design.html S6）。
     */
    public static function actualWouldGoNegative(Inventory $inventory, string $actual, string $decrease): self
    {
        return new self(
            sprintf(
                '%sの実在庫が足りません。実在庫 %s、出荷 %s',
                self::stockLabel($inventory),
                Decimal::formatQuantity($actual),
                Decimal::formatQuantity($decrease)
            ),
            self::ACTUAL_WOULD_GO_NEGATIVE,
            inventory: $inventory,
        );
    }

    /**
     * 「{商品}（{ロット}）の引当残数が足りません。引当残数 n、解除 m」（004b design.html S6）。
     * 引当の行と在庫の行の引当残数がずれていると起きる（通常の操作では起きない）。
     */
    public static function allocatedWouldGoNegative(Inventory $inventory, string $allocated, string $decrease): self
    {
        return new self(
            sprintf(
                '%sの引当残数が足りません。引当残数 %s、解除 %s',
                self::stockLabel($inventory),
                Decimal::formatQuantity($allocated),
                Decimal::formatQuantity($decrease)
            ),
            self::ALLOCATED_WOULD_GO_NEGATIVE,
            inventory: $inventory,
        );
    }

    /**
     * 「この倉庫は棚卸中のため、在庫を動かせません。（棚卸番号 ST…）」（S2・S8）。
     */
    public static function stocktakeInProgress(Stocktake $stocktake): self
    {
        return new self(
            sprintf('この倉庫は棚卸中のため、在庫を動かせません。（棚卸番号 %s）', $stocktake->stocktake_no),
            self::STOCKTAKE_IN_PROGRESS,
            stocktake: $stocktake,
        );
    }

    /**
     * 「この入庫を取り消すと、{商品名} の有効在庫がマイナスになるため取り消せません。」（S7）。
     * 「入庫」の部分は関連元の伝票（在庫調整・移動）に合わせる。
     */
    public static function cancelWouldGoNegative(InventoryReferenceType $referenceType, Inventory $inventory): self
    {
        return new self(
            sprintf(
                'この%sを取り消すと、%s の有効在庫がマイナスになるため取り消せません。',
                $referenceType->label(),
                self::stockLabel($inventory)
            ),
            self::CANCEL_WOULD_GO_NEGATIVE,
            inventory: $inventory,
        );
    }

    /**
     * 棚卸の開始で、その倉庫にすでに実施中の棚卸がある「この倉庫は棚卸中です（ST…）。」（design_stocktake.html「棚卸の開始」）。
     */
    public static function stocktakeAlreadyStarted(Stocktake $stocktake): self
    {
        return new self(
            sprintf('この倉庫は棚卸中です（%s）。', $stocktake->stocktake_no),
            self::STOCKTAKE_IN_PROGRESS,
            stocktake: $stocktake,
        );
    }

    /**
     * 採番の重複で登録できなかった（もう一度操作すれば新しいトランザクションで採番されて成功する）。
     */
    public static function registrationConflict(string $message): self
    {
        return new self($message, self::REGISTRATION_CONFLICT);
    }

    /**
     * メッセージに出す在庫の名前。ロット付きの行は「商品名（ロット番号）」、ロット無しは商品名だけ。
     */
    private static function stockLabel(Inventory $inventory): string
    {
        $productName = $inventory->product?->name ?? '';

        return $inventory->lot === null ? $productName : sprintf('%s（%s）', $productName, $inventory->lot->lot_no);
    }
}
