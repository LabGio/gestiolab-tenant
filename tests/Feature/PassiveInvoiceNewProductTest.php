<?php

namespace Tests\Feature;

use App\Models\ReceivedInvoice;
use App\Models\ReceivedInvoiceLine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\LegacyBusinessTestCase as TestCase;

class PassiveInvoiceNewProductTest extends TestCase
{
    use RefreshDatabase;

    public function test_selecting_new_product_creates_product_and_stock_movement(): void
    {
        app(\App\Services\TenantContext::class)->current()->featureSettings->update(['accounting' => false]);

        Storage::fake('local');

        $user = User::factory()->create();

        $invoice = ReceivedInvoice::create([
            'fatturapa_key' => 'TESTKEY-1',
            'invoice_number' => 'FAT-TEST-1',
            'invoice_date' => now()->toDateString(),
            'supplier_name' => 'Fornitore Test',
            'supplier_vat' => 'IT00000000000',
            'subtotal' => 10.00,
            'vat_amount' => 2.20,
            'total' => 12.20,
            'xml_file_path' => 'received-invoices/test.xml',
            'xml_file_name' => 'test.xml',
            'status' => 'received',
            'received_at' => now(),
            'downloaded_at' => now(),
        ]);

        $line = ReceivedInvoiceLine::create([
            'received_invoice_id' => $invoice->id,
            'source_hash' => sha1('line-1'),
            'line_no' => 1,
            'descrizione' => 'Prodotto creato da test',
            'product_code_type' => 'SKU',
            'product_code' => 'ABC123',
            'meta' => [
                'altri_dati_gestionali' => [
                    [
                        'tipo_dato' => 'COMMESSA',
                        'riferimento_testo' => 'WO-77',
                    ],
                ],
            ],
            'quantita' => 2,
            'prezzo_unitario' => 5.00,
            'imponibile' => 10.00,
            'aliquota_iva' => 22.00,
            'accounting_mode' => 'auto',
            'inventory_mode' => 'manual',
            'inventory_enabled' => false,
        ]);

        $this->actingAs($user)
            ->post(route('passive-invoices.lines.update', $invoice), [
                'lines' => [
                    $line->id => [
                        'product_id' => '__new__',
                        'new_product_name' => 'Nome Prodotto Custom',
                        'inventory_enabled' => 1,
                        'inventory_qty' => 2,
                        'inventory_mode' => 'manual',
                    ],
                ],
            ])
            ->assertRedirect();

        $line->refresh();

        $this->assertNotNull($line->product_id);
        $this->assertTrue((bool) $line->inventory_enabled);
        $this->assertSame(2, (int) $line->inventory_qty);

        $this->assertDatabaseHas('products', [
            'id' => $line->product_id,
            'name' => 'Prodotto creato da test',
        ]);

        $product = \App\Models\Product::findOrFail($line->product_id);
        $this->assertStringContainsString('Prodotto creato da test', (string) $product->description);
        $this->assertStringContainsString('CodiceArticolo', (string) $product->description);
        $this->assertStringContainsString('SKU ABC123', (string) $product->description);
        $this->assertStringContainsString('AltriDatiGestionali', (string) $product->description);
        $this->assertStringContainsString('COMMESSA', (string) $product->description);
        $this->assertStringContainsString('WO-77', (string) $product->description);

        $this->assertDatabaseHas('products', [
            'id' => $line->product_id,
        ]);

        $this->assertDatabaseHas('stock_movements', [
            'received_invoice_id' => $invoice->id,
            'received_invoice_line_id' => $line->id,
            'direction' => 'in',
            'quantity' => 2,
        ]);

        $this->assertDatabaseHas('products', [
            'id' => $line->product_id,
            'stock' => 2,
        ]);
    }
}
