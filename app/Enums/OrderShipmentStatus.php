<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * 受注の出荷状況（orders.shipment_status。004b design.html S2）。
 *
 * 区分1の全行の合計で決める値で、画面から入れない（App\Services\Fulfillment\OrderProgress が決め直す）。
 *   1 未出荷 … 出荷済数の合計＝0
 *   2 一部出荷 … 出荷済数の合計＞0、かつ受注残の合計＞0
 *   3 出荷済 … 出荷済数の合計＞0、かつ受注残の合計＝0
 */
enum OrderShipmentStatus: int
{
    use HasOptions;

    case Unshipped = 1;
    case PartiallyShipped = 2;
    case Shipped = 3;

    public function label(): string
    {
        return match ($this) {
            self::Unshipped => '未出荷',
            self::PartiallyShipped => '一部出荷',
            self::Shipped => '出荷済',
        };
    }

    /**
     * 出荷済数の合計と受注残の合計から決める（数は小数2桁の文字列）。
     */
    public static function fromTotals(string $shipped, string $remaining): self
    {
        if (bccomp($shipped, '0', 2) <= 0) {
            return self::Unshipped;
        }

        return bccomp($remaining, '0', 2) > 0 ? self::PartiallyShipped : self::Shipped;
    }
}
