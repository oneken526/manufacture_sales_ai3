<?php

namespace App\Models\Concerns;

/**
 * 楽観ロック（version列）の共通ヘルパーの雛形。
 *
 * 001の時点ではversion列を持つテーブルが無いため、具体的な実装（保存時の
 * バージョン比較・競合検知等）は003見積・受注管理のcoding_plan作成時に行う。
 * このトレイトはインターフェースの置き場所を確保するための雛形。
 *
 * @mixin \Illuminate\Database\Eloquent\Model
 */
trait HasOptimisticLock
{
    // 003で実装する。
}
