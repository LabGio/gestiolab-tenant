<?php

namespace Tests\Unit;

use App\Models\Product;
use App\Models\ReceivedInvoice;
use App\Models\ReceivedInvoiceLine;
use App\Models\Supplier;
use App\Models\SupplierProductAlias;
use App\Models\SupplierUnmatchedProduct;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ProductMatchingService;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductMatchingServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $tenant = Tenant::create(['name' => 'Azienda matching test', 'status' => Tenant::STATUS_ACTIVE]);
        $account = User::factory()->create(['tenant_id' => $tenant->id]);
        $this->actingAs($account);
        app(TenantContext::class)->resolveForGuard('web');
    }

    public function test_exact_alias_matching_increments_confidence_and_updates_last_used(): void
    {
        $supplier = Supplier::factory()->create();
        $product = Product::factory()->create();

        $alias = SupplierProductAlias::query()->create([
            'supplier_id' => $supplier->id,
            'alias_description' => 'cavo usb-c 1m',
            'product_id' => $product->id,
            'confidence' => 10.00,
            'last_used_at' => null,
        ]);

        [$invoice, $line] = $this->makeInvoiceLine($supplier, '  Cavo   USB-C  1m  ');
        $matched = app(ProductMatchingService::class)->matchReceivedInvoiceLine($invoice, $line);

        $this->assertTrue($matched->matched);
        $this->assertSame($product->id, $matched->productId);
        $this->assertSame(ReceivedInvoiceLine::MATCH_STRATEGY_SUPPLIER_DESCRIPTION_ALIAS, $matched->strategy);

        $alias->refresh();
        $this->assertNotNull($alias->last_used_at);
        $this->assertEquals(11.00, (float) $alias->confidence);
    }

    public function test_fuzzy_matching_above_threshold_suggests_product_without_creating_alias(): void
    {
        \App\Models\TenantFatturapaSettings::current()->update(['product_match_threshold' => 80]);

        $supplier = Supplier::factory()->create();
        $product = Product::factory()->create([
            'name' => 'Dell XPS 13 Laptop',
            'description' => null,
        ]);

        [$invoice, $line] = $this->makeInvoiceLine($supplier, 'DELL XPS 13 LAPTOP 2025');
        $matched = app(ProductMatchingService::class)->matchReceivedInvoiceLine($invoice, $line);

        $this->assertFalse($matched->matched);
        $this->assertSame($product->id, $matched->productId);
        $this->assertSame(ReceivedInvoiceLine::MATCH_STRATEGY_FUZZY_SUGGESTION, $matched->strategy);
        $this->assertGreaterThanOrEqual(80, $matched->confidence);
        $this->assertLessThan(100, $matched->confidence);
        $this->assertFalse($matched->shouldPersistAlias);
        $this->assertNull($line->fresh()->product_id);

        $this->assertDatabaseMissing('supplier_product_aliases', [
            'supplier_id' => $supplier->id,
            'product_id' => $product->id,
            'alias_description' => 'dell xps 13 laptop 2025',
        ]);
    }

    public function test_fuzzy_matching_below_threshold_records_unmatched_without_suggestion(): void
    {
        \App\Models\TenantFatturapaSettings::current()->update(['product_match_threshold' => 95]);

        $supplier = Supplier::factory()->create();
        $product = Product::factory()->create([
            'name' => 'zzzzzzzzzz extra component lengthy',
            'description' => null,
        ]);

        [$invoice, $line] = $this->makeInvoiceLine($supplier, 'zzzzzzzzzz');
        $svc = app(ProductMatchingService::class);
        $matched = $svc->matchReceivedInvoiceLine($invoice, $line);

        $this->assertFalse($matched->matched);
        $this->assertNull($matched->productId);
        $this->assertSame(ReceivedInvoiceLine::MATCH_STRATEGY_NONE, $matched->strategy);

        $this->assertDatabaseHas('supplier_unmatched_products', [
            'supplier_id' => $supplier->id,
            'description' => 'zzzzzzzzzz',
            'occurrences' => 1,
        ]);

        $svc->matchReceivedInvoiceLine($invoice, $line);
        $row = SupplierUnmatchedProduct::query()
            ->where('supplier_id', $supplier->id)
            ->where('description', 'zzzzzzzzzz')
            ->first();

        $this->assertNotNull($row);
        $this->assertSame(2, (int) $row->occurrences);

        \App\Models\TenantFatturapaSettings::current()->update(['product_match_threshold' => 10]);
        $suggestion = $svc->matchReceivedInvoiceLine($invoice, $line);
        $this->assertFalse($suggestion->matched);
        $this->assertSame($product->id, $suggestion->productId);
        $this->assertGreaterThanOrEqual(10, $suggestion->confidence);
        $this->assertLessThan(95, $suggestion->confidence);
    }

    public function test_confirm_match_creates_alias_and_clears_unmatched(): void
    {
        $supplier = Supplier::factory()->create();
        $product = Product::factory()->create();

        SupplierUnmatchedProduct::record($supplier->id, 'monitor 24 pollici', ['a' => 'b']);
        $this->assertDatabaseHas('supplier_unmatched_products', [
            'supplier_id' => $supplier->id,
            'description' => 'monitor 24 pollici',
        ]);

        $svc = app(ProductMatchingService::class);
        $svc->confirmMatch($supplier->id, '  Monitor  24  pollici  ', $product->id);

        $this->assertDatabaseHas('supplier_product_aliases', [
            'supplier_id' => $supplier->id,
            'product_id' => $product->id,
            'alias_description' => 'monitor 24 pollici',
        ]);

        $this->assertDatabaseMissing('supplier_unmatched_products', [
            'supplier_id' => $supplier->id,
            'description' => 'monitor 24 pollici',
        ]);
    }

    public function test_fuzzy_threshold_is_specific_to_each_company(): void
    {
        app(TenantContext::class)->clear();
        $a = Tenant::create(['name' => 'A', 'status' => Tenant::STATUS_ACTIVE]);
        $b = Tenant::create(['name' => 'B', 'status' => Tenant::STATUS_ACTIVE]);
        $a->fatturapaSettings()->update(['product_match_threshold' => 10]);
        $b->fatturapaSettings()->update(['product_match_threshold' => 95]);

        foreach ([[$a, true], [$b, false]] as [$tenant, $suggested]) {
            app(TenantContext::class)->runForJob($tenant->id, function () use ($suggested): void {
                $supplier = Supplier::factory()->create();
                $product = Product::factory()->create([
                    'name' => 'zzzzzzzzzz extra component lengthy', 'description' => null,
                ]);
                [$invoice, $line] = $this->makeInvoiceLine($supplier, 'zzzzzzzzzz');
                $result = app(ProductMatchingService::class)->matchReceivedInvoiceLine($invoice, $line);
                $this->assertSame($suggested ? $product->id : null, $result->productId);
            });
        }
    }

    private function makeInvoiceLine(Supplier $supplier, string $description): array
    {
        $invoice = ReceivedInvoice::create([
            'supplier_id' => $supplier->id,
            'fatturapa_key' => 'TEST-MATCH-' . $supplier->id,
            'invoice_number' => 'TEST-001',
            'invoice_date' => '2026-01-01',
            'supplier_name' => 'Fornitore test',
            'total' => 100,
            'xml_file_path' => 'fatturapa/test.xml',
            'xml_file_name' => 'test.xml',
            'status' => ReceivedInvoice::STATUS_RECEIVED,
        ]);

        $line = ReceivedInvoiceLine::create([
            'received_invoice_id' => $invoice->id,
            'source_hash' => 'line-hash',
            'line_no' => 1,
            'descrizione' => $description,
            'imponibile' => 100,
        ]);

        return [$invoice, $line];
    }
}
