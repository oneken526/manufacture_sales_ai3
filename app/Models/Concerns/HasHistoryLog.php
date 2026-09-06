<?php

namespace App\Models\Concerns;

use Illuminate\Support\Facades\Auth;

/**
 * created/updated/deletedのたびに、対応するh_テーブルへスナップショットを1行追記する。
 *
 * attach()/detach()/sync()はEloquentのモデルイベントを発火しないため、role_permissions/user_roles
 * のような中間テーブルの記録は、このトレイトを使うピボットモデルをattach/detach経由ではなく
 * create()/delete()で直接操作する運用を前提とする。
 *
 * changed_byはAuth::id()を使うため、ログイン中のリクエスト以外（シーダー・バッチ）で使う場合は
 * 事前にAuth::setUser()等で実行者を設定しておくこと。
 *
 * @mixin \Illuminate\Database\Eloquent\Model
 */
trait HasHistoryLog
{
    protected static function bootHasHistoryLog(): void
    {
        static::created(fn ($model) => $model->writeHistoryLog('created'));
        static::updated(fn ($model) => $model->writeHistoryLog('updated'));
        static::deleted(fn ($model) => $model->writeHistoryLog('deleted'));
    }

    protected function writeHistoryLog(string $event): void
    {
        $action = $this->historyActionCode($event);

        if ($action === null) {
            return;
        }

        $table = $this->historyTable();

        \Illuminate\Support\Facades\DB::table($table)->insert(array_merge(
            $this->historyForeignKey(),
            [
                'action' => $action,
                'changed_by' => Auth::id(),
                'changed_at' => now(),
            ],
            $this->historySnapshot()
        ));
    }

    /**
     * イベント名（created/updated/deleted）をh_テーブルのaction値に変換する。
     * nullを返すとその発生を記録しない（例: 中間テーブルはupdatedが発生しないため記録不要）。
     * デフォルトはh_users/h_roles/h_permissions向けの 1:created / 2:updated / 3:deleted。
     */
    protected function historyActionCode(string $event): ?int
    {
        return match ($event) {
            'created' => 1,
            'updated' => 2,
            'deleted' => 3,
            default => null,
        };
    }

    /**
     * 記録先のh_テーブル名。モデル側で historyTable() をオーバーライドする。
     */
    abstract protected function historyTable(): string;

    /**
     * h_テーブルの対象行を指す外部キー（例: ['user_id' => $this->id]）。
     */
    abstract protected function historyForeignKey(): array;

    /**
     * スナップショットとして記録するカラム（機微情報は含めない）。
     */
    abstract protected function historySnapshot(): array;
}
