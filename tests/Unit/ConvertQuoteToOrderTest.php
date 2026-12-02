<?php

namespace Tests\Unit;

use App\Models\Order;
use App\Models\Product;
use App\Models\Quote;
use App\Models\QuoteItem;
use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantContext;
use App\Services\ConvertQuoteToOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ConvertQuoteToOrderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $tenant = Tenant::create(['name' => 'Azienda quote test', 'status' => Tenant::STATUS_ACTIVE]);
        $account = User::factory()->create(['tenant_id' => $tenant->id]);
        $this->actingAs($account);
        app(TenantContext::class)->resolveForGuard('web');
    }

    public function test_it_throws_if_quote_is_not_accepted(): void
    {
        $quote = Quote::factory()->create(['status' => 'sent']);

        $this->expectException(ValidationException::class);

        app(ConvertQuoteToOrder::class)->execute($quote);
    }

    public function test_it_creates_order_and_converts_quote(): void
    {
        $quote = Quote::factory()->create(['status' => 'accepted']);

        $productA = Product::factory()->create(['selling_price' => 10.00]);
        $productB = Product::factory()->create(['selling_price' => 5.00]);

        QuoteItem::factory()->create([
            'quote_id' => $quote->id,
            'product_id' => $productA->id,
            'quantity' => 2,
            'price' => 10.00,
            'subtotal' => 20.00,
            'vat_rate' => 22.00,
        ]);

        QuoteItem::factory()->create([
            'quote_id' => $quote->id,
            'product_id' => $productB->id,
            'quantity' => 3,
            'price' => 5.00,
            'subtotal' => 15.00,
            'vat_rate' => 22.00,
        ]);

        $order = app(ConvertQuoteToOrder::class)->execute($quote->fresh('items'));

        $this->assertInstanceOf(Order::class, $order);
        $this->assertDatabaseHas('orders', ['quote_id' => $quote->id]);
        $this->assertCount(2, $order->items);

        $quote->refresh();
        $this->assertEquals('converted', $quote->status);

        $order->refresh();
        $this->assertEquals(35.00, (float) $order->total);
    }

    public function test_it_throws_if_order_already_exists(): void
    {
        $quote = Quote::factory()->create(['status' => 'accepted']);
        Order::factory()->create(['quote_id' => $quote->id, 'customer_id' => $quote->customer_id]);

        $this->expectException(ValidationException::class);

        app(ConvertQuoteToOrder::class)->execute($quote);
    }
}
