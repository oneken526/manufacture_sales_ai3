<?php

namespace App\Models;

use App\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 受注のステータス変更履歴（design.html S4「ステータス履歴」）。
 *
 * 監査証跡のため追記のみとし、更新・削除をしない。そのためSoftDeletesを付けず、
 * timestamps（作成・更新日時）も持たずにchanged_atだけで記録する。
 *
 * 新規作成時は変更前をNULLとして1行目を記録する。記録漏れを防ぐため、書き込むのは
 * App\Services\OrderStatusServiceと受注の新規登録処理に限る（004・005・007も同じ経路を通す）。
 *
 * company_id列を持たないため、必ず親の受注を経由して取得する。
 */
class OrderStatusHistory extends Model
{
    /** 追記のみで更新しないため、Laravel標準の作成・更新日時は使わない。 */
    public $timestamps = false;

    /*
     * 全カラムをサーバーが決めて書き込むため、fillableは空のままにする
     * （一括代入の経路を作らない）。
     */
    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'from_status' => OrderStatus::class,
            'to_status' => OrderStatus::class,
            'changed_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * 変更を行ったユーザー。
     */
    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
