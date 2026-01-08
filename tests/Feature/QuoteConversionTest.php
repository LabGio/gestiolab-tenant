<?php

namespace Tests\Feature;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Models\User;
use App\Models\Quote;
use App\Models\QuoteItem;
use App\Models\Order;

class QuoteConversionTest extends TestCase
{
    use RefreshDatabase;

    public function test_order_created_when_quote_status_changes_to_accepted()
    {
        $user = User::factory()->create();

        $quote = Quote::factory()
            ->has(QuoteItem::factory()->count(2), 'items')
            ->create(['status' => 'sent']);

        $itemsPayload = $quote->items->map(function ($item) {
            return [
                'product_name' => $item->product->name,
                'quantity' => $item->quantity,
                'price' => $item->price,
                'subtotal' => $item->subtotal,
                'vat_rate' => $item->vat_rate,
            ];
        })->toArray();

        $response = $this->actingAs($user)->patch(route('quotes.update', $quote), [
            'customer_name' => $quote->customer->company_name,
            'quote_date' => $quote->quote_date->toDateString(),
            'total' => $quote->total,
            'status' => 'accepted',
            'items' => $itemsPayload,
        ]);

        $response->assertRedirect();

        $this->assertDatabaseHas('orders', [
            'quote_id' => $quote->id,
        ]);

        $order = Order::where('quote_id', $quote->id)->first();
        $this->assertNotNull($order);
        $this->assertEquals(2, $order->items()->count());
    }
}
