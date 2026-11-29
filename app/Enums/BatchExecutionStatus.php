<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * バッチの実行の状態（batch_execution_logs.status。DB設計書 batch_execution_logs・004b design_allocation_batch.html）。
 *
 * エラーの対象があっても、処理を最後まで行えば正常終了。処理そのものが止まる例外（DB の接続切れなど）や、
 * 実行中のまま60分を過ぎた記録は異常終了にする。
 */
enum BatchExecutionStatus: int
{
    use HasOptions;

    case Running = 1;
    case Succeeded = 2;
    case Failed = 3;

    public function label(): string
    {
        return match ($this) {
            self::Running => '実行中',
            self::Succeeded => '正常終了',
            self::Failed => '異常終了',
        };
    }
}
