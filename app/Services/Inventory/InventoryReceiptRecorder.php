<?php

namespace App\Services\Inventory;

use App\Enums\InventoryDocumentStatus;
use App\Enums\InventoryReferenceType;
use App\Enums\ReceiptType;
use App\Exceptions\StockOperationException;
use App\Models\InventoryReceipt;
use App\Models\InventoryReceiptDetail;
use App\Models\Product;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * 入庫の登録と取り消し（004a design_receipt.html「操作と処理」）。
 *
 * 登録は saveWithDocumentNumber() を一番外のトランザクションにし、$afterSave の中でロットの決定 → 明細の保存 →
 * 在庫を動かすサービスの「入庫」の入口を呼ぶ。採番の重複は saveWithDocumentNumber() が1回やり直し、
 * ロット番号（自動の番号）の重複はここで登録全体を1回やり直す（design.html S5・003 S2 と同じ考え方）。
 *
 * コントローラーを細くし、在庫調整（AdjustmentRecorder）と同じ形にそろえるため、手順をここに置く。
 */
class InventoryReceiptRecorder
{
    public function __construct(
        private readonly StockMovementService $stock,
        private readonly LotResolver $lots,
    ) {}

    /**
     * 入庫を登録する。業務エラー（棚卸中・採番の重複が続いた）は StockOperationException で返し、何も残らない。
     *
     * @param  array<string, mixed>  $data  StoreInventoryReceiptRequest::validated()
     */
    public function register(array $data, int $companyId, int $userId): InventoryReceipt
    {
        $maxAttempts = 2;

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            $receipt = new InventoryReceipt;
            $receipt->company_id = $companyId;
            $receipt->receipt_date = $data['receipt_date'];
            $receipt->warehouse_id = (int) $data['warehouse_id'];
            $receipt->receipt_type = ReceiptType::from((int) $data['receipt_type']);
            $receipt->note = $data['note'] ?? null;
            $receipt->status = InventoryDocumentStatus::Registered;
            $receipt->created_by = $userId;
            $receipt->version = 1;

            try {
                $saved = $receipt->saveWithDocumentNumber(
                    CarbonImmutable::parse($data['receipt_date']),
                    fn (InventoryReceipt $saved) => $this->saveDetailsAndReceive($saved, $data['details'])
                );
            } catch (QueryException $exception) {
                if (! LotResolver::isDuplicateLotNumber($exception) || $attempt === $maxAttempts) {
                    throw LotResolver::isDuplicateLotNumber($exception)
                        ? StockOperationException::registrationConflict('ロット番号の採番が他の登録と重複しました。もう一度登録してください。')
                        : $exception;
                }

                continue;
            }

            if (! $saved) {
                throw StockOperationException::registrationConflict('入庫番号の採番が他の登録と重複しました。もう一度登録してください。');
            }

            return $receipt;
        }

        throw StockOperationException::registrationConflict('ロット番号の採番が他の登録と重複しました。もう一度登録してください。');
    }

    /**
     * 入庫を取り消す。取り消せないときは理由の文を返し、何も更新しない。取り消せたら null。
     *
     * 1つのトランザクションで：version を確かめて状態を取消済にする → 在庫を動かすサービスの「取り消し」の入口で
     * 入庫の履歴の逆向きの行を追記して実在庫を減らす。減らしたあとの有効在庫がマイナスになる・棚卸中なら全体を巻き戻す。
     */
    public function cancel(InventoryReceipt $receipt, int $version, int $userId): ?string
    {
        if (! $receipt->isCancellable()) {
            return 'この入庫はすでに取り消されています。';
        }

        $cutoffError = StocktakeCutoff::cancelError($receipt->warehouse, $receipt->created_at);

        if ($cutoffError !== null) {
            return $cutoffError;
        }

        try {
            return DB::transaction(function () use ($receipt, $version, $userId): ?string {
                $cancelledAt = CarbonImmutable::now();

                // 先に伝票の行を更新して（行ロックがかかる）、同じ伝票の取り消しが重なっても2回目は競合で止める。
                if (! $receipt->updateWithVersion([
                    'status' => InventoryDocumentStatus::Cancelled,
                    'cancelled_by' => $userId,
                    'cancelled_at' => $cancelledAt,
                ], $version)) {
                    return InventoryReceipt::CONFLICT_MESSAGE;
                }

                $this->stock->reverse(InventoryReferenceType::Receipt, $receipt->getKey(), $cancelledAt);

                return null;
            });
        } catch (StockOperationException $exception) {
            return $exception->getMessage();
        }
    }

    /**
     * 明細を保存し、在庫を増やす（saveWithDocumentNumber() の $afterSave。同じトランザクションの中）。
     *
     * @param  array<int, array<string, mixed>>  $details
     */
    private function saveDetailsAndReceive(InventoryReceipt $receipt, array $details): void
    {
        // validated() は規則の項目の順に行を組み立てるため（ロット番号を持つ行が先に来る）、送ったときの位置（キー）の順に並べ直す。
        ksort($details);

        $productIds = array_values(array_unique(array_map(fn (array $row) => (int) $row['product_id'], $details)));
        $products = Product::withTrashed()->whereIn('id', $productIds)->get()->keyBy('id');
        $lines = [];

        foreach (array_values($details) as $index => $row) {
            $product = $products->get((int) $row['product_id']);

            // ロット管理する商品の行だけロットを決める（しない商品の行はロットの欄を使わない）。
            $lot = $product->is_lot_managed
                ? $this->lots->resolve($product, $row['lot_no'] ?? null, $row['expiry_date'] ?? null, $row['manufactured_date'] ?? null, $receipt->receipt_date)
                : null;

            $quantity = bcadd((string) $row['quantity'], '0', 2);

            $detail = new InventoryReceiptDetail;
            $detail->inventory_receipt_id = $receipt->getKey();
            $detail->line_no = $index + 1;
            $detail->product_id = $product->getKey();
            $detail->lot_id = $lot?->getKey();
            $detail->quantity = $quantity;
            $detail->save();

            $lines[] = StockLine::increase($receipt->warehouse_id, $product->getKey(), $lot?->getKey(), $quantity);
        }

        $this->stock->receive($lines, $receipt->getKey(), StockMovementService::occurredAtOn($receipt->receipt_date));
    }
}
