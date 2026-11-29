<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * 受注のステータス（003 design.html S4 で作り、004b design.html S2 で作り直した）。
 *
 * 004b で受注の状態を「ステータス（この enum）／引当状況（OrderAllocationStatus）／出荷状況（OrderShipmentStatus）」の
 * 3つに分けた（D3）。旧「3 引当済」「4 一部出荷」は case ごと消し、番号は欠番にする（D14。保存済みの値は 1・2・6 だけで、
 * 番号を振り直すと受注・ステータスの履歴・テスト・検証用のデータの移行が要るため）。5 は旧「出荷完了」を置き換える「完了」。
 *
 * 遷移表（design.html S2）：
 *   1 → 2 受注確定（003）／1 → 6 キャンセル（003）
 *   2 → 1 作成中へ戻す／2 → 6 キャンセル … 出荷が始まる前だけ。引当は自動で外す（App\Services\Fulfillment\OrderReverter）
 *   2 → 5 出荷確定・打ち切りで受注残が0になったとき（自動）
 *   5 → 2 出荷確定の取り消しで受注残が0でなくなったとき（自動）
 * 自動の遷移は受注の進み具合の決め直し（App\Services\Fulfillment\OrderProgress）が OrderStatusService を通して行う。
 *
 * 確定済みの受注を編集するには、いったん2→1で作成中へ戻す（003 D12）。受注確定のまま内容を書き換えられる設計にはしない。
 */
enum OrderStatus: int
{
    use HasOptions;

    case Draft = 1;
    case Confirmed = 2;
    case Completed = 5;
    case Cancelled = 6;

    public function label(): string
    {
        return match ($this) {
            self::Draft => '作成中',
            self::Confirmed => '受注確定',
            self::Completed => '完了',
            self::Cancelled => 'キャンセル',
        };
    }

    /**
     * 自状態から遷移できる状態の一覧（004b design.html S2 の遷移表）。
     *
     * @return array<int, self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Draft => [self::Confirmed, self::Cancelled],
            self::Confirmed => [self::Draft, self::Completed, self::Cancelled],
            self::Completed => [self::Confirmed],
            self::Cancelled => [],
        };
    }

    /**
     * 画面（受注詳細のボタン）から動かせる遷移か。1→2・1→6・2→1・2→6 だけ（004b design.html S2）。
     * 完了との行き来（2→5・5→2）は受注の進み具合の決め直しが自動で行う。
     */
    public function allowsManualTransitionTo(self $to): bool
    {
        if ($this === self::Completed || $to === self::Completed) {
            return false;
        }

        return $this->canTransitionTo($to);
    }

    /**
     * 指定の状態へ遷移できるか。
     *
     * 同一状態への遷移はfalse（ステータス変更操作として意味を持たないため）。
     */
    public function canTransitionTo(self $to): bool
    {
        return in_array($to, $this->allowedTransitions(), true);
    }
}
