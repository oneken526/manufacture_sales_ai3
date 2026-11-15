<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/**
 * ログインユーザーのcompany_idへの絞り込みを、グローバルスコープ`company`として自動適用する。
 *
 * 002以降のモデルは、company_id列を持つなら`use BelongsToCompany;`と書くだけでよい。
 * 呼び出し側で絞り込みを書く必要は無く、書き忘れによる他社データの露出が起きない。
 *
 * 全社共通（company_id IS NULL）のレコードも対象に含めたいモデル（Role等）は、
 * companyScopeIncludesShared() を true を返すようにオーバーライドする。
 *
 * 意図的に他社データを扱う場合（管理機能・バッチ等）は、必ず
 * `Model::withoutGlobalScope('company')` を使うこと。独自の回避策を作らない。
 *
 * @mixin \Illuminate\Database\Eloquent\Model
 */
trait BelongsToCompany
{
    /**
     * 全社共通（company_id IS NULL）のレコードも対象に含めるか。
     * Roleのように「自社 または 全社共通」を見せるモデルでtrueを返すようオーバーライドする。
     *
     * プロパティではなくメソッドにしているのは、トレイトと適用クラスで同名staticプロパティを
     * 異なる初期値で定義するとPHPが合成エラーにするため（メソッドはクラス側が優先される）。
     */
    protected static function companyScopeIncludesShared(): bool
    {
        return false;
    }

    /**
     * 認証解決中の再入を検知するフラグ。トレイトのstaticプロパティは
     * 適用クラスごとに独立するため、モデル間で干渉しない。
     */
    private static bool $applyingCompanyScope = false;

    protected static function bootBelongsToCompany(): void
    {
        static::addGlobalScope('company', function (Builder $builder) {
            $companyId = static::currentCompanyId();

            if ($companyId === null) {
                // 未ログイン、または認証解決中。絞り込まない。
                return;
            }

            $table = $builder->getModel()->getTable();

            if (static::companyScopeIncludesShared()) {
                $builder->where(fn (Builder $query) => $query
                    ->where("{$table}.company_id", $companyId)
                    ->orWhereNull("{$table}.company_id"));
            } else {
                $builder->where("{$table}.company_id", $companyId);
            }
        });
    }

    /**
     * スコープに使うcompany_idを取得する。未ログイン・認証解決中はnullを返す。
     *
     * 認証解決（EloquentUserProvider::retrieveById）は`newQuery()`を使うためグローバルスコープが
     * 発火する。そこで素朴にAuth::user()を呼ぶと、SessionGuard::user()が取得完了まで結果を
     * キャッシュしない性質と相まって無限再帰する。そのため2段構えで判定する。
     */
    private static function currentCompanyId(): ?int
    {
        // 解決済みなら再帰の心配は無い。通常のリクエストはこの経路で、追加クエリも発生しない。
        // （Auth::hasUser()は解決処理そのものを起動しない）
        if (Auth::hasUser()) {
            return Auth::user()?->company_id;
        }

        // 認証解決の内側から再入した場合。ここでAuth::check()を呼ぶと無限再帰になるため、
        // 絞り込まずに抜ける（認証クエリ自体を会社で絞ってはいけないので、これが正しい）。
        if (self::$applyingCompanyScope) {
            return null;
        }

        // まだ認証が解決されていない経路（SubstituteBindingsはauthミドルウェアより先に走る）。
        // 再入を検知できる状態にしたうえで解決させる。
        self::$applyingCompanyScope = true;

        try {
            return Auth::check() ? Auth::user()->company_id : null;
        } finally {
            self::$applyingCompanyScope = false;
        }
    }
}
