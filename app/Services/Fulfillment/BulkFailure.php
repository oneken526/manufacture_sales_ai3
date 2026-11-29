<?php

namespace App\Services\Fulfillment;

use Illuminate\Database\DetectsLostConnections;
use Throwable;

/**
 * まとめて行う処理（一括引当・出荷指示の一括作成・まとめて確定）で、1件の想定外のエラーをどう扱うか（004b design.html S10）。
 *
 * 1件（1受注・1出荷）の想定外のエラー（整合の崩れ・ロック待ちの打ち切り・デッドロックなど）は、その1件だけ巻き戻して記録し、
 * 次の件へ進む（学習資料：途中の異常で全体を止めない）。内部のメッセージは画面に出さず、ログに残す。
 * DB の接続が切れたときだけは、続けても失敗し続けるため、そこで止める。3つの処理が同じ判定を使う。
 */
final class BulkFailure
{
    use DetectsLostConnections;

    public const UNEXPECTED_MESSAGE = '想定外のエラーで処理できませんでした。';

    /**
     * 処理そのものを止めるべき例外か（DB の接続切れ）。
     */
    public static function stopsProcessing(Throwable $exception): bool
    {
        return (new self)->causedByLostConnection($exception);
    }

    /**
     * 想定外のエラーをログに残し、画面に出す固定の文を返す。止めるべき例外ならそのまま投げ直す。
     */
    public static function record(Throwable $exception): string
    {
        if (self::stopsProcessing($exception)) {
            throw $exception;
        }

        report($exception);

        return self::UNEXPECTED_MESSAGE;
    }
}
