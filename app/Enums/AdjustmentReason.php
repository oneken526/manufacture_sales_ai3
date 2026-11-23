<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * 在庫調整の理由（inventory_adjustments.reason。004a design_adjustment.html「理由の区分」/ D7）。
 *
 * 選べる増減と備考の必須をここに持たせ、画面とサーバーの検証が同じ判定を使う。
 * 7・8 は後から理由を足せるよう空けておき、9（その他）は末尾に残す（LostReason と同じ慣例）。
 * 移動差異は理由を増やさず、破損・紛失を inventory_transfer_id 付きで使う。
 */
enum AdjustmentReason: int
{
    use HasOptions;

    case Disposal = 1;
    case ReturnToMaker = 2;
    case Damage = 3;
    case Loss = 4;
    case SampleUse = 5;
    case Recount = 6;
    case Other = 9;

    public function label(): string
    {
        return match ($this) {
            self::Disposal => '廃棄',
            self::ReturnToMaker => 'メーカー返却',
            self::Damage => '破損',
            self::Loss => '紛失',
            self::SampleUse => '見本・社内使用',
            self::Recount => '数え直し',
            self::Other => 'その他',
        };
    }

    /**
     * 増やす調整に使えるか。数え直し・その他だけが増・減の両方を選べ、ほかは減だけ。
     */
    public function allowsIncrease(): bool
    {
        return match ($this) {
            self::Recount, self::Other => true,
            default => false,
        };
    }

    /**
     * 備考の入力が必須か。「その他」の中身が集計で分からなくならないよう、その他だけ必須にする。
     */
    public function requiresNote(): bool
    {
        return $this === self::Other;
    }

    /**
     * 移動の着荷確定で、着いた数が少なかった行の差の理由に選べるもの（破損・紛失）。
     *
     * @return array<int, self>
     */
    public static function shortageReasons(): array
    {
        return [self::Damage, self::Loss];
    }
}
