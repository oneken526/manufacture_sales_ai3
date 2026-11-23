<?php

namespace App\Services\Inventory;

use App\Models\Lot;
use App\Models\Product;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use LogicException;

/**
 * 入庫（と棚卸で足した行）のロットを決める（004a design.html S5 / D3）。
 *
 * - ロット番号が空なら {入庫日YYYYMMDD}-{連番3桁} を商品ごと・入庫日ごとに振って作る（例 20261115-001）。
 * - 番号があれば、同じ商品の登録済みのロットを使う（追加の入荷）。無ければ作る。
 * - 作るときは最初の入庫日＝伝票の日付。作成は HasHistoryLog で h_lots に1行残る。
 *
 * 期限・製造日の食い違い（登録済みのロット）や期限の必須は、保存の前に FormRequest が確かめる（existingLot() を使う）。
 * ここは決めて作るだけ。呼び出し側のトランザクションの中で呼ぶ。
 *
 * 自動の番号は「その日のその商品の既存の自動番号の最大＋1」。同時に同じ商品を同じ日に入庫すると重なりうるが、
 * UNIQUE(product_id, lot_no) が弾き、呼び出し側が登録全体を1回だけやり直す（isDuplicateLotNumber()。003 の採番と同じ考え方）。
 */
class LotResolver
{
    /** ロット番号に使える文字（半角の英数字と - _ / .）。 */
    public const LOT_NO_PATTERN = '/^[A-Za-z0-9\-_\/.]+$/';

    public const LOT_NO_MAX_LENGTH = 50;

    /** 自動の番号の連番の桁数（1日・1商品あたり999件まで）。 */
    private const SEQUENCE_DIGITS = 3;

    /**
     * ロットを決める（無ければ作る）。ロット管理しない商品には呼ばない。
     *
     * $lotNo は前後の空白を取り除いた値（空なら自動で振る）。$expiryDate / $manufacturedDate は Y-m-d か null。
     * 登録済みのロットを使うときは、期限・製造日を書き換えない（訂正はロット詳細で行う）。
     */
    public function resolve(
        Product $product,
        ?string $lotNo,
        ?string $expiryDate,
        ?string $manufacturedDate,
        CarbonInterface $receivedDate,
    ): Lot {
        if (! $product->is_lot_managed) {
            throw new LogicException(sprintf('ロット管理しない商品（%s）のロットは決められません。', $product->code));
        }

        $lotNo = $lotNo === null ? '' : trim($lotNo);

        if ($lotNo !== '') {
            $existing = self::existingLot($product->getKey(), $lotNo);

            if ($existing !== null) {
                return $existing;
            }
        } else {
            $lotNo = $this->nextAutoNumber($product, $receivedDate);
        }

        $lot = new Lot;
        $lot->company_id = $product->company_id;
        $lot->product_id = $product->getKey();
        $lot->lot_no = $lotNo;
        $lot->expiry_date = $expiryDate;
        $lot->manufactured_date = $manufacturedDate;
        $lot->first_received_date = $receivedDate->format('Y-m-d');
        $lot->save();

        return $lot;
    }

    /**
     * 同じ商品の登録済みのロット（無ければ null）。FormRequest の食い違いの確認と resolve() が使う。
     */
    public static function existingLot(int $productId, string $lotNo): ?Lot
    {
        return Lot::query()->where('product_id', $productId)->where('lot_no', trim($lotNo))->first();
    }

    /**
     * ロット番号の重複による一意制約違反か。呼び出し側が登録全体を1回だけやり直すかの判定に使う。
     */
    public static function isDuplicateLotNumber(QueryException $exception): bool
    {
        return (string) $exception->getCode() === '23000'
            && str_contains($exception->getMessage(), 'lots_product_id_lot_no_unique');
    }

    /**
     * その日のその商品の自動番号の最大＋1（{YYYYMMDD}-{連番3桁}）。手で入れた同じ形の番号も数える（重ならないように）。
     */
    private function nextAutoNumber(Product $product, CarbonInterface $receivedDate): string
    {
        $prefix = $receivedDate->format('Ymd').'-';

        $max = Lot::query()
            ->where('product_id', $product->getKey())
            ->where('lot_no', 'like', $prefix.'%')
            ->pluck('lot_no')
            ->map(fn (string $lotNo) => preg_match('/^'.preg_quote($prefix, '/').'(\d{'.self::SEQUENCE_DIGITS.'})$/', $lotNo, $m) === 1 ? (int) $m[1] : 0)
            ->max() ?? 0;

        if ($max + 1 > (10 ** self::SEQUENCE_DIGITS) - 1) {
            throw new LogicException(sprintf('ロット番号の自動の連番が上限に達しました（%s、商品 %s）。', $prefix, $product->code));
        }

        return $prefix.str_pad((string) ($max + 1), self::SEQUENCE_DIGITS, '0', STR_PAD_LEFT);
    }
}
