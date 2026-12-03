<?php

namespace Tests\Unit;

use App\Models\CodiceIva;
use App\Models\CompanySetting;
use App\Models\Conto;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ReceivedInvoice;
use App\Services\Accounting\AccountingService;
use Database\Seeders\DbV1AccountingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountingServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpTenantContext();
    }

    public function test_register_prima_nota_from_invoice_creates_balanced_double_entry(): void
    {
        $company = CompanySetting::factory()->create([
            'is_active' => true,
            'regime_contabile' => CompanySetting::REGIME_ORDINARIA,
        ]);

        $this->seed(DbV1AccountingSeeder::class);

        $paymentMethod = PaymentMethod::create([
            'name' => 'Bonifico 30gg',
            'code' => 'BON30',
            'method_type' => 'bank_transfer',
            'installment_plan' => '30',
            'due_reference' => 'DF',
            'additional_days' => 0,
            'is_active' => true,
        ]);

        $customer = Customer::factory()->create([
            'payment_method_id' => $paymentMethod->id,
        ]);

        $product = Product::factory()->create([
            'selling_price' => 100,
            'vat_rate' => 22,
        ]);

        $invoice = Invoice::factory()->create([
            'customer_id' => $customer->id,
            'payment_method_id' => $paymentMethod->id,
            'invoice_date' => now()->toDateString(),
            'total' => 122,
            'status' => 'issued',
        ]);

        $invoice->items()->create([
            'product_id' => $product->id,
            'nameproduct' => 'Servizio standard',
            'description' => 'Riga test attiva',
            'quantity' => 1,
            'price' => 100,
            'vat_rate' => 22,
            'subtotal' => 100,
        ]);

        $primaNota = app(AccountingService::class)->registerPrimaNotaFromInvoice($invoice->fresh(['customer', 'items.nature']), $company);

        $movimenti = $primaNota->movimenti()->with(['conto', 'codiceIva'])->get();

        $this->assertCount(3, $movimenti);
        $this->assertSame('emissione_fattura_attiva', $primaNota->tipo);
        $this->assertEquals(122.00, (float) $movimenti->where('sezione', 'dare')->sum('importo'));
        $this->assertEquals(122.00, (float) $movimenti->where('sezione', 'avere')->sum('importo'));

        $creditoCliente = $movimenti->first(fn ($m) => $m->conto?->system_key === 'customer_receivable');
        $ricavo = $movimenti->first(fn ($m) => $m->conto?->system_key === 'sales_revenue');
        $ivaDebito = $movimenti->first(fn ($m) => $m->conto?->system_key === 'vat_debit');

        $this->assertNotNull($creditoCliente);
        $this->assertNotNull($ricavo);
        $this->assertNotNull($ivaDebito);
        $this->assertEquals(122.00, (float) $creditoCliente->importo);
        $this->assertEquals(100.00, (float) $ricavo->importo);
        $this->assertEquals(22.00, (float) $ivaDebito->importo);
        $this->assertSame('IVA22V', $ricavo->codiceIva?->code);
        $this->assertSame('IVA22V', $ivaDebito->codiceIva?->code);
    }

    public function test_register_prima_nota_from_received_invoice_creates_balanced_double_entry(): void
    {
        $company = CompanySetting::factory()->create([
            'is_active' => true,
            'regime_contabile' => CompanySetting::REGIME_ORDINARIA,
        ]);

        $this->seed(DbV1AccountingSeeder::class);

        $invoice = ReceivedInvoice::create([
            'fatturapa_key' => 'RICEVUTA-TEST-001',
            'invoice_number' => 'FOR-2026-001',
            'invoice_date' => now()->toDateString(),
            'supplier_vat' => 'IT01234567890',
            'supplier_name' => 'Fornitore Test',
            'supplier_address' => 'Via Roma 1',
            'subtotal' => 100,
            'vat_amount' => 22,
            'total' => 122,
            'xml_file_path' => 'fatturapa/received/test.xml',
            'xml_file_name' => 'test.xml',
            'status' => 'received',
        ]);

        $invoice->lines()->create([
            'source_hash' => sha1('test-line-1'),
            'line_no' => 1,
            'descrizione' => 'Acquisto merci',
            'quantita' => 1,
            'prezzo_unitario' => 100,
            'imponibile' => 100,
            'aliquota_iva' => 22,
            'accounting_mode' => 'auto',
            'inventory_enabled' => false,
            'inventory_mode' => 'auto',
        ]);

        $primaNota = app(AccountingService::class)->registerPrimaNotaFromReceivedInvoice($invoice->fresh('lines'), $company);

        $movimenti = $primaNota->movimenti()->with(['conto', 'codiceIva'])->get();

        $this->assertCount(3, $movimenti);
        $this->assertSame('ricezione_fattura_passiva', $primaNota->tipo);
        $this->assertEquals(122.00, (float) $movimenti->where('sezione', 'dare')->sum('importo'));
        $this->assertEquals(122.00, (float) $movimenti->where('sezione', 'avere')->sum('importo'));

        $costo = $movimenti->first(fn ($m) => $m->conto?->system_key === 'purchases_expense');
        $ivaCredito = $movimenti->first(fn ($m) => $m->conto?->system_key === 'vat_credit');
        $debitoFornitore = $movimenti->first(fn ($m) => $m->conto?->system_key === 'supplier_payable');

        $this->assertNotNull($costo);
        $this->assertNotNull($ivaCredito);
        $this->assertNotNull($debitoFornitore);
        $this->assertEquals(100.00, (float) $costo->importo);
        $this->assertEquals(22.00, (float) $ivaCredito->importo);
        $this->assertEquals(122.00, (float) $debitoFornitore->importo);
        $this->assertSame('IVA22A', $costo->codiceIva?->code);
        $this->assertSame('IVA22A', $ivaCredito->codiceIva?->code);
    }

    public function test_register_prima_nota_from_received_invoice_keeps_double_entry_even_in_simplified_mode(): void
    {
        $company = CompanySetting::factory()->create([
            'is_active' => true,
            'regime_contabile' => CompanySetting::REGIME_SEMPLIFICATA,
        ]);

        $this->seed(DbV1AccountingSeeder::class);

        $invoice = ReceivedInvoice::create([
            'fatturapa_key' => 'RICEVUTA-TEST-SEMPLIFICATA',
            'invoice_number' => 'FOR-2026-SEM-001',
            'invoice_date' => now()->toDateString(),
            'supplier_vat' => 'IT01234567890',
            'supplier_name' => 'Fornitore Semplificata',
            'supplier_address' => 'Via Roma 1',
            'subtotal' => 100,
            'vat_amount' => 22,
            'total' => 122,
            'xml_file_path' => 'fatturapa/received/test-semplificata.xml',
            'xml_file_name' => 'test-semplificata.xml',
            'status' => 'received',
        ]);

        $invoice->lines()->create([
            'source_hash' => sha1('test-line-semplificata-1'),
            'line_no' => 1,
            'descrizione' => 'Acquisto merci semplificata',
            'quantita' => 1,
            'prezzo_unitario' => 100,
            'imponibile' => 100,
            'aliquota_iva' => 22,
            'accounting_mode' => 'auto',
            'inventory_enabled' => false,
            'inventory_mode' => 'auto',
        ]);

        $primaNota = app(AccountingService::class)->registerPrimaNotaFromReceivedInvoice($invoice->fresh('lines'), $company);

        $movimenti = $primaNota->movimenti()->get();

        $this->assertCount(3, $movimenti);
        $this->assertEquals(122.00, (float) $movimenti->where('sezione', 'dare')->sum('importo'));
        $this->assertEquals(122.00, (float) $movimenti->where('sezione', 'avere')->sum('importo'));
    }

    public function test_register_prima_nota_from_invoice_supports_split_payment(): void
    {
        $company = CompanySetting::factory()->create([
            'is_active' => true,
            'regime_contabile' => CompanySetting::REGIME_ORDINARIA,
        ]);

        $this->seed(DbV1AccountingSeeder::class);

        $paymentMethod = PaymentMethod::create([
            'name' => 'Bonifico immediato',
            'code' => 'BON00',
            'method_type' => 'bank_transfer',
            'installment_plan' => '0',
            'due_reference' => 'DF',
            'additional_days' => 0,
            'is_active' => true,
        ]);

        $customer = Customer::factory()->create([
            'payment_method_id' => $paymentMethod->id,
        ]);

        $product = Product::factory()->create([
            'selling_price' => 100,
            'vat_rate' => 22,
        ]);

        $salesAccount = Conto::query()->where('system_key', 'sales_revenue')->firstOrFail();
        $vatDebitAccount = Conto::query()->where('system_key', 'vat_debit')->firstOrFail();

        $splitPaymentCode = CodiceIva::create([
            'code' => 'SP22',
            'description' => 'Split payment 22%',
            'rate' => 22,
            'scope' => CodiceIva::SCOPE_SALE,
            'special_rule' => CodiceIva::SPECIAL_RULE_SPLIT_PAYMENT,
            'conto_vendite_id' => $salesAccount->id,
            'conto_iva_debito_id' => $vatDebitAccount->id,
            'detraibilita_percent' => 100,
            'is_active' => true,
        ]);

        $invoice = Invoice::factory()->create([
            'customer_id' => $customer->id,
            'payment_method_id' => $paymentMethod->id,
            'invoice_date' => now()->toDateString(),
            'total' => 122,
            'status' => 'issued',
        ]);

        $invoice->items()->create([
            'product_id' => $product->id,
            'nameproduct' => 'Servizio split',
            'description' => 'Riga split payment',
            'quantity' => 1,
            'price' => 100,
            'vat_rate' => 22,
            'codice_iva_id' => $splitPaymentCode->id,
            'subtotal' => 100,
        ]);

        $primaNota = app(AccountingService::class)->registerPrimaNotaFromInvoice($invoice->fresh(['customer', 'items.nature']), $company);

        $movimenti = $primaNota->movimenti()->with(['conto', 'codiceIva'])->get();

        $this->assertEquals(122.00, (float) $movimenti->where('sezione', 'dare')->sum('importo'));
        $this->assertEquals(122.00, (float) $movimenti->where('sezione', 'avere')->sum('importo'));

        $creditoCliente = $movimenti->first(fn ($m) => $m->conto?->system_key === 'customer_receivable');
        $ivaSplitPayment = $movimenti->first(fn ($m) => $m->conto?->system_key === 'split_payment_vat');
        $ricavo = $movimenti->first(fn ($m) => $m->conto?->system_key === 'sales_revenue');
        $ivaDebito = $movimenti->first(fn ($m) => $m->conto?->system_key === 'vat_debit');

        $this->assertNotNull($creditoCliente);
        $this->assertNotNull($ivaSplitPayment);
        $this->assertNotNull($ricavo);
        $this->assertNotNull($ivaDebito);
        $this->assertEquals(100.00, (float) $creditoCliente->importo);
        $this->assertEquals(22.00, (float) $ivaSplitPayment->importo);
        $this->assertEquals(100.00, (float) $ricavo->importo);
        $this->assertEquals(22.00, (float) $ivaDebito->importo);
    }

    public function test_register_prima_nota_from_received_invoice_supports_reverse_charge_with_partial_deductibility(): void
    {
        $company = CompanySetting::factory()->create([
            'is_active' => true,
            'regime_contabile' => CompanySetting::REGIME_ORDINARIA,
        ]);

        $this->seed(DbV1AccountingSeeder::class);

        $expenseAccount = Conto::query()->where('system_key', 'purchases_expense')->firstOrFail();
        $vatCreditAccount = Conto::query()->where('system_key', 'vat_credit')->firstOrFail();
        $vatDebitAccount = Conto::query()->where('system_key', 'vat_debit')->firstOrFail();

        $reverseChargeCode = CodiceIva::create([
            'code' => 'RC50',
            'description' => 'Reverse charge 22% detraibilità 50',
            'rate' => 22,
            'scope' => CodiceIva::SCOPE_PURCHASE,
            'special_rule' => CodiceIva::SPECIAL_RULE_REVERSE_CHARGE,
            'conto_acquisti_id' => $expenseAccount->id,
            'conto_iva_credito_id' => $vatCreditAccount->id,
            'conto_iva_debito_id' => $vatDebitAccount->id,
            'conto_indetraibile_id' => $expenseAccount->id,
            'detraibilita_percent' => 50,
            'is_active' => true,
        ]);

        $invoice = ReceivedInvoice::create([
            'fatturapa_key' => 'RICEVUTA-TEST-RC50',
            'invoice_number' => 'FOR-RC-001',
            'invoice_date' => now()->toDateString(),
            'supplier_vat' => 'IT01234567890',
            'supplier_name' => 'Fornitore RC',
            'supplier_address' => 'Via Milano 10',
            'subtotal' => 100,
            'vat_amount' => 0,
            'total' => 100,
            'xml_file_path' => 'fatturapa/received/rc.xml',
            'xml_file_name' => 'rc.xml',
            'status' => 'received',
        ]);

        $invoice->lines()->create([
            'source_hash' => sha1('test-line-rc50'),
            'line_no' => 1,
            'descrizione' => 'Servizio reverse charge',
            'quantita' => 1,
            'prezzo_unitario' => 100,
            'imponibile' => 100,
            'aliquota_iva' => 22,
            'codice_iva_id' => $reverseChargeCode->id,
            'accounting_mode' => 'auto',
            'inventory_enabled' => false,
            'inventory_mode' => 'auto',
        ]);

        $primaNota = app(AccountingService::class)->registerPrimaNotaFromReceivedInvoice($invoice->fresh('lines'), $company);

        $movimenti = $primaNota->movimenti()->with(['conto', 'codiceIva'])->get();

        $this->assertEquals(122.00, (float) $movimenti->where('sezione', 'dare')->sum('importo'));
        $this->assertEquals(122.00, (float) $movimenti->where('sezione', 'avere')->sum('importo'));
        $this->assertEquals(111.00, (float) $movimenti->where('conto_id', $expenseAccount->id)->where('sezione', 'dare')->sum('importo'));

        $ivaCredito = $movimenti->first(fn ($m) => $m->conto?->system_key === 'vat_credit');
        $ivaDebito = $movimenti->first(fn ($m) => $m->conto?->system_key === 'vat_debit');
        $debitoFornitore = $movimenti->first(fn ($m) => $m->conto?->system_key === 'supplier_payable');

        $this->assertNotNull($ivaCredito);
        $this->assertNotNull($ivaDebito);
        $this->assertNotNull($debitoFornitore);
        $this->assertEquals(11.00, (float) $ivaCredito->importo);
        $this->assertEquals(22.00, (float) $ivaDebito->importo);
        $this->assertEquals(100.00, (float) $debitoFornitore->importo);
    }
}
