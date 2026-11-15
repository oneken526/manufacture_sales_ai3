<?php

namespace App\Models\Concerns;

/**
 * マスタの業務コード（得意先コード・商品コード等）の自動採番候補を生成する。
 *
 * コードは手入力が原則で、このトレイトが返すのはあくまで画面の「自動採番」ボタン用の候補値。
 * 保存時に使うのは常に画面の入力値であり、ここで採番した値を直接保存しない。
 * 一意性の最終的な担保はDBの複合ユニーク制約とバリデーションで行う（候補取得から保存までの間に
 * 他のユーザーが同じコードを登録する可能性があるため）。
 *
 * 採番専用のテーブル・カウンタは持たない。既存コードのうち「接頭辞＋数字」の形式に合致するものの
 * 最大値＋1を都度求める。
 *
 * @mixin \Illuminate\Database\Eloquent\Model
 */
trait HasMasterCode
{
    /**
     * コードの接頭辞（会社=CO / 拠点=OF / 倉庫=WH / 得意先=C / 商品=P）。
     */
    abstract public static function masterCodePrefix(): string;

    /**
     * 採番する連番のゼロ埋め桁数。
     */
    protected static function masterCodeDigits(): int
    {
        return 4;
    }

    /**
     * 次番コードの候補を返す（例: C0001）。
     *
     * 削除済み（deleted_at）のレコードも走査対象に含める。削除されたコードを再利用すると、
     * 過去の伝票が指すコードと衝突するため（学習資料のコード再利用禁止）。
     *
     * company_id列を持つモデルはBelongsToCompanyのグローバルスコープが効くため、
     * 自社の既存コードだけが対象になる。companiesはスコープを持たず全体が対象になるが、
     * 会社コードはシステム全体で一意のためこれが正しい。
     */
    public static function generateNextCode(): string
    {
        $prefix = static::masterCodePrefix();
        $digits = static::masterCodeDigits();

        $max = static::withTrashed()
            ->where('code', 'like', $prefix.'%')
            ->pluck('code')
            ->map(function (string $code) use ($prefix): int {
                $pattern = '/^'.preg_quote($prefix, '/').'(\d+)$/';

                return preg_match($pattern, $code, $matches) === 1 ? (int) $matches[1] : 0;
            })
            ->max() ?? 0;

        return $prefix.str_pad((string) ($max + 1), $digits, '0', STR_PAD_LEFT);
    }
}
