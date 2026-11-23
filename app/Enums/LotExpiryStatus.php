<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * ロットの期限の状態（004a design.html S5「期限の状態」/ D4）。
 *
 * 列には持たず、表示のたびに「今日」で判定する（Lot::expiryStatus() と Lot::scopeExpiryStatus()）。
 * 一覧の検索条件 expiry[] の値にも使う。期限切れのロットは 004b の引当の対象外。
 */
enum LotExpiryStatus: int
{
    use HasOptions;

    case Expired = 1;
    case NearExpiry = 2;
    case Valid = 3;

    public function label(): string
    {
        return match ($this) {
            self::Expired => '期限切れ',
            self::NearExpiry => '期限間近',
            self::Valid => '期限内',
        };
    }

    /**
     * 一覧の検索条件「期限」で選べる状態（期限切れ・期限間近）。
     *
     * @return array<int, string>
     */
    public static function filterOptions(): array
    {
        return [
            self::Expired->value => self::Expired->label(),
            self::NearExpiry->value => self::NearExpiry->label(),
        ];
    }
}
