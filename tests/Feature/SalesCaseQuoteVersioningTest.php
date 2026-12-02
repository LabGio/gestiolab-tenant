<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Quote;
use App\Models\SalesCase;
use App\Services\TenantContext;
use Database\Factories\ProductCategoryFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\LegacyBusinessTestCase as TestCase;

class SalesCaseQuoteVersioningTest extends TestCase
{
    use RefreshDatabase;

    public function test_agent_updates_create_new_quote_versions_for_sales_cases(): void
    {
        $agent = $this->createAgent();
        $customer = Customer::factory()->create();
        ProductCategoryFactory::new()->create();
        $product = Product::factory()->create([
            'is_active' => true,
            'selling_price' => 125.50,
            'vat_rate' => 22,
        ]);

        $salesCase = SalesCase::query()->create([
            'customer_id' => $customer->id,
            'agent_id' => $agent->id,
            'product_id' => $product->id,
            'title' => 'Preventivo impianto pilota',
            'status' => SalesCase::STATUS_ACCEPTED,
            'priority' => 'media',
            'accepted_at' => now(),
        ]);

        $this->actingAs($agent, 'agent')
            ->post(route('sa.sales-cases.quotes.store', $salesCase), $this->quotePayload($customer, $product, 'draft', 2, 251.00))
            ->assertRedirect(route('sa.sales-cases.show', $salesCase))
            ->assertSessionHas('success');

        $salesCase->refresh();
        $initialQuote = Quote::query()->where('sales_case_id', $salesCase->id)->sole();

        $this->assertSame(1, $initialQuote->version_number);
        $this->assertSame($initialQuote->id, $salesCase->current_quote_id);

        $this->actingAs($agent, 'agent')
            ->patch(
                route('sa.sales-cases.quotes.update', [$salesCase, $initialQuote]),
                $this->quotePayload($customer, $product, 'sent', 3, 376.50, $initialQuote->quote_date->toDateString())
            )
            ->assertRedirect(route('sa.sales-cases.show', $salesCase))
            ->assertSessionHas('success');

        $salesCase->refresh();
        $quotesAfterFirstUpdate = Quote::query()->where('sales_case_id', $salesCase->id)->orderBy('version_number')->get();

        $this->assertCount(2, $quotesAfterFirstUpdate);
        $this->assertSame([1, 2], $quotesAfterFirstUpdate->pluck('version_number')->all());

        $secondVersion = $quotesAfterFirstUpdate->last();
        $this->assertSame($initialQuote->id, $secondVersion->parent_quote_id);
        $this->assertSame($secondVersion->id, $salesCase->current_quote_id);
        $this->assertNotSame($initialQuote->quote_number, $secondVersion->quote_number);

        $initialQuote->refresh();
        $this->assertSame('draft', $initialQuote->status);
        $this->assertSame('251.00', $initialQuote->total);

        $this->actingAs($agent, 'agent')
            ->patch(
                route('sa.sales-cases.quotes.update', [$salesCase, $initialQuote]),
                $this->quotePayload($customer, $product, 'draft', 4, 502.00, $initialQuote->quote_date->toDateString())
            )
            ->assertRedirect(route('sa.sales-cases.show', $salesCase))
            ->assertSessionHas('success');

        $salesCase->refresh();
        $quotesAfterSecondUpdate = Quote::query()->where('sales_case_id', $salesCase->id)->orderBy('version_number')->get();

        $this->assertCount(3, $quotesAfterSecondUpdate);
        $this->assertSame([1, 2, 3], $quotesAfterSecondUpdate->pluck('version_number')->all());

        $thirdVersion = $quotesAfterSecondUpdate->last();
        $this->assertSame($initialQuote->id, $thirdVersion->parent_quote_id);
        $this->assertSame($thirdVersion->id, $salesCase->current_quote_id);
        $this->assertSame('draft', $thirdVersion->status);
        $this->assertSame('502.00', $thirdVersion->total);
    }

    /**
     * @return array<string,mixed>
     */
    private function quotePayload(Customer $customer, Product $product, string $status, int $quantity, float $total, ?string $quoteDate = null): array
    {
        $price = (float) $product->selling_price;
        $subtotal = round($price * $quantity, 2);

        return [
            'customer_name' => $customer->company_name,
            'quote_date' => $quoteDate ?? now()->toDateString(),
            'total' => number_format($total, 2, '.', ''),
            'status' => $status,
            'items' => [[
                'product_id' => $product->id,
                'description' => 'Versione preventivo per pratica',
                'sku' => $product->sku,
                'barcode' => $product->barcode,
                'quantity' => number_format($quantity, 3, '.', ''),
                'price' => number_format($price, 2, '.', ''),
                'vat_rate' => (float) $product->vat_rate,
                'subtotal' => number_format($subtotal, 2, '.', ''),
            ]],
        ];
    }

    private function createAgent(): Agent
    {
        $agent = new Agent([
            'name' => 'Agente Versioni',
            'email' => 'versioni.agent@example.test',
            'password' => Hash::make('Password!123'),
            'is_active' => true,
        ]);
        $agent->tenant()->associate(app(TenantContext::class)->current());
        $agent->save();

        return $agent;
    }
}
