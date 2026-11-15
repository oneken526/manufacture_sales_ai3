<?php

namespace App\Enums;

/**
 * 見積の失注理由（design.html S4「見積の提示日・失注理由」）。
 *
 * 見積にはステータス履歴テーブルを設けない代わりに、業務的に意味のある2点
 * （いつ提示したか・なぜ失注したか）を列として残す（D6）。
 * 「失注」へ遷移する操作のときに選択を必須とし、失注から提示済へ戻した場合はNULLへ戻す。
 *
 * 9（その他）だけ番号を飛ばしているのは、後から具体的な理由を追加しても
 * 「その他」が末尾に残るようにするため（DB設計書の慣例）。
 */
enum LostReason: int
{
    case Price = 1;
    case DeliveryDate = 2;
    case Competitor = 3;
    case Specification = 4;
    case ProjectCancelled = 5;
    case Other = 9;

    public function label(): string
    {
        return match ($this) {
            self::Price => '価格',
            self::DeliveryDate => '納期',
            self::Competitor => '競合他社',
            self::Specification => '仕様不一致',
            self::ProjectCancelled => '案件中止',
            self::Other => 'その他',
        };
    }

    /**
     * セレクトボックス用の選択肢。
     *
     * @return array<int, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }

    /**
     * バリデーションで許容する値の一覧。
     *
     * @return array<int, int>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * 失注理由の補足（lost_note）の入力が必須か。
     *
     * 「その他」の中身が集計上のブラックボックスになるのを防ぐため、その他のみ必須とする（D6）。
     */
    public function requiresNote(): bool
    {
        return $this === self::Other;
    }
}
