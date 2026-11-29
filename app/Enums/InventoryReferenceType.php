<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * 在庫の履歴がどの伝票から発生したか（inventory_transactions.reference_type。004a design.html S3）。
 *
 * reference_type と reference_id の組で起因となった伝票を追跡する。
 * 1・2・7 は 004b（受注の引当・出荷・返品）が使う。値と意味を変えないこと（004a 横断注意）。
 */
enum InventoryReferenceType: int
{
    use HasOptions;

    case Order = 1;
    case Shipment = 2;
    case Adjustment = 3;
    case Receipt = 4;
    case Transfer = 5;
    case Stocktake = 6;
    case SalesReturn = 7;

    public function label(): string
    {
        return match ($this) {
            self::Order => '受注',
            self::Shipment => '出荷',
            // 002 では「棚卸調整」だった。棚卸は 6 を使い、3 は在庫調整の伝票を指す（004a S3）。
            self::Adjustment => '在庫調整',
            self::Receipt => '入庫',
            self::Transfer => '移動',
            self::Stocktake => '棚卸',
            self::SalesReturn => '返品',
        };
    }

    /**
     * 関連元の伝票のモデル（番号を引くため）。在庫詳細・ロット詳細の履歴で番号のリンクになる（InventoryReferenceLinks）。
     * 番号の列は伝票のモデルの documentNumberColumn()（HasDocumentNumber）から取る。
     * 入庫・在庫調整・移動・棚卸は 004a の各フェーズで、受注・出荷・返品は 004b で足した（004b design.html S6）。
     *
     * @return class-string<\Illuminate\Database\Eloquent\Model>|null
     */
    public function documentModel(): ?string
    {
        return match ($this) {
            self::Receipt => \App\Models\InventoryReceipt::class,
            self::Adjustment => \App\Models\InventoryAdjustment::class,
            self::Transfer => \App\Models\InventoryTransfer::class,
            self::Stocktake => \App\Models\Stocktake::class,
            self::Order => \App\Models\Order::class,
            self::Shipment => \App\Models\Shipment::class,
            self::SalesReturn => \App\Models\ReturnSlip::class,
        };
    }

    /**
     * 関連元の伝票の詳細画面のルート名。documentModel() と対で足す。
     */
    public function documentRouteName(): ?string
    {
        return match ($this) {
            self::Receipt => 'inventory-receipts.show',
            self::Adjustment => 'inventory-adjustments.show',
            self::Transfer => 'inventory-transfers.show',
            self::Stocktake => 'stocktakes.show',
            self::Order => 'orders.show',
            self::Shipment => 'shipments.show',
            self::SalesReturn => 'returns.show',
        };
    }
}
