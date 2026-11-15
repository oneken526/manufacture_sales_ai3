<?php

namespace App\Enums;

/**
 * 受注のステータス（design.html S4）。
 *
 * 遷移表は全6状態分をここで定義する。003が実際に動かせるのは
 * 1→2（受注確定）／1→6（キャンセル）／2→1（作成中へ差し戻し）／2→6（キャンセル）の4つのみで、
 * 3（引当済）以降への遷移は004（出荷・在庫引当）が呼び出す側になる。
 * 遷移先を004で足すのではなく003で揃えておくのは、遷移可否の判定が1箇所に集まるようにするため。
 *
 * 確定済みの受注を編集するには、いったん2→1で作成中へ戻す（D12）。受注確定のまま
 * 内容を書き換えられる設計にはしない。
 *
 * キャンセルは引当前のみ。引当済以降のキャンセル・差し戻しは在庫引当の解除を伴うため
 * 004以降の担当とし、遷移表に含めない。
 */
enum OrderStatus: int
{
    case Draft = 1;
    case Confirmed = 2;
    case Allocated = 3;
    case PartiallyShipped = 4;
    case Shipped = 5;
    case Cancelled = 6;

    public function label(): string
    {
        return match ($this) {
            self::Draft => '作成中',
            self::Confirmed => '受注確定',
            self::Allocated => '引当済',
            self::PartiallyShipped => '一部出荷',
            self::Shipped => '出荷完了',
            self::Cancelled => 'キャンセル',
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
     * @return array<int, self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Draft => [self::Confirmed, self::Cancelled],
            self::Confirmed => [self::Draft, self::Allocated, self::Cancelled],
            self::Allocated => [self::PartiallyShipped, self::Shipped],
            self::PartiallyShipped => [self::Shipped],
            self::Shipped => [],
            self::Cancelled => [],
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
