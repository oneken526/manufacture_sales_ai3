<?php

namespace Tests\Feature\Fulfillment;

use App\Enums\PermissionCode;
use App\Models\Order;
use App\Models\Product;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Feature\Fulfillment\Concerns\CreatesFulfillmentFixtures;
use Tests\TestCase;

/**
 * 受注詳細の在庫引当・引当解除の経路（ルート・権限・結果の知らせ・受注詳細の表示。004b design_order.html「受注詳細」）。
 */
class OrderAllocationScreenTest extends TestCase
{
    use CreatesFulfillmentFixtures, RefreshDatabase;

    private Warehouse $warehouse;

    private Product $paper;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-24 10:00:00');

        $this->setUpCompanyAndUser([PermissionCode::OrderView, PermissionCode::AllocationExecute, PermissionCode::InventoryView]);
        $this->warehouse = $this->makeWarehouse('WH0001', '本社倉庫');
        $this->customer = $this->makeCustomer('C0001', $this->warehouse);
        $this->paper = $this->makeProduct('P0001', 'コピー用紙');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_allocate_and_release_from_order_detail(): void
    {
        $this->receiveStock($this->warehouse, $this->paper, null, '4');
        $order = $this->makeOrder([[$this->paper, $this->warehouse, '10']]);

        $this->get(route('orders.show', $order))->assertOk()->assertSee('在庫引当')->assertDontSee('引当の内訳');

        $this->post(route('orders.allocation.store', $order), ['version' => 1])
            ->assertRedirect(route('orders.show', $order))
            ->assertSessionHas('warning', '1 行を引き当てました。在庫が足りず、1 行に未引当が残っています（行 1：あと 6個）。');

        $this->get(route('orders.show', $order))->assertOk()->assertSee('引当の内訳')->assertSee('一部引当')->assertSee('引当解除');

        // 古い version の画面からの操作は競合で止まる。
        $this->post(route('orders.allocation.release', $order), ['version' => 1])
            ->assertSessionHas('error', Order::CONFLICT_MESSAGE.' 何も登録していません。');

        $this->post(route('orders.allocation.release', $order), ['version' => $order->refresh()->version])
            ->assertSessionHas('status', '引当を外しました（1 行）。');
        $this->assertSame('0.00', (string) $order->details()->value('allocated_quantity'));
    }

    public function test_allocation_requires_permission(): void
    {
        $other = $this->makeOrder([[$this->paper, $this->warehouse, '1']]);
        $viewer = \App\Models\User::withoutEvents(fn () => \App\Models\User::factory()->create(['company_id' => $this->companyId]));
        $this->grantPermissions($viewer, [PermissionCode::OrderView]);

        $this->actingAs($viewer)->get(route('orders.show', $other))->assertOk()->assertDontSee('在庫引当');
        $this->actingAs($viewer)->post(route('orders.allocation.store', $other), ['version' => 1])->assertForbidden();
    }
}
