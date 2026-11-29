<?php

namespace Tests\Feature\Fulfillment\Concerns;

use App\Enums\DetailType;
use App\Enums\OrderStatus;
use App\Enums\RoundingMethod;
use App\Enums\TaxCategory;
use App\Models\Customer;
use App\Models\Inventory;
use App\Models\InventoryAllocation;
use App\Models\Lot;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\Product;
use App\Models\Warehouse;
use App\Services\Inventory\StockLine;
use App\Services\Inventory\StockMovementService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Inventory\Concerns\CreatesInventoryFixtures;

/**
 * 004b の Feature テストの共通の準備（得意先・受注・在庫）。004a の CreatesInventoryFixtures に乗る。
 *
 * 受注は画面を通さずに作る（受注の入力・確定は 003 の画面のテスト＝Dusk が確かめる）。在庫は在庫を動かすサービスの入庫で入れる。
 */
trait CreatesFulfillmentFixtures
{
    use CreatesInventoryFixtures;

    protected Customer $customer;

    protected function makeCustomer(string $code = 'C0001', ?Warehouse $defaultWarehouse = null): Customer
    {
        $customer = new Customer;
        $customer->company_id = $this->companyId;
        $customer->code = $code;
        $customer->name = '株式会社アルファ商事';
        $customer->rounding_method = RoundingMethod::Round;
        $customer->is_group_company = false;
        $customer->is_active = true;
        $customer->default_warehouse_id = $defaultWarehouse?->id;
        $customer->save();

        return $customer;
    }

    /**
     * 受注を作る。$lines は [商品, 出荷倉庫, 数量] の並び（行番号は並びの順）。区分2・3 の行は [null, null, null, DetailType]。
     *
     * @param  array<int, array{0: Product|null, 1: Warehouse|null, 2: string|null, 3?: DetailType}>  $lines
     */
    protected function makeOrder(array $lines, OrderStatus $status = OrderStatus::Confirmed, ?string $deliveryDate = '2026-12-10', string $orderDate = '2026-11-20', ?string $number = null): Order
    {
        static $sequence = 0;
        $sequence++;

        $order = new Order;
        $order->forceFill([
            'company_id' => $this->companyId,
            'order_no' => $number ?? sprintf('SO202611%04d', $sequence),
            'customer_id' => $this->customer->id,
            'staff_id' => $this->user->id,
            'order_date' => $orderDate,
            'delivery_date' => $deliveryDate,
            'status' => $status,
            'subtotal_amount' => '0',
            'tax_amount' => '0',
            'total_amount' => '0',
            'version' => 1,
        ]);
        $order->save();

        foreach (array_values($lines) as $index => $line) {
            [$product, $warehouse, $quantity] = $line;
            $type = $line[3] ?? DetailType::Product;

            $detail = new OrderDetail;
            $detail->forceFill([
                'order_id' => $order->id,
                'line_no' => $index + 1,
                'detail_type' => $type,
                'product_id' => $product?->id,
                'warehouse_id' => $warehouse?->id,
                'product_name' => $product?->name ?? 'お付き合い値引き',
                'unit' => $product?->unit,
                'quantity' => $type === DetailType::Product ? $quantity : ($type === DetailType::Discount ? '1' : '0'),
                'unit_price' => $type === DetailType::Discount ? '-100' : '100',
                'discount_amount' => '0',
                'amount' => '0',
                'tax_category' => $type === DetailType::Note ? null : TaxCategory::Standard,
                'tax_rate' => $type === DetailType::Note ? null : '0.1000',
            ]);
            $detail->save();
        }

        return $order->refresh();
    }

    protected function receiveStock(Warehouse $warehouse, Product $product, ?Lot $lot, string $quantity): void
    {
        DB::transaction(fn () => app(StockMovementService::class)->receive(
            [StockLine::increase($warehouse->id, $product->id, $lot?->id, $quantity)],
            1,
            CarbonImmutable::now()
        ));
    }

    protected function stockOf(Warehouse $warehouse, Product $product, ?Lot $lot = null): Inventory
    {
        return Inventory::query()
            ->where('warehouse_id', $warehouse->id)
            ->where('product_id', $product->id)
            ->where('lot_key', $lot?->id ?? 0)
            ->firstOrFail();
    }

    /**
     * 3つの数が一致していることを確かめる：受注明細の引当数＝その明細の引当の行の合計、在庫の行の引当残数＝その在庫の行を指す引当の行の合計（S5）。
     */
    protected function assertAllocationTotalsAgree(): void
    {
        foreach (OrderDetail::query()->where('detail_type', DetailType::Product->value)->get() as $detail) {
            $sum = bcadd((string) InventoryAllocation::query()->where('order_detail_id', $detail->id)->sum('quantity'), '0', 2);
            $this->assertSame($sum, (string) $detail->allocated_quantity, "受注明細 {$detail->id} の引当数と引当の行の合計");
        }

        foreach (Inventory::query()->get() as $inventory) {
            $sum = bcadd((string) InventoryAllocation::query()->where('inventory_id', $inventory->id)->sum('quantity'), '0', 2);
            $this->assertSame($sum, (string) $inventory->allocated_quantity, "在庫の行 {$inventory->id} の引当残数と引当の行の合計");
        }

        // 004a D13：実在庫は区分1・2・5〜9、引当残数は区分3・4 の合計で再現できる。
        foreach (Inventory::query()->get() as $inventory) {
            $actual = bcadd((string) $inventory->transactions()->whereNotIn('transaction_type', [3, 4])->sum('quantity'), '0', 2);
            $allocated = bcadd((string) $inventory->transactions()->whereIn('transaction_type', [3, 4])->sum('quantity'), '0', 2);
            $this->assertSame($actual, (string) $inventory->actual_quantity, "在庫の行 {$inventory->id} の実在庫の足し上げ");
            $this->assertSame($allocated, (string) $inventory->allocated_quantity, "在庫の行 {$inventory->id} の引当残数の足し上げ");
        }
    }
}
