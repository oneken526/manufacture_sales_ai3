<?php

namespace App\Enums\Concerns;

/**
 * int のバックエナムに、画面の選択肢（options）とバリデーションの許容値（values）を持たせる（004a で追加）。
 *
 * 002 の規約では各エナムが label() / options() / values() を持つ。options() と values() は
 * どのエナムでも同じ中身のため、このトレイトで持たせる（label() は各エナムに書く）。
 * 004a で足したエナムから使い始め、2026-11-22 に 002・003 のエナム（明細の区分・失注理由・受注と見積の状態・
 * 端数処理・税区分）もこれに置き換えた（ユーザー判断）。締め日（ClosingDay）は選択肢の作り方が違うため使わない。
 *
 * @mixin \BackedEnum
 */
trait HasOptions
{
    abstract public function label(): string;

    /**
     * セレクトボックス・ラジオ・チェックボックス群用の選択肢。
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
}
