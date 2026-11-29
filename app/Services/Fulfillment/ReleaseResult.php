<?php

namespace App\Services\Fulfillment;

use App\Support\Decimal;

/**
 * 引当解除の結果（004b design_order.html「受注詳細」の引当解除）。
 *
 * lineCount は引当を外した受注明細の数、total は外した数の合計、instructedRemaining は外さずに残した出荷指示中の数の合計。
 */
final class ReleaseResult
{
    public function __construct(
        public readonly int $lineCount,
        public readonly string $total,
        public readonly string $instructedRemaining,
    ) {}

    /**
     * 受注詳細に出す文。出荷指示中の分が残れば「出荷指示を出している分（n）は外していません。」を添える。
     */
    public function message(): string
    {
        $message = sprintf('引当を外しました（%d 行）。', $this->lineCount);

        if (bccomp($this->instructedRemaining, '0', 2) > 0) {
            $message .= sprintf('出荷指示を出している分（%s）は外していません。', Decimal::formatQuantity($this->instructedRemaining));
        }

        return $message;
    }
}
