<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * 返品の理由（returns.reason。004b design.html S9・design_return.html「値の一覧」）。
 *
 * 004a の在庫調整の理由（AdjustmentReason）と同じ形：5〜8 は後から理由を足せるよう空けておき、9（その他）は末尾。
 * その他は中身が分からなくならないよう、備考を必須にする。
 */
enum ReturnReason: int
{
    use HasOptions;

    case WrongItem = 1;
    case Defective = 2;
    case WrongQuantity = 3;
    case CustomerReason = 4;
    case Other = 9;

    public function label(): string
    {
        return match ($this) {
            self::WrongItem => '品違い',
            self::Defective => '破損・不良',
            self::WrongQuantity => '数量違い',
            self::CustomerReason => '得意先の都合',
            self::Other => 'その他',
        };
    }

    /**
     * 備考の入力が必須か（その他だけ）。
     */
    public function requiresNote(): bool
    {
        return $this === self::Other;
    }
}
