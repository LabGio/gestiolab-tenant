<?php

namespace Tests\Feature;

use App\Models\CompanyAddress;
use App\Models\CompanySetting;
use App\Models\CreditNote;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Pagamento;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\User;
use App\Services\CreditNoteFatturaPaXmlGenerator;
use App\Services\FatturaXmlGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\LegacyBusinessTestCase as TestCase;

class AdvanceInvoiceFeatureTest extends TestCase
{
    use RefreshDatabase;

    private function login(): void
    {
        $this->actingAs(User::factory()->create());
    }

    public function test_can_create_advance_invoice(): void
    {
        $this->login();

        $customer = Customer::factory()->create(['company_name' => 'Cliente Acconto SRL']);

        $response = $this->post(route('invoices.store'), [
            'customer_name' => $customer->company_name,
            'invoice_date' => now()->toDateString(),
            'status' => 'draft',
            'is_advance' => '1',
            'advance_amount' => '250.00',
            'notes' => 'Acconto progetto',
        ]);

        $response->assertRedirect(route('invoices.index'));

        $invoice = Invoice::query()->latest('id')->first();
        $this->assertNotNull($invoice);
        $this->assertTrue($invoice->isAdvance());
        $this->assertEquals(250.00, (float) $invoice->advance_amount);
        $this->assertEquals(250.00, (float) $invoice->total);
        $this->assertDatabaseHas('invoice_items', ['invoice_id' => $invoice->id]);
    }

    public function test_can_create_final_invoice_with_advance_compensation(): void
    {
        $this->login();

        $customer = Customer::factory()->create(['company_name' => 'Cliente Saldo SRL']);
        $product = Product::factory()->create(['stock' => 0, 'selling_price' => 500]);

        $advance = Invoice::factory()->create([
            'customer_id' => $customer->id,
            'is_advance' => true,
            'advance_amount' => 100.00,
            'total' => 100.00,
            'final_invoice_id' => null,
        ]);

        $response = $this->post(route('invoices.store'), [
            'customer_name' => $customer->company_name,
            'invoice_date' => now()->toDateString(),
            'status' => 'draft',
            'total' => '500.00',
            'is_final_invoice' => '1',
            'advance_invoice_ids' => [$advance->id],
            'items' => [
                [
                    'product_id' => $product->id,
                    'description' => 'Fornitura completa',
                    'quantity' => 1,
                    'price' => 500,
                    'vat_rate' => 22,
                    'subtotal' => 500,
                ],
            ],
        ]);

        $response->assertRedirect(route('invoices.index'));

        $finalInvoice = Invoice::query()->where('is_advance', false)->latest('id')->first();
        $this->assertNotNull($finalInvoice);

        $this->assertDatabaseHas('advance_invoice_relations', [
            'advance_invoice_id' => $advance->id,
            'final_invoice_id' => $finalInvoice->id,
            'amount_used' => 100.00,
        ]);

        $this->assertEquals($finalInvoice->id, $advance->fresh()->final_invoice_id);
    }

    public function test_residual_amount_calculation_for_advance_and_final(): void
    {
        $customer = Customer::factory()->create();

        $advance = Invoice::factory()->create([
            'customer_id' => $customer->id,
            'is_advance' => true,
            'advance_amount' => 300,
            'total' => 300,
        ]);

        Pagamento::create([
            'invoice_id' => $advance->id,
            'data_pagamento' => now()->toDateString(),
            'importo' => 120,
        ]);

        $this->assertEquals(180.00, $advance->fresh()->getResidualAmount());

        $final = Invoice::factory()->create([
            'customer_id' => $customer->id,
            'is_advance' => false,
            'total' => 1000,
        ]);

        $final->advanceRelations()->create([
            'advance_invoice_id' => $advance->id,
            'amount_used' => 300,
        ]);

        $this->assertEquals(700.00, $final->fresh()->getResidualAmount());
    }

    public function test_xml_generation_uses_td02_for_advance_and_references_advances_for_final(): void
    {
        $customer = Customer::factory()->create();
        $product = Product::factory()->create(['stock' => 0]);

        $company = CompanySetting::factory()->create(['is_active' => true]);
        CompanyAddress::factory()->for($company)->legal()->default()->create();

        $advance = Invoice::factory()->create([
            'customer_id' => $customer->id,
            'is_advance' => true,
            'advance_amount' => 150,
            'total' => 150,
            'invoice_number' => 'FAT2026-000010',
        ]);
        $advance->items()->create([
            'product_id' => $product->id,
            'quantity' => 1,
            'price' => 150,
            'vat_rate' => 22,
            'subtotal' => 150,
        ]);

        $final = Invoice::factory()->create([
            'customer_id' => $customer->id,
            'is_advance' => false,
            'total' => 500,
            'invoice_number' => 'FAT2026-000011',
        ]);
        $final->items()->create([
            'product_id' => $product->id,
            'quantity' => 1,
            'price' => 500,
            'vat_rate' => 22,
            'subtotal' => 500,
        ]);
        $final->advanceRelations()->create([
            'advance_invoice_id' => $advance->id,
            'amount_used' => 150,
        ]);

        $advanceXml = (new FatturaXmlGenerator($advance->fresh()))->generate();
        $finalXml = (new FatturaXmlGenerator($final->fresh()))->generate();

        $this->assertStringContainsString('<TipoDocumento>TD02</TipoDocumento>', $advanceXml);
        $this->assertStringContainsString('<TipoDocumento>TD01</TipoDocumento>', $finalXml);
        $this->assertStringContainsString('<DatiDocumentiCorrelati>', $finalXml);
        $this->assertStringContainsString('FAT2026-000010', $finalXml);
        $this->assertStringContainsString('Compensazione fatture di acconto', $finalXml);
        $this->assertStringContainsString('<ImportoTotaleDocumento>460.00</ImportoTotaleDocumento>', $finalXml);
    }

    public function test_xml_generation_includes_serials_as_altri_dati_gestionali(): void
    {
        $customer = Customer::factory()->create();
        $product = Product::factory()->create(['stock' => 0]);

        $company = CompanySetting::factory()->create(['is_active' => true]);
        CompanyAddress::factory()->for($company)->legal()->default()->create();

        $invoice = Invoice::factory()->create([
            'customer_id' => $customer->id,
            'is_advance' => false,
            'total' => 500,
            'invoice_number' => 'FAT2026-000099',
        ]);

        $invoiceItem = $invoice->items()->create([
            'product_id' => $product->id,
            'nameproduct' => 'Prodotto serializzato',
            'quantity' => 2,
            'price' => 250,
            'vat_rate' => 22,
            'subtotal' => 500,
        ]);

        ProductSerial::create([
            'product_id' => $product->id,
            'serial_number' => 'SN-001',
            'status' => 'reserved',
            'invoice_id' => $invoice->id,
            'invoice_item_id' => $invoiceItem->id,
        ]);

        ProductSerial::create([
            'product_id' => $product->id,
            'serial_number' => 'SN-002',
            'status' => 'reserved',
            'invoice_id' => $invoice->id,
            'invoice_item_id' => $invoiceItem->id,
        ]);

        $xml = (new FatturaXmlGenerator($invoice->fresh()))->generate();

        $this->assertStringContainsString('<TipoDato>SERIALE</TipoDato>', $xml);
        $this->assertStringContainsString('<RiferimentoTesto>SN-001</RiferimentoTesto>', $xml);
        $this->assertStringContainsString('<RiferimentoTesto>SN-002</RiferimentoTesto>', $xml);
        $this->assertSame(2, substr_count($xml, '<TipoDato>SERIALE</TipoDato>'));
    }

    public function test_credit_note_xml_generation_includes_serials_as_altri_dati_gestionali(): void
    {
        $customer = Customer::factory()->create();
        $product = Product::factory()->create(['stock' => 0]);

        $company = CompanySetting::factory()->create(['is_active' => true]);
        CompanyAddress::factory()->for($company)->legal()->default()->create();

        $invoice = Invoice::factory()->create([
            'customer_id' => $customer->id,
            'is_advance' => false,
            'total' => 500,
            'invoice_number' => 'FAT2026-000120',
        ]);

        $invoiceItem = $invoice->items()->create([
            'product_id' => $product->id,
            'nameproduct' => 'Prodotto serializzato',
            'quantity' => 2,
            'price' => 250,
            'vat_rate' => 22,
            'subtotal' => 500,
        ]);

        ProductSerial::create([
            'product_id' => $product->id,
            'serial_number' => 'CN-SN-001',
            'status' => 'sold',
            'invoice_id' => $invoice->id,
            'invoice_item_id' => $invoiceItem->id,
        ]);

        ProductSerial::create([
            'product_id' => $product->id,
            'serial_number' => 'CN-SN-002',
            'status' => 'sold',
            'invoice_id' => $invoice->id,
            'invoice_item_id' => $invoiceItem->id,
        ]);

        $creditNote = CreditNote::create([
            'invoice_id' => $invoice->id,
            'customer_id' => $customer->id,
            'credit_note_date' => now()->toDateString(),
            'total' => -500,
            'status' => 'draft',
        ]);

        $creditNote->items()->create([
            'product_id' => $product->id,
            'nameproduct' => 'Prodotto serializzato',
            'quantity' => 2,
            'price' => 250,
            'vat_rate' => 22,
            'subtotal' => 500,
        ]);

        $result = (new CreditNoteFatturaPaXmlGenerator($creditNote->fresh()))->generate();
        $xml = $result['xml'];

        $this->assertStringContainsString('<TipoDato>SERIALE</TipoDato>', $xml);
        $this->assertStringContainsString('<RiferimentoTesto>CN-SN-001</RiferimentoTesto>', $xml);
        $this->assertStringContainsString('<RiferimentoTesto>CN-SN-002</RiferimentoTesto>', $xml);
        $this->assertSame(2, substr_count($xml, '<TipoDato>SERIALE</TipoDato>'));
    }

    public function test_validations_prevent_reusing_advance_and_deleting_linked_advance(): void
    {
        $this->login();

        $customer = Customer::factory()->create(['company_name' => 'Cliente Divieti SRL']);
        $product = Product::factory()->create(['stock' => 0, 'selling_price' => 300]);

        $advance = Invoice::factory()->create([
            'customer_id' => $customer->id,
            'is_advance' => true,
            'advance_amount' => 100,
            'total' => 100,
        ]);

        $firstFinal = Invoice::factory()->create([
            'customer_id' => $customer->id,
            'is_advance' => false,
            'total' => 300,
        ]);

        $firstFinal->advanceRelations()->create([
            'advance_invoice_id' => $advance->id,
            'amount_used' => 100,
        ]);
        $advance->update(['final_invoice_id' => $firstFinal->id]);

        $secondAttempt = $this->from(route('invoices.create'))->post(route('invoices.store'), [
            'customer_name' => $customer->company_name,
            'invoice_date' => now()->toDateString(),
            'status' => 'draft',
            'total' => '300.00',
            'is_final_invoice' => '1',
            'advance_invoice_ids' => [$advance->id],
            'items' => [
                [
                    'product_id' => $product->id,
                    'description' => 'Saldo',
                    'quantity' => 1,
                    'price' => 300,
                    'vat_rate' => 22,
                    'subtotal' => 300,
                ],
            ],
        ]);

        $secondAttempt->assertSessionHasErrors('advance_invoice_ids');

        $deleteAttempt = $this->delete(route('invoices.destroy', $advance));
        $deleteAttempt->assertSessionHasErrors('invoice');
        $this->assertDatabaseHas('invoices', ['id' => $advance->id]);
    }
}
