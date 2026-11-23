<?php

namespace App\Models\Concerns;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * 伝票番号を採番する（design.html S2 / D5）。
 *
 * 番号体系は {接頭辞}{YYYYMM}{連番4桁}（見積はQ・受注はSO。例 Q2026090001 / SO2026090001）で、
 * 連番は会社ごと・年月ごとにリセットする。004の出荷番号・005の請求番号/入金番号も同じ形になるため、
 * 接頭辞と番号カラム名だけをモデル側で定義すれば使える形にしている。
 *
 * マスタのHasMasterCodeは流用しない。generateNextCode()は該当接頭辞のコードを全件PHPへ
 * 読み込んで最大値を求めるため、件数が桁違いになる伝票では性能が持たない（D5）。
 * こちらはMAX()をDBで求め、1行も読み込まない。
 *
 * 採番のタイミングは新規保存時。重複は番号カラムのUNIQUE制約を最終的な担保とし、重複したら
 * 採番からやり直して1回だけリトライする（S2）。伝票の保存経路はリトライを自前で書かず、
 * 採番・保存・リトライをまとめて行う saveWithDocumentNumber() を呼ぶこと（003 review RQ-3）。
 * generateDocumentNumber() は番号を返すだけで、単体で呼んでもリトライは働かない。
 *
 * 会社ごとのリセットはBelongsToCompanyのグローバルスコープが担う。伝票テーブルはcompany_idを持ち
 * このトレイトと併用されるため、ここでwhere('company_id', ...)を書かない。
 *
 * @mixin \Illuminate\Database\Eloquent\Model
 */
trait HasDocumentNumber
{
    /**
     * 伝票番号の接頭辞（見積=Q / 受注=SO）。
     */
    abstract public static function documentNumberPrefix(): string;

    /**
     * 伝票番号を保持するカラム名（quotation_no / order_no）。
     */
    abstract public static function documentNumberColumn(): string;

    /**
     * 連番のゼロ埋め桁数。1社・1か月あたりの上限は9,999件（D5）。
     */
    protected static function documentNumberSequenceDigits(): int
    {
        return 4;
    }

    /**
     * 同一会社・同一年月の最大番号＋1を返す（例 Q2026090001）。
     *
     * 走査対象には削除済み（deleted_at）も含める。削除された伝票の番号を再利用すると、
     * その番号で発行済みの帳票や他システムへ連携した番号と指すものが変わってしまうため
     * （002のマスタコード再利用禁止と同じ考え方）。
     *
     * 最大値はDBのMAX()で求める。接頭辞＋年月が固定長で連番がゼロ埋めされているため、
     * 文字列としての最大値と数値としての最大値が一致する。
     *
     * 004a の4つの伝票（入庫・在庫調整・移動・棚卸）は削除せず状態で取り消すため SoftDeletes を
     * 使わない（deleted_at を持たない）。その場合は withTrashed() が無いので、通常のクエリで全件を見る。
     */
    public static function generateDocumentNumber(CarbonInterface $date): string
    {
        $prefix = static::documentNumberPrefix().$date->format('Ym');
        $digits = static::documentNumberSequenceDigits();

        $query = in_array(SoftDeletes::class, class_uses_recursive(static::class), true)
            ? static::withTrashed()
            : static::query();

        $maxNumber = $query
            ->where(static::documentNumberColumn(), 'like', $prefix.'%')
            ->max(static::documentNumberColumn());

        $sequence = $maxNumber === null ? 1 : ((int) substr((string) $maxNumber, strlen($prefix))) + 1;

        if ($sequence > (10 ** $digits) - 1) {
            throw new RuntimeException(
                sprintf('伝票番号の連番が上限に達しました（接頭辞: %s、上限: %d件）。', $prefix, (10 ** $digits) - 1)
            );
        }

        return $prefix.str_pad((string) $sequence, $digits, '0', STR_PAD_LEFT);
    }

    /**
     * 伝票番号を採番して保存する。保存できたらtrue、番号が重複し続けたらfalseを返す。
     *
     * 採番と保存を同一トランザクション内で行う（design.html S2）。同時実行で番号が重複した場合は
     * 番号カラムのUNIQUE制約が最後の砦になるため、その例外を捕らえて採番からやり直し、
     * 1回だけリトライする。リトライしても重複した場合は業務エラーとしてfalseを返し、
     * 呼び出し側がリダイレクト＋with('error', ...)で案内する（例外は投げない）。
     *
     * $afterSave はヘッダを保存した直後に同じトランザクション内で呼ばれる。明細の保存など、
     * ヘッダのIDが必要な処理をここで行う（リトライ時はトランザクションごと巻き戻る）。
     *
     * 004の出荷番号・005の請求番号/入金番号も同じ形になるため、伝票側で書き写さずここに置く。
     *
     * **外側にトランザクションがある状態で呼ぶと、このリトライは効かない**（003 review RQ-4）。
     * 内側の DB::transaction() はセーブポイントになるだけで、外側のトランザクションは続いている。
     * MySQLの既定の分離レベル（REPEATABLE READ）では、トランザクション内の通常のSELECTは最初の
     * 読み取り時点の状態を読み続けるため、リトライ時の最大番号の取得でも、その後に他の利用者が
     * 確定させた番号が見えない。同じ番号をもう一度計算して再び重複し、falseが返る。
     * その場合も呼び出し側が「もう一度操作してください」と案内し、外側のトランザクションごと
     * 巻き戻すため、データは壊れない（利用者の再操作で新しいトランザクションになり解消する）。
     * 該当する経路：見積→受注変換（見積の状態確認・与信の集計と同一トランザクション）。
     * 004の出荷登録のように在庫引当などと同一トランザクションで採番する場合も同じになる。
     * 行ロックで最新の番号を読む方法は、同じ会社の登録同士の待ち合わせやデッドロックを持ち込むため
     * 採っていない（まれにしか起きず、失敗しても安全側に倒れるため）。
     *
     * @param  callable(static): void|null  $afterSave
     */
    public function saveWithDocumentNumber(CarbonInterface $date, ?callable $afterSave = null): bool
    {
        $column = static::documentNumberColumn();
        $maxAttempts = 2;

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            try {
                DB::transaction(function () use ($column, $date, $afterSave) {
                    $this->setAttribute($column, static::generateDocumentNumber($date));
                    $this->save();

                    if ($afterSave !== null) {
                        $afterSave($this);
                    }
                });

                return true;
            } catch (QueryException $exception) {
                if (! static::isDuplicateDocumentNumber($exception)) {
                    throw $exception;
                }

                if ($attempt === $maxAttempts) {
                    return false;
                }

                // トランザクションは巻き戻っているが、モデルは挿入済みの状態が残るため戻す。
                $this->exists = false;
                $this->setAttribute($this->getKeyName(), null);
            }
        }

        return false;
    }

    /**
     * 伝票番号の重複による一意制約違反か。
     *
     * SQLSTATE 23000（整合性制約違反）のうち、メッセージに番号カラム名を含むものだけを対象にする。
     * 外部キー違反など別の整合性エラーをリトライしても意味が無いため、番号の重複に限定する。
     */
    private static function isDuplicateDocumentNumber(QueryException $exception): bool
    {
        return (string) $exception->getCode() === '23000'
            && str_contains($exception->getMessage(), static::documentNumberColumn());
    }
}
