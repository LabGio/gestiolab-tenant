<?php

namespace Tests\Unit;

use App\Models\Ddt;
use App\Models\DdtItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderItemShippingQuantitiesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $tenant = Tenant::create(['name' => 'Azienda shipping test', 'status' => Tenant::STATUS_ACTIVE]);
        $account = User::factory()->create(['tenant_id' => $tenant->id]);
        $this->actingAs($account);
        app(TenantContext::class)->resolveForGuard('web');
    }

    public function test_shipped_and_remaining_quantity_are_calculated_from_ddt_items(): void
    {
        $product = Product::factory()->create(['selling_price' => 10.00]);
        $order = Order::factory()->create();

        /** @var OrderItem $orderItem */
        $orderItem = OrderItem::factory()->create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'quantity' => 10,
            'price' => 10.00,
            'subtotal' => 100.00,
            'vat_rate' => 22.00,
        ]);

        $ddt = Ddt::factory()->create(['order_id' => $order->id, 'customer_id' => $order->customer_id]);

        DdtItem::factory()->create([
            'ddt_id' => $ddt->id,
            'order_item_id' => $orderItem->id,
            'product_id' => $product->id,
            'quantity' => 4,
            'price' => 10.00,
            'vat_rate' => 22.00,
            'subtotal' => 40.00,
        ]);

        $orderItem->refresh();

        $this->assertEquals(4, $orderItem->shipped_quantity);
        $this->assertEquals(6, $orderItem->remaining_quantity);
    }

    public function test_remaining_quantity_never_goes_below_zero(): void
    {
        $product = Product::factory()->create(['selling_price' => 10.00]);
        $order = Order::factory()->create();

        $orderItem = OrderItem::factory()->create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'quantity' => 2,
            'price' => 10.00,
            'subtotal' => 20.00,
            'vat_rate' => 22.00,
        ]);

        $ddt = Ddt::factory()->create(['order_id' => $order->id, 'customer_id' => $order->customer_id]);

        DdtItem::factory()->create([
            'ddt_id' => $ddt->id,
            'order_item_id' => $orderItem->id,
            'product_id' => $product->id,
            'quantity' => 5,
            'price' => 10.00,
            'vat_rate' => 22.00,
            'subtotal' => 50.00,
        ]);

        $orderItem->refresh();

        $this->assertEquals(5, $orderItem->shipped_quantity);
        $this->assertEquals(0, $orderItem->remaining_quantity);
    }
}
