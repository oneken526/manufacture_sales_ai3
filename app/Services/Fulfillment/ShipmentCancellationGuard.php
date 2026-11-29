<?php

namespace App\Services\Fulfillment;

use App\Models\Shipment;
use App\Services\Inventory\StocktakeCutoff;

/**
 * 出荷確定の取り消しができるか（004b design.html S7・S8、design_shipment.html「出荷確定の取り消し」）。
 *
 * 取り消せない条件をこの1か所にまとめる：
 *   - 取り消していない返品がある（先に返品を取り消す）
 *   - 最後に確定した棚卸の開始より前に確定した出荷（004a StocktakeCutoff::cancelError を確定日時で使う）
 *   - 請求済みの出荷（005 で足す。004b では常に通す。申し送り handover/005_invoice_payment/004b_S7_*）
 * 棚卸中の倉庫で止まるのは在庫を動かすサービスの中（ここでは見ない）。
 */
class ShipmentCancellationGuard
{
    /**
     * 取り消せない理由。取り消せれば null。出荷はロック済みであること（返品の登録と出荷の行で順番に並ぶため。S11）。
     */
    public function rejectReason(Shipment $shipment): ?string
    {
        if ($shipment->hasActiveReturns()) {
            return 'この出荷には取り消していない返品があるため、確定を取り消せません。先に返品を取り消してください。';
        }

        if ($shipment->confirmed_at !== null) {
            $cutoff = StocktakeCutoff::cancelError($shipment->warehouse, $shipment->confirmed_at);

            if ($cutoff !== null) {
                return $cutoff;
            }
        }

        // 005：請求済みの出荷は確定を取り消せない判定をここへ足す。

        return null;
    }
}
