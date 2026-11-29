<?php

namespace App\Exceptions;

use App\Models\Order;
use RuntimeException;

/**
 * 004b の引当・出荷・返品のサービスが返す業務エラー（004b design.html S11）。
 *
 * 競合・状態の違い・数の超過・期限切れのロットのように、利用者の操作で起きる拒否を表す。在庫の数による拒否
 * （在庫不足・棚卸中など）は在庫を動かすサービスの StockOperationException のまま。どちらもサービスの
 * トランザクションを巻き戻す。コントローラーは捕らえて（RedirectsFulfillmentFailures）、
 *   競合（画面を開いたあとに別の人が更新した）… 入力を戻さず詳細画面へ戻す（003 と同じ。古い version のまま送り直させない）
 *   それ以外の業務エラー                     … 入力を残したまま元の画面へ戻し、「何も登録していません。」を添える
 */
class FulfillmentException extends RuntimeException
{
    private function __construct(string $message, private readonly bool $conflict = false)
    {
        parent::__construct($message);
    }

    /**
     * 画面を開いたあとに別の人が受注・出荷・返品を更新した（version の不一致）。
     */
    public static function conflict(): self
    {
        return new self(Order::CONFLICT_MESSAGE, conflict: true);
    }

    public static function because(string $message): self
    {
        return new self($message);
    }

    public function isConflict(): bool
    {
        return $this->conflict;
    }
}
