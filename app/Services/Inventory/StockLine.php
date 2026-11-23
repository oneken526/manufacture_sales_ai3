<?php

namespace App\Services\Inventory;

use App\Support\Decimal;
use LogicException;

/**
 * 在庫を動かすサービスへ渡す1行（倉庫・商品・ロット・符号付きの数）。
 *
 * quantity は在庫の行の数を「いくつ動かすか」の符号付きの増減（＋は増やす、−は減らす）。
 * 伝票の明細の数（プラス）から作るときは、呼び出し側が increase()／decrease() で向きを決める。
 * 数は float を通さず、小数2桁の十進表記の文字列で持つ（design.html S2）。
 *
 * expectedActual は棚卸の確定だけが使う「帳簿の数」。ロックしたあとの今の実在庫がこれと一致することを
 * サービスが確かめる（違えば不具合として巻き戻す。design.html S8）。
 */
final class StockLine
{
    public readonly string $quantity;

    public readonly ?string $expectedActual;

    public function __construct(
        public readonly int $warehouseId,
        public readonly int $productId,
        public readonly ?int $lotId,
        string $quantity,
        ?string $expectedActual = null,
    ) {
        $this->quantity = bcadd(Decimal::assert($quantity, '在庫の増減'), '0', 2);

        if (bccomp($this->quantity, '0', 2) === 0) {
            throw new LogicException('在庫を動かす数が0の行は渡せません。');
        }

        $this->expectedActual = $expectedActual === null ? null : bcadd(Decimal::assert($expectedActual, '帳簿の数'), '0', 2);
    }

    /**
     * 数を増やす行（入庫・移動入庫・調整の増など）。$quantity はプラスの数。
     */
    public static function increase(int $warehouseId, int $productId, ?int $lotId, string $quantity): self
    {
        return new self($warehouseId, $productId, $lotId, self::positive($quantity));
    }

    /**
     * 数を減らす行（移動出庫・調整の減など）。$quantity はプラスの数で、符号はここで付ける。
     */
    public static function decrease(int $warehouseId, int $productId, ?int $lotId, string $quantity): self
    {
        return new self($warehouseId, $productId, $lotId, bcmul(self::positive($quantity), '-1', 2));
    }

    /**
     * 在庫の行を見分けるキー（倉庫・商品・ロット。ロット無しは0。inventories の UNIQUE と同じ組み合わせ）。
     */
    public function key(): string
    {
        return self::keyOf($this->warehouseId, $this->productId, $this->lotId);
    }

    public static function keyOf(int $warehouseId, int $productId, ?int $lotId): string
    {
        return $warehouseId.'-'.$productId.'-'.($lotId ?? 0);
    }

    public function sign(): int
    {
        return bccomp($this->quantity, '0', 2);
    }

    private static function positive(string $quantity): string
    {
        $value = bcadd(Decimal::assert($quantity, '在庫の増減'), '0', 2);

        if (bccomp($value, '0', 2) <= 0) {
            throw new LogicException('increase()／decrease() にはプラスの数を渡してください: '.$quantity);
        }

        return $value;
    }
}
