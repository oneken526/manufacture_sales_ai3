<?php

namespace App\Http\Controllers\Concerns;

use App\Exceptions\FulfillmentException;
use App\Exceptions\StockOperationException;
use Illuminate\Http\RedirectResponse;

/**
 * 004b の入力の画面（出荷指示の登録・修正・出荷確定・打ち切り・返品の登録）で、業務エラーをどこへ戻すか（004b design.html S11）。
 *
 *   競合       … 入力を戻さず詳細画面へ戻し、CONFLICT_MESSAGE を出す（003 と同じ。hidden の version が古いままだと何度送っても競合になるため）
 *   それ以外   … 入力を残したまま入力の画面へ戻し、「何も登録していません。」を添える
 */
trait RedirectsFulfillmentFailures
{
    protected function fulfillmentFailure(FulfillmentException|StockOperationException $exception, string $detailUrl, string $formUrl): RedirectResponse
    {
        if ($exception instanceof FulfillmentException && $exception->isConflict()) {
            return redirect($detailUrl)->with('error', $exception->getMessage());
        }

        return redirect($formUrl)->withInput()->with('error', $exception->getMessage().' 何も登録していません。');
    }
}
