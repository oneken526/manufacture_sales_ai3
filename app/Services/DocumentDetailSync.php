<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * 伝票明細の差分更新（design.html S6「明細の差分更新」）。
 *
 * 編集時に明細を全削除して作り直さない。order_details は004の shipment_details・
 * inventory_allocations から明細行のIDで参照されるため、IDが変わると出荷・引当との紐付けが
 * 失われる。見積明細も同じ実装に揃えて、受注へ変換した後の挙動を揃える。
 *
 * 対応付けはフォームが送る明細IDで行う。IDがある行は更新、送られてこなかった既存行は削除、
 * IDが空の行は新規挿入する。line_no は画面の並び順に従って1から振り直す
 * （line_no は表示順であって行を識別するキーではない）。
 *
 * 見積・受注のどちらからも使うため、どのカラムをどう埋めるかは呼び出し側の責務とする。
 * ここは「IDの突き合わせ・行番号の振り直し・削除／挿入」だけを行う。
 */
class DocumentDetailSync
{
    /**
     * 行番号を一時退避させる際の加算値。
     *
     * line_no には (親ID, line_no) の複合ユニーク制約があるため、行を並び替えたときに
     * 新しい行番号が別の既存行の行番号と衝突する（1行目と2行目を入れ替えると、まだ1を持つ行が
     * 残っている状態で別の行に1を割り当てることになる）。既存行の行番号をいったん使われない
     * 範囲へ退避させてから確定値を書くことで衝突を避ける。
     *
     * 退避値は同期の途中にしか存在しない。残す行には必ず1〜Nの確定値を書き戻し、送られてこなかった
     * 行は削除するため、同期が終わった時点で退避値はDBに残らない（003 review RQ-1で、退避値が
     * 書き戻されずに残る不具合を修正した）。退避中の最大値は「この加算値＋直前の明細行数」で、
     * 同期のたびに1〜Nへ戻るため積み上がらず、列の範囲（符号なし整数）を超えない。
     */
    private const LINE_NO_OFFSET = 1000000;

    /**
     * 明細を差分更新する。
     *
     * $rows は画面の並び順に並べた配列で、各要素は次の形。
     *   id         … 既存行のID（新規行は null）
     *   attributes … その行へ書き込むカラムと値（line_no は渡さない。ここで振り直す）。
     *                 明細モデルの writableDetailAttributes() に無いキーが含まれていれば LogicException を投げる
     *
     * 送られたIDが親の明細に見つからない場合は新規行として扱う。他の伝票の明細IDを渡されても
     * そのレコードを書き換えないための扱いで、本来は入力検証側で弾く（design_quotation.html
     * 「明細の識別子」のバリデーション）。
     *
     * 出荷済数・請求済数が0でない行の削除・数量減少を拒否する判定は呼び出し側で行う
     * （この時点では受注明細が存在しないため。design.html S6）。
     *
     * **$rows が空のときは親の明細を全件削除する**（送られてこなかった既存行はすべて削除の対象になるため）。
     * 伝票は明細を1行以上持つ前提で、その検証は呼び出し側のFormRequest（商品行が1行以上）が担う。
     * 明細が0行になり得る用途から呼ぶ場合は、呼び出し側で空を弾くこと。
     *
     * @param  array<int, array{id: int|null, attributes: array<string, mixed>}>  $rows
     */
    public function sync(HasMany $relation, array $rows): void
    {
        $related = $relation->getRelated();
        $this->assertWritable($related, $rows);

        $foreignKey = $relation->getForeignKeyName();
        $parentKey = $relation->getParentKey();
        $keyName = $related->getKeyName();

        DB::transaction(function () use ($relation, $related, $foreignKey, $parentKey, $keyName, $rows) {
            // 行番号の衝突を避けるため、既存行の行番号をまとめて退避させる。
            // 単一テーブルの更新のため、SET句の列名は修飾しない（DBによる方言差を避ける）。
            $related->newQuery()
                ->where($foreignKey, $parentKey)
                ->update(['line_no' => DB::raw('line_no + '.self::LINE_NO_OFFSET)]);

            // 既存行は退避の「後」に取得する（003 review RQ-1）。退避前に取得すると、メモリ上の
            // original が元の行番号（1, 2…）のまま残り、同じ位置の行に同じ番号を入れたときに
            // 「変更なし」と判定されて line_no がUPDATEに含まれず、DBに退避値が残ってしまう。
            // 退避後に取得すれば original は退避値になるため、確定値を入れると必ず書き戻される。
            $existing = $relation->get()->keyBy($keyName);

            $keptIds = [];
            $lineNo = 1;

            foreach ($rows as $row) {
                $attributes = $row['attributes'];
                $attributes['line_no'] = $lineNo;

                $id = $row['id'] ?? null;
                $detail = $id === null ? null : $existing->get($id);

                if ($detail === null) {
                    // IDが空、または親の明細に無いIDが送られた行は新規挿入する。
                    $detail = $relation->make();
                }

                // fillableは参照しない。呼び出し側が区分に応じて1項目ずつ組み立てた値を書く
                // （書き込めるカラムは冒頭の assertWritable() で明細モデルの許可範囲に限定済み）。
                $detail->forceFill($attributes);
                $detail->save();

                $keptIds[] = $detail->getKey();
                $lineNo++;
            }

            // 送られてこなかった既存行を削除する。明細はSoftDeletesを持たないため物理削除になる。
            // リレーションのクエリを再利用せず、親の外部キーを明示した新しいクエリで消す
            // （条件の付け忘れが他の伝票の明細まで消すことにつながるため）。
            $deletable = $related->newQuery()->where($foreignKey, $parentKey);

            if ($keptIds !== []) {
                $deletable->whereNotIn($keyName, $keptIds);
            }

            $deletable->delete();
        });
    }

    /**
     * 呼び出し側が渡したカラムが、明細モデルの書き込み許可範囲に収まっているかを確かめる（003 review RQ-2）。
     *
     * forceFill は fillable を通らないため、ここで止めないと $request->validated() などを丸ごと渡した
     * 呼び出しが出荷済数・請求済数や親の外部キーまで書き換える経路になる。許可外のキーは黙って捨てず、
     * 呼び出しの誤りとして例外にする（開発者向け。利用者の操作で起きるものではない）。
     * 1行目を書き込む前に全行を確かめ、途中まで保存されてから止まることが無いようにする。
     *
     * @param  array<int, array{id: int|null, attributes: array<string, mixed>}>  $rows
     */
    private function assertWritable(Model $related, array $rows): void
    {
        if (! method_exists($related, 'writableDetailAttributes')) {
            throw new LogicException(sprintf(
                '%s は差分更新の対象にできません。書き込みを許可するカラムを宣言するため IsDocumentDetail を適用してください。',
                $related::class
            ));
        }

        $allowed = $related::writableDetailAttributes();

        foreach ($rows as $index => $row) {
            $rejected = array_diff(array_keys($row['attributes']), $allowed);

            if ($rejected !== []) {
                throw new LogicException(sprintf(
                    '%s の差分更新で書き込めないカラムが渡されました（%d件目）: %s（許可: %s）',
                    $related::class,
                    $index + 1,
                    implode(', ', $rejected),
                    implode(', ', $allowed)
                ));
            }
        }
    }
}
