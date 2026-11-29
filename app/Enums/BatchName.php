<?php

namespace App\Enums;

/**
 * バッチの名前（batch_execution_logs.batch_name。004b design_allocation_batch.html）。
 *
 * 多重起動の判定は「同じ会社・同じバッチ名で実行中」。005 の締め請求・入金消込も同じテーブルを使うため、
 * バッチを足すときはここへ case を足す。値は列に保存するため、意味を変えないこと。
 */
enum BatchName: string
{
    case Allocation = 'allocation';

    public function label(): string
    {
        return match ($this) {
            self::Allocation => '在庫引当',
        };
    }
}
