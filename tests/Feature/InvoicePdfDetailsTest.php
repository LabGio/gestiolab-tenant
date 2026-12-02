<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvoicePdfDetailsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $tenant = Tenant::create(['name' => 'Azienda fattura PDF test', 'status' => Tenant::STATUS_ACTIVE]);
        $account = User::factory()->create(['tenant_id' => $tenant->id]);
        $this->actingAs($account);
        app(TenantContext::class)->resolveForGuard('web');
    }

    public function test_invoice_pdf_includes_payment_schedule_bank_and_vat_summary(): void
    {
        $customer = Customer::factory()->create([
            'company_name' => 'Cliente Fattura PDF SRL',
            'phone' => '0212345678',
            'email' => 'cliente@example.test',
        ]);
        $product = Product::factory()->create([
            'name' => 'Prodotto PDF',
            'selling_price' => 100,
            'stock' => 0,
        ]);
        $invoice = Invoice::factory()->create([
            'customer_id' => $customer->id,
            'invoice_date' => '2026-10-24',
            'total' => 100,
            'status' => 'draft',
            'is_advance' => false,
        ]);

        $invoice->items()->create([
            'product_id' => $product->id,
            'nameproduct' => 'Prodotto PDF',
            'quantity' => 1,
            'price' => 100,
            'vat_rate' => 22,
            'subtotal' => 100,
        ]);
        $invoice->scadenze()->create([
            'data_scadenza' => '2026-11-23',
            'importo' => 122,
            'importo_pagato' => 22,
            'stato' => 'partial',
        ]);

        $invoice->load(
            'customer.paymentMethod',
            'customer.addresses',
            'paymentMethod',
            'shippingAddress',
            'items.nature',
            'items.product.nature',
            'items.serials',
            'advanceInvoices',
            'scadenze'
        );

        $html = view('invoices.pdf', [
            'invoice' => $invoice,
            'companyData' => [
                'name' => 'Azienda PDF',
                'bank_name' => 'Banca Test',
                'iban' => 'IT60X0542811101000000123456',
                'swift_bic' => 'TESTITMM',
            ],
        ])->render();

        $this->assertStringContainsString('Fattura (TD01)', $html);
        $this->assertStringContainsString('Scadenze:', $html);
        $this->assertStringContainsString('23/11/2026', $html);
        $this->assertStringContainsString('pagato € 22,00', $html);
        $this->assertStringContainsString('residuo € 100,00', $html);
        $this->assertStringContainsString('Coordinate bancarie per il pagamento', $html);
        $this->assertStringContainsString('IT60X0542811101000000123456', $html);
        $this->assertStringContainsString('Riepilogo IVA', $html);
        $this->assertStringContainsString('cliente@example.test', $html);
    }
}
