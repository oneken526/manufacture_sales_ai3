<?php

namespace App\Enums;

/**
 * 見積のステータス（design.html S4）。
 *
 * 000のS4は「ステータスは文字列コードで保持する」としていたが、同じ000の引き継ぎメモが
 * 数値コード列をバックエナムへ集約するとしており、DB設計書もTINYINT UNSIGNED、002も
 * 全て数値コード＋バックエナムで実装済みのため、003も数値コードで保持する。
 *
 * 遷移可否はallowedTransitions()へ集約し、コントローラーにifを散らさない。
 * 不正な遷移は業務エラーとして扱い、例外ではなくリダイレクト＋with('error', ...)で返す。
 */
enum QuotationStatus: int
{
    case Draft = 1;
    case Presented = 2;
    case Ordered = 3;
    case Lost = 4;

    public function label(): string
    {
        return match ($this) {
            self::Draft => '作成中',
            self::Presented => '提示済',
            self::Ordered => '受注確定',
            self::Lost => '失注',
        };
    }

    /**
     * セレクトボックス・チェックボックス群用の選択肢。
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
     * 自状態から遷移できる状態の一覧（design.html S4の遷移表）。
     *
     * 受注確定は終端で、編集・削除とも不可。失注から戻せるのは提示済のみ（誤操作からの復帰）で、
     * 受注確定からは戻せない。
     *
     * 失注にできるのは提示済だけ（2026-10-25 ユーザー判断）。失注は「提示した提案が断られた」ことの
     * 記録で、受注率・失注理由の分析（D6）を提示した見積だけで数えるため。社内で取りやめた作成中の
     * 見積は削除で扱う。作成中から失注にできると、取り消したときに未提示の「提示済」ができてしまう。
     *
     * @return array<int, self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Draft => [self::Presented],
            self::Presented => [self::Draft, self::Ordered, self::Lost],
            self::Ordered => [],
            self::Lost => [self::Presented],
        };
    }

    /**
     * 指定の状態へ遷移できるか。
     *
     * 同一状態への遷移はfalse（ステータス変更操作として意味を持たないため）。
     */
    public function canTransitionTo(self $to): bool
    {
        return in_array($to, $this->allowedTransitions(), true);
    }
}
