<?php

namespace App\Models;

use App\Enums\BatchExecutionStatus;
use App\Enums\BatchName;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * バッチの実行履歴（004b design_allocation_batch.html・DB設計書 batch_execution_logs）。
 *
 * 004b の一括引当が初めて使い、005 の締め請求・入金消込も同じテーブルを使う（バッチ名で分ける）。
 * 行を作る・更新するのはバッチの本体（一括引当は App\Services\Fulfillment\AllocationBatchRunner）だけ。
 */
class BatchExecutionLog extends Model
{
    use BelongsToCompany;

    /**
     * 実行中のまま、これを過ぎた記録は止まったものとみなす（次に始めるときに異常終了へ変える）。
     */
    public const STALE_MINUTES = 60;

    // すべてバッチの本体が1項目ずつ明示代入する。
    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'batch_name' => BatchName::class,
            'conditions' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'total_count' => 'integer',
            'success_count' => 'integer',
            'error_count' => 'integer',
            'status' => BatchExecutionStatus::class,
            'result_summary' => 'array',
        ];
    }

    public function isRunning(): bool
    {
        return $this->status === BatchExecutionStatus::Running;
    }

    /**
     * 実行の条件の表示（「納期〜2026-11-30・本社倉庫」／条件なしは「すべて」。design_allocation_batch.html「実行履歴」）。
     *
     * @param  array<int, string>  $warehouseNames  倉庫ID => 倉庫名
     */
    public function conditionsLabel(array $warehouseNames): string
    {
        $parts = [];

        if (! empty($this->conditions['delivery_date_to'])) {
            $parts[] = '納期〜'.$this->conditions['delivery_date_to'];
        }

        if (! empty($this->conditions['warehouse_id'])) {
            $parts[] = $warehouseNames[(int) $this->conditions['warehouse_id']] ?? '倉庫ID '.$this->conditions['warehouse_id'];
        }

        return $parts === [] ? 'すべて' : implode('・', $parts);
    }

    public function executedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'executed_by')->withTrashed();
    }
}
