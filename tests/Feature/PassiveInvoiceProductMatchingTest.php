<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ReceivedInvoice;
use App\Models\ReceivedInvoiceLine;
use App\Models\Supplier;
use App\Models\SupplierUnmatchedProduct;
use App\Models\User;
use App\Services\ProductMatchingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\LegacyBusinessTestCase as TestCase;

class PassiveInvoiceProductMatchingTest extends TestCase
{
    use RefreshDatabase;

    public function test_manual_selection_learns_supplier_description_and_code_aliases(): void
    {
        app(\App\Services\TenantContext::class)->current()->featureSettings->update(['accounting' => false]);

        $user = User::factory()->create();
        $supplier = Supplier::factory()->create();
        $product = Product::factory()->create([
            'sku' => 'INT-001',
            'barcode' => '8001234567890',
        ]);

        $invoice = ReceivedInvoice::create([
            'supplier_id' => $supplier->id,
            'fatturapa_key' => 'TEST-MATCH-001',
            'invoice_number' => 'FAT-MATCH-001',
            'invoice_date' => now()->toDateString(),
            'supplier_name' => $supplier->company_name,
            'supplier_vat' => $supplier->vat_number,
            'subtotal' => 10.00,
            'vat_amount' => 2.20,
            'total' => 12.20,
            'xml_file_path' => 'received-invoices/test-match-1.xml',
            'xml_file_name' => 'test-match-1.xml',
            'status' => ReceivedInvoice::STATUS_RECEIVED,
            'received_at' => now(),
            'downloaded_at' => now(),
        ]);

        $line = ReceivedInvoiceLine::create([
            'received_invoice_id' => $invoice->id,
            'source_hash' => sha1('match-line-1'),
            'line_no' => 1,
            'descrizione' => 'Cartuccia toner nero alta resa',
            'product_code_type' => 'SUP',
            'product_code' => 'ABC-123 / 45',
            'quantita' => 1,
            'imponibile' => 10.00,
            'aliquota_iva' => 22.00,
            'inventory_mode' => 'manual',
            'inventory_enabled' => false,
        ]);

        $this->actingAs($user)
            ->post(route('passive-invoices.lines.update', $invoice), [
                'lines' => [
                    $line->id => [
                        'product_id' => (string) $product->id,
                        'inventory_enabled' => 0,
                        'inventory_mode' => 'manual',
                    ],
                ],
            ])
            ->assertRedirect();

        $line->refresh();

        $this->assertSame($product->id, $line->product_id);
        $this->assertSame(ReceivedInvoiceLine::MATCH_STRATEGY_MANUAL_CONFIRMED, $line->match_strategy);

        $this->assertDatabaseHas('supplier_product_aliases', [
            'supplier_id' => $supplier->id,
            'alias_description' => 'cartuccia toner nero alta resa',
            'product_id' => $product->id,
        ]);

        $this->assertDatabaseHas('supplier_product_code_aliases', [
            'supplier_id' => $supplier->id,
            'code_value' => 'ABC-123 / 45',
            'normalized_code' => 'ABC12345',
            'product_id' => $product->id,
        ]);
    }

    public function test_matching_uses_supplier_code_alias_before_description_or_sku(): void
    {
        $supplier = Supplier::factory()->create();
        $product = Product::factory()->create([
            'sku' => 'INTERNAL-SKU-999',
            'barcode' => '8001234567891',
            'name' => 'Toner Nero Premium',
        ]);

        $invoice = ReceivedInvoice::create([
            'supplier_id' => $supplier->id,
            'fatturapa_key' => 'TEST-MATCH-002',
            'invoice_number' => 'FAT-MATCH-002',
            'invoice_date' => now()->toDateString(),
            'supplier_name' => $supplier->company_name,
            'supplier_vat' => $supplier->vat_number,
            'subtotal' => 50.00,
            'vat_amount' => 11.00,
            'total' => 61.00,
            'xml_file_path' => 'received-invoices/test-match-2.xml',
            'xml_file_name' => 'test-match-2.xml',
            'status' => ReceivedInvoice::STATUS_RECEIVED,
            'received_at' => now(),
            'downloaded_at' => now(),
        ]);

        $line = ReceivedInvoiceLine::create([
            'received_invoice_id' => $invoice->id,
            'source_hash' => sha1('match-line-2'),
            'line_no' => 1,
            'descrizione' => 'Descrizione variata del fornitore',
            'product_code_type' => 'SUP',
            'product_code' => 'AB C-123/45',
            'quantita' => 1,
            'imponibile' => 50.00,
            'aliquota_iva' => 22.00,
        ]);

        app(ProductMatchingService::class)->confirmLineMatch($invoice, $line, $product->id);

        $secondInvoice = ReceivedInvoice::create([
            'supplier_id' => $supplier->id,
            'fatturapa_key' => 'TEST-MATCH-003',
            'invoice_number' => 'FAT-MATCH-003',
            'invoice_date' => now()->toDateString(),
            'supplier_name' => $supplier->company_name,
            'supplier_vat' => $supplier->vat_number,
            'subtotal' => 50.00,
            'vat_amount' => 11.00,
            'total' => 61.00,
            'xml_file_path' => 'received-invoices/test-match-3.xml',
            'xml_file_name' => 'test-match-3.xml',
            'status' => ReceivedInvoice::STATUS_RECEIVED,
            'received_at' => now(),
            'downloaded_at' => now(),
        ]);

        $secondLine = ReceivedInvoiceLine::create([
            'received_invoice_id' => $secondInvoice->id,
            'source_hash' => sha1('match-line-3'),
            'line_no' => 1,
            'descrizione' => 'Testo diverso ma stesso codice esterno',
            'product_code_type' => 'SUP',
            'product_code' => 'ABC12345',
            'quantita' => 1,
            'imponibile' => 50.00,
            'aliquota_iva' => 22.00,
        ]);

        $match = app(ProductMatchingService::class)->matchReceivedInvoiceLine($secondInvoice, $secondLine);

        $this->assertTrue($match->matched);
        $this->assertSame($product->id, $match->productId);
        $this->assertSame(ReceivedInvoiceLine::MATCH_STRATEGY_SUPPLIER_CODE_ALIAS, $match->strategy);
    }

    public function test_fuzzy_match_remains_a_suggestion_and_does_not_create_alias(): void
    {
        \App\Models\TenantFatturapaSettings::current()->update(['product_match_threshold' => 80.0]);

        $supplier = Supplier::factory()->create();
        $product = Product::factory()->create([
            'name' => 'Servizio assistenza annuale premium',
            'description' => 'Servizio assistenza annuale premium',
        ]);

        $invoice = ReceivedInvoice::create([
            'supplier_id' => $supplier->id,
            'fatturapa_key' => 'TEST-MATCH-004',
            'invoice_number' => 'FAT-MATCH-004',
            'invoice_date' => now()->toDateString(),
            'supplier_name' => $supplier->company_name,
            'supplier_vat' => $supplier->vat_number,
            'subtotal' => 100.00,
            'vat_amount' => 22.00,
            'total' => 122.00,
            'xml_file_path' => 'received-invoices/test-match-4.xml',
            'xml_file_name' => 'test-match-4.xml',
            'status' => ReceivedInvoice::STATUS_RECEIVED,
            'received_at' => now(),
            'downloaded_at' => now(),
        ]);

        $line = ReceivedInvoiceLine::create([
            'received_invoice_id' => $invoice->id,
            'source_hash' => sha1('match-line-4'),
            'line_no' => 1,
            'descrizione' => 'Servizio assistenza annuale premium',
            'quantita' => 1,
            'imponibile' => 100.00,
            'aliquota_iva' => 22.00,
        ]);

        $match = app(ProductMatchingService::class)->matchReceivedInvoiceLine($invoice, $line);

        $this->assertFalse($match->matched);
        $this->assertSame($product->id, $match->productId);
        $this->assertSame(ReceivedInvoiceLine::MATCH_STRATEGY_FUZZY_SUGGESTION, $match->strategy);

        $this->assertDatabaseMissing('supplier_product_aliases', [
            'supplier_id' => $supplier->id,
            'product_id' => $product->id,
        ]);
    }

    public function test_unmatched_products_review_page_lists_rows_and_suggestions(): void
    {
        $user = User::factory()->create();
        $supplier = Supplier::factory()->create(['company_name' => 'Fornitore Review']);
        Product::factory()->create([
            'name' => 'Servizio hosting business',
            'description' => 'Servizio hosting business annuale',
            'sku' => 'HOST-001',
        ]);

        SupplierUnmatchedProduct::create([
            'supplier_id' => $supplier->id,
            'description' => 'servizio hosting business annuale',
            'occurrences' => 2,
            'first_seen_at' => now()->subDays(2),
            'last_seen_at' => now(),
            'sample_context' => [
                'invoice_number' => 'FAT-REV-1',
                'product_code' => 'HS-7788',
                'product_code_type' => 'SUP',
            ],
        ]);

        $this->actingAs($user)
            ->get(route('passive-invoices.unmatched-products'))
            ->assertOk()
            ->assertSee('Prodotti Non Agganciati')
            ->assertSee('Fornitore Review')
            ->assertSee('servizio hosting business annuale')
            ->assertSee('Conferma questo prodotto')
            ->assertSee('Cerca tutto il catalogo')
            ->assertSee('Conferma prodotto scelto');
    }

    public function test_resolving_unmatched_product_creates_aliases_updates_line_and_removes_queue_entry(): void
    {
        $user = User::factory()->create();
        $supplier = Supplier::factory()->create();
        $product = Product::factory()->create([
            'name' => 'Router fibra ufficio',
            'sku' => 'NET-ROUTER-01',
        ]);

        $invoice = ReceivedInvoice::create([
            'supplier_id' => $supplier->id,
            'fatturapa_key' => 'TEST-MATCH-005',
            'invoice_number' => 'FAT-MATCH-005',
            'invoice_date' => now()->toDateString(),
            'supplier_name' => $supplier->company_name,
            'supplier_vat' => $supplier->vat_number,
            'subtotal' => 80.00,
            'vat_amount' => 17.60,
            'total' => 97.60,
            'xml_file_path' => 'received-invoices/test-match-5.xml',
            'xml_file_name' => 'test-match-5.xml',
            'status' => ReceivedInvoice::STATUS_RECEIVED,
            'received_at' => now(),
            'downloaded_at' => now(),
        ]);

        $line = ReceivedInvoiceLine::create([
            'received_invoice_id' => $invoice->id,
            'source_hash' => sha1('match-line-5'),
            'line_no' => 1,
            'descrizione' => 'router fibra ufficio',
            'product_code_type' => 'SUP',
            'product_code' => 'ROU-001/IT',
            'quantita' => 2,
            'imponibile' => 80.00,
            'aliquota_iva' => 22.00,
            'inventory_mode' => 'auto',
            'inventory_enabled' => false,
        ]);

        $unmatched = SupplierUnmatchedProduct::create([
            'supplier_id' => $supplier->id,
            'description' => 'router fibra ufficio',
            'occurrences' => 1,
            'first_seen_at' => now()->subHour(),
            'last_seen_at' => now(),
            'sample_context' => [
                'received_invoice_id' => $invoice->id,
                'received_invoice_line_id' => $line->id,
                'invoice_number' => $invoice->invoice_number,
                'product_code' => 'ROU-001/IT',
                'product_code_type' => 'SUP',
            ],
        ]);

        $this->actingAs($user)
            ->post(route('passive-invoices.unmatched-products.resolve', $unmatched), [
                'product_id' => $product->id,
            ])
            ->assertRedirect();

        $line->refresh();

        $this->assertSame($product->id, $line->product_id);
        $this->assertSame(ReceivedInvoiceLine::MATCH_STRATEGY_MANUAL_CONFIRMED, $line->match_strategy);
        $this->assertTrue((bool) $line->inventory_enabled);
        $this->assertSame('2.000', (string) $line->inventory_qty);

        $this->assertDatabaseHas('supplier_unmatched_products', [
            'id' => $unmatched->id,
            'status' => SupplierUnmatchedProduct::STATUS_RESOLVED,
            'resolved_product_id' => $product->id,
        ]);

        $this->assertDatabaseHas('supplier_product_aliases', [
            'supplier_id' => $supplier->id,
            'alias_description' => 'router fibra ufficio',
            'product_id' => $product->id,
        ]);

        $this->assertDatabaseHas('supplier_product_code_aliases', [
            'supplier_id' => $supplier->id,
            'normalized_code' => 'ROU001IT',
            'product_id' => $product->id,
        ]);
    }

    public function test_ignoring_unmatched_product_marks_row_ignored_and_updates_source_line(): void
    {
        $user = User::factory()->create();
        $supplier = Supplier::factory()->create();

        $invoice = ReceivedInvoice::create([
            'supplier_id' => $supplier->id,
            'fatturapa_key' => 'TEST-MATCH-006',
            'invoice_number' => 'FAT-MATCH-006',
            'invoice_date' => now()->toDateString(),
            'supplier_name' => $supplier->company_name,
            'supplier_vat' => $supplier->vat_number,
            'subtotal' => 30.00,
            'vat_amount' => 6.60,
            'total' => 36.60,
            'xml_file_path' => 'received-invoices/test-match-6.xml',
            'xml_file_name' => 'test-match-6.xml',
            'status' => ReceivedInvoice::STATUS_RECEIVED,
            'received_at' => now(),
            'downloaded_at' => now(),
        ]);

        $line = ReceivedInvoiceLine::create([
            'received_invoice_id' => $invoice->id,
            'source_hash' => sha1('match-line-6'),
            'line_no' => 1,
            'descrizione' => 'spesa accessoria non di magazzino',
            'quantita' => 1,
            'imponibile' => 30.00,
            'aliquota_iva' => 22.00,
            'inventory_enabled' => true,
            'inventory_qty' => 1,
        ]);

        $unmatched = SupplierUnmatchedProduct::create([
            'supplier_id' => $supplier->id,
            'description' => 'spesa accessoria non di magazzino',
            'status' => SupplierUnmatchedProduct::STATUS_OPEN,
            'occurrences' => 1,
            'first_seen_at' => now()->subHour(),
            'last_seen_at' => now(),
            'sample_context' => [
                'received_invoice_line_id' => $line->id,
            ],
        ]);

        $this->actingAs($user)
            ->post(route('passive-invoices.unmatched-products.ignore', $unmatched))
            ->assertRedirect();

        $line->refresh();

        $this->assertFalse((bool) $line->inventory_enabled);
        $this->assertNull($line->inventory_qty);
        $this->assertSame(ReceivedInvoiceLine::MATCH_STRATEGY_MANUAL_UNASSIGNED, $line->match_strategy);

        $this->assertDatabaseHas('supplier_unmatched_products', [
            'id' => $unmatched->id,
            'status' => SupplierUnmatchedProduct::STATUS_IGNORED,
        ]);
    }

    public function test_backfill_command_creates_supplier_code_aliases_from_historical_lines(): void
    {
        $this->mock(\App\Support\TenantTransitionLock::class)
            ->shouldReceive('checkBusinessOperation')->once();

        $supplier = Supplier::factory()->create();
        $product = Product::factory()->create();
        $invoice = ReceivedInvoice::create([
            'supplier_id' => $supplier->id,
            'fatturapa_key' => 'TEST-MATCH-007',
            'invoice_number' => 'FAT-MATCH-007',
            'invoice_date' => now()->toDateString(),
            'supplier_name' => $supplier->company_name,
            'supplier_vat' => $supplier->vat_number,
            'subtotal' => 20.00,
            'vat_amount' => 4.40,
            'total' => 24.40,
            'xml_file_path' => 'received-invoices/test-match-7.xml',
            'xml_file_name' => 'test-match-7.xml',
            'status' => ReceivedInvoice::STATUS_RECEIVED,
            'received_at' => now(),
            'downloaded_at' => now(),
        ]);

        ReceivedInvoiceLine::create([
            'received_invoice_id' => $invoice->id,
            'source_hash' => sha1('match-line-7'),
            'line_no' => 1,
            'descrizione' => 'riga storica con codice',
            'product_code_type' => 'SUP',
            'product_code' => 'CODE-77/AA',
            'product_id' => $product->id,
            'meta' => [
                'codici_articolo' => [
                    ['tipo' => 'EAN', 'valore' => '8001234500001'],
                ],
            ],
            'quantita' => 1,
            'imponibile' => 20.00,
            'aliquota_iva' => 22.00,
        ]);

        $this->artisan('products:backfill-supplier-code-aliases', [
            '--tenant' => (string) app(\App\Services\TenantContext::class)->current()->id,
        ])
            ->assertExitCode(0);

        $this->assertDatabaseHas('supplier_product_code_aliases', [
            'supplier_id' => $supplier->id,
            'normalized_code' => 'CODE77AA',
            'product_id' => $product->id,
            'source' => 'backfill',
        ]);

        $this->assertDatabaseHas('supplier_product_code_aliases', [
            'supplier_id' => $supplier->id,
            'normalized_code' => '8001234500001',
            'product_id' => $product->id,
            'source' => 'backfill',
        ]);
    }

    public function test_statistics_page_shows_matching_report_and_review_statuses(): void
    {
        $user = User::factory()->create();

        ReceivedInvoiceLine::create([
            'received_invoice_id' => ReceivedInvoice::create([
                'fatturapa_key' => 'TEST-MATCH-008',
                'invoice_number' => 'FAT-MATCH-008',
                'invoice_date' => now()->toDateString(),
                'supplier_name' => 'Fornitore KPI',
                'supplier_vat' => 'IT11111111111',
                'subtotal' => 10,
                'vat_amount' => 2.2,
                'total' => 12.2,
                'xml_file_path' => 'received-invoices/test-match-8.xml',
                'xml_file_name' => 'test-match-8.xml',
                'status' => ReceivedInvoice::STATUS_RECEIVED,
            ])->id,
            'source_hash' => sha1('match-line-8'),
            'imponibile' => 10,
            'match_strategy' => ReceivedInvoiceLine::MATCH_STRATEGY_SUPPLIER_CODE_ALIAS,
        ]);

        ReceivedInvoiceLine::create([
            'received_invoice_id' => ReceivedInvoice::create([
                'fatturapa_key' => 'TEST-MATCH-009',
                'invoice_number' => 'FAT-MATCH-009',
                'invoice_date' => now()->toDateString(),
                'supplier_name' => 'Fornitore KPI 2',
                'supplier_vat' => 'IT22222222222',
                'subtotal' => 15,
                'vat_amount' => 3.3,
                'total' => 18.3,
                'xml_file_path' => 'received-invoices/test-match-9.xml',
                'xml_file_name' => 'test-match-9.xml',
                'status' => ReceivedInvoice::STATUS_PROCESSED,
            ])->id,
            'source_hash' => sha1('match-line-9'),
            'imponibile' => 15,
            'match_strategy' => ReceivedInvoiceLine::MATCH_STRATEGY_FUZZY_SUGGESTION,
        ]);

        SupplierUnmatchedProduct::create([
            'supplier_id' => Supplier::factory()->create()->id,
            'description' => 'voce aperta',
            'status' => SupplierUnmatchedProduct::STATUS_OPEN,
            'occurrences' => 1,
            'first_seen_at' => now()->subDay(),
            'last_seen_at' => now(),
        ]);

        SupplierUnmatchedProduct::create([
            'supplier_id' => Supplier::factory()->create()->id,
            'description' => 'voce ignorata',
            'status' => SupplierUnmatchedProduct::STATUS_IGNORED,
            'occurrences' => 1,
            'first_seen_at' => now()->subDay(),
            'last_seen_at' => now(),
            'resolved_at' => now(),
        ]);

        SupplierUnmatchedProduct::create([
            'supplier_id' => Supplier::factory()->create()->id,
            'description' => 'voce risolta',
            'status' => SupplierUnmatchedProduct::STATUS_RESOLVED,
            'occurrences' => 1,
            'first_seen_at' => now()->subDay(),
            'last_seen_at' => now(),
            'resolved_at' => now(),
            'resolved_product_id' => Product::factory()->create()->id,
        ]);

        $this->actingAs($user)
            ->get(route('passive-invoices.statistics'))
            ->assertOk()
            ->assertSee('Agganci per strategia')
            ->assertSee('Stato coda review')
            ->assertSee(ReceivedInvoiceLine::MATCH_STRATEGY_SUPPLIER_CODE_ALIAS)
            ->assertSee(ReceivedInvoiceLine::MATCH_STRATEGY_FUZZY_SUGGESTION)
            ->assertSee('OPEN')
            ->assertSee('IGNORED')
            ->assertSee('RESOLVED');
    }
}
