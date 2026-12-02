<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * 受注の引当状況（orders.allocation_status。004b design.html S2）。
 *
 * 区分1の全行の合計で決める値で、画面から入れない（App\Services\Fulfillment\OrderProgress が決め直す）。
 *   1 未引当 … 引当数の合計＝0、かつ受注残の合計＞0
 *   2 一部引当 … 0 ＜ 引当数の合計 ＜ 受注残の合計
 *   3 引当済 … 引当数の合計＝受注残の合計（受注残の合計が0＝もう引き当てる分が無いときも 3）
 */
enum OrderAllocationStatus: int
{
    use HasOptions;

    case Unallocated = 1;
    case PartiallyAllocated = 2;
    case Allocated = 3;

    /**
     * 引当状況に意味がある受注のステータス（受注確定だけ）。受注一覧・詳細のバッジと、受注一覧の絞り込みが同じものを使う
     * （作成中・キャンセルは常に未引当、完了はもう引き当てる分が無いため、表示は「—」で絞り込みにも当てない。004b design_order.html）。
     *
     * @return array<int, OrderStatus>
     */
    public static function meaningfulFor(): array
    {
        return [OrderStatus::Confirmed];
    }

    public function label(): string
    {
        return match ($this) {
            self::Unallocated => '未引当',
            self::PartiallyAllocated => '一部引当',
            self::Allocated => '引当済',
        };
    }

    /**
     * 引当数の合計と受注残の合計から決める（数は小数2桁の文字列）。
     */
    public static function fromTotals(string $allocated, string $remaining): self
    {
        if (bccomp($allocated, $remaining, 2) >= 0) {
            return self::Allocated;
        }

        return bccomp($allocated, '0', 2) > 0 ? self::PartiallyAllocated : self::Unallocated;
    }
}
