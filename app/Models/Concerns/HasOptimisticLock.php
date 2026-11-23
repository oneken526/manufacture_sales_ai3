<?php

namespace App\Models\Concerns;

use Illuminate\Database\Query\Expression;
use LogicException;

/**
 * 楽観ロック（version列）による競合検知（design.html S6 / D7）。
 *
 * 編集画面の表示時点のversionをhiddenで保持し、更新時に
 * UPDATE ... SET ..., version = version + 1 WHERE id = ? AND version = ? を1文で発行して、
 * 更新行数が0なら競合とみなす。「取得して比較してから更新する」方式は、比較と更新の間に
 * 別トランザクションが割り込めるため採らない。
 *
 * 競合時は更新を行わずfalseを返す。利用者への通知（詳細画面へ戻し、入力値は破棄する）は
 * 呼び出し側の責務で、業務的な拒否のため例外ではなくリダイレクト＋with('error', ...)で返す。
 *
 * 適用対象は伝票のヘッダ更新・ステータス変更・見積からの変換。明細だけの変更でもヘッダの
 * versionを進める（伝票は1つの単位として扱う）。$attributesが空でもversionは進む。
 *
 * version列は楽観ロック専用で画面に表示しない。見積の提示版数はrevision_noが担う（D7）。
 *
 * @mixin \Illuminate\Database\Eloquent\Model
 */
trait HasOptimisticLock
{
    /**
     * 楽観ロックに使うカラム名。
     */
    public const VERSION_COLUMN = 'version';

    /**
     * 競合したときに利用者へ出す文言（003 で決めた文。004a で定数にし、2026-11-22 に 003 の見積・受注もこれを読む形にそろえた）。
     * トレイトの定数はトレイト名から直接読めないため、使う側はモデルのクラス名から読む（InventoryReceipt::CONFLICT_MESSAGE）。
     */
    public const CONFLICT_MESSAGE = '他のユーザーがこの伝票を更新しました。最新の内容を確認してから操作し直してください。';

    /**
     * updateWithVersion() で書き込みを許可するカラム（003 review RQ-2）。
     *
     * 1文のUPDATEはfillableを通らないため、呼び出し側が毎回1項目ずつ組み立てることだけに安全性を
     * 頼らないよう、モデル側で許可する範囲を宣言させる。company_id・伝票番号・version・作成日時など
     * サーバーが別の経路で決める列は含めない。後続グループ（004以降）が新しい経路で更新したい列が
     * あれば、意図して足すこと。
     *
     * @return array<int, string>
     */
    abstract protected function updatableWithVersion(): array;

    /**
     * version一致を条件に1文で更新する。更新できたらtrue、競合（更新行数0）ならfalseを返す。
     *
     * $attributesはDBへそのまま渡す値の組。呼び出し側が項目を1つずつ明示代入する
     * （001・002のパターン）。fillableは参照しない代わりに、updatableWithVersion() に無いキーが
     * 含まれていれば LogicException を投げる。Carbon・バックエナム・boolは接続層が変換するため
     * そのまま渡してよい。
     *
     * 1文のUPDATEのため、モデルのsaving/savedイベントは発火しない。伝票はh_*履歴テーブルを
     * 持たず（design.html 横断注意）HasHistoryLogも適用しないため、イベントに依存する処理は無い。
     *
     * @param  array<string, mixed>  $attributes
     */
    public function updateWithVersion(array $attributes, int $expectedVersion): bool
    {
        // 許可外のキーは書き込まずに例外にする（開発者向け。利用者の操作で起きるものではない）。
        // $request->validated() などを丸ごと渡すと company_id や status まで書き換えられる経路になるため、
        // 黙って捨てるのではなく呼び出しの誤りとして止める。
        $rejected = array_diff(array_keys($attributes), $this->updatableWithVersion());

        if ($rejected !== []) {
            throw new LogicException(sprintf(
                '%s::updateWithVersion() で更新できないカラムが渡されました: %s（許可: %s）',
                static::class,
                implode(', ', $rejected),
                implode(', ', $this->updatableWithVersion())
            ));
        }

        $versionColumn = static::VERSION_COLUMN;
        $wrappedVersion = $this->getConnection()->getQueryGrammar()->wrap($versionColumn);

        $values = $attributes;
        $values[$versionColumn] = new Expression($wrappedVersion.' + 1');

        if ($this->usesTimestamps() && $this->getUpdatedAtColumn() !== null) {
            // Eloquentのupdate()もupdated_atを足すが、更新後のモデルへ同じ値を反映するためここで決める。
            $values[$this->getUpdatedAtColumn()] = $this->freshTimestampString();
        }

        // newQuery()を使うことでBelongsToCompanyの会社スコープとSoftDeletesのスコープが効き、
        // 他社の伝票や削除済みの伝票を更新してしまうことがない。
        $affected = $this->newQuery()
            ->where($this->getKeyName(), $this->getKey())
            ->where($versionColumn, $expectedVersion)
            ->update($values);

        if ($affected === 0) {
            return false;
        }

        // メモリ上のモデルを更新後の状態へ合わせる（Expressionは入れずversionは確定値を入れる）。
        $this->forceFill($attributes);
        $this->setAttribute($versionColumn, $expectedVersion + 1);

        if ($this->usesTimestamps() && $this->getUpdatedAtColumn() !== null) {
            $this->setAttribute($this->getUpdatedAtColumn(), $values[$this->getUpdatedAtColumn()]);
        }

        $this->syncOriginal();

        return true;
    }
}
