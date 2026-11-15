<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * is_active（業務上の有効/無効）を持つマスタ共通の絞り込みスコープ。
 *
 * 一覧画面は既定で「有効なもののみ」を表示し、絞り込み条件で「無効のみ／すべて」に切り替える
 * （spec S4）。この3択の判定を各コントローラーへ書き写さないためのスコープ。
 *
 * is_activeを持たないマスタ（customer_delivery_addresses / prices / inventories）には適用しない。
 *
 * 003でUserにも適用した（伝票の担当者セレクトが最初の利用箇所。003 issues Q1）。ただしユーザー一覧の
 * 絞り込みはis_activeを1/0/未指定で受け取る独自の形のため、Userでは scopeActiveStatus() を使わず
 * scopeSelectable() だけを使う（担当者フラグの条件を足したUser::scopeSelectableStaff()経由）。
 *
 * @mixin \Illuminate\Database\Eloquent\Model
 */
trait HasActiveFlag
{
    /**
     * @param  string|null  $status  'active'（既定） / 'inactive' / 'all'
     */
    public function scopeActiveStatus(Builder $query, ?string $status): Builder
    {
        return match ($status) {
            'all' => $query,
            'inactive' => $query->where($query->getModel()->getTable().'.is_active', false),
            default => $query->where($query->getModel()->getTable().'.is_active', true),
        };
    }

    /**
     * 他の画面から選択肢として出すときの絞り込み。
     *
     * 有効なものだけを出すが、既に紐づいている値が無効化されている場合は保存できなくなるため、
     * その1件だけは選択肢に残す（spec S4）。倉庫の所属拠点、ユーザーの所属拠点、価格の得意先・商品など
     * 複数の画面で同じ絞り込みが必要になるため共通化している。
     */
    public function scopeSelectable(Builder $query, ?int $currentId = null): Builder
    {
        $table = $query->getModel()->getTable();

        return $query->where(function (Builder $inner) use ($currentId, $table) {
            $inner->where("{$table}.is_active", true);

            if ($currentId !== null) {
                $inner->orWhere("{$table}.id", $currentId);
            }
        });
    }

    /**
     * scopeSelectable() の現在値が複数ある版（003で追加）。
     *
     * 伝票の明細は行ごとに商品を持つため、編集時に残すべき「現在値」が複数になる。
     * 画面の商品セレクトとサーバー側の検証の両方からこれを呼び、選択肢の範囲を必ず一致させる
     * （002のレビューRQ-2で、画面と検証の範囲がずれた不整合が見つかっている）。
     *
     * @param  array<int, int>  $currentIds
     */
    public function scopeSelectableIncluding(Builder $query, array $currentIds): Builder
    {
        $table = $query->getModel()->getTable();

        return $query->where(function (Builder $inner) use ($currentIds, $table) {
            $inner->where("{$table}.is_active", true);

            if ($currentIds !== []) {
                $inner->orWhereIn("{$table}.id", $currentIds);
            }
        });
    }
}
