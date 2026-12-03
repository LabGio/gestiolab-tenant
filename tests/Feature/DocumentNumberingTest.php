<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\Customer;
use App\Models\CustomerSubscription;
use App\Models\CompanyAddress;
use App\Models\CompanySetting;
use App\Models\CreditNote;
use App\Models\Ddt;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\PianoDeiConti;
use App\Models\Product;
use App\Models\Quote;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Ticket;
use App\Http\Middleware\BlockBusinessDuringTransition;
use App\Mail\DdtPdfMail;
use App\Mail\InvoicePdfMail;
use App\Mail\QuotePdfMail;
use App\Services\DocumentNumbering;
use App\Services\Accounting\AccountingService;
use App\Services\CreditNoteFatturaPaXmlGenerator;
use App\Services\InvoiceScadenzaService;
use App\Services\CompanyService;
use App\Services\FatturaXmlGenerator;
use App\Services\FatturaXmlPreflightService;
use App\Services\CreateInvoiceFromDdts;
use App\Services\CustomerSubscriptionInvoicingService;
use App\Services\TicketInvoicingService;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\Process\Process;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DocumentNumberingTest extends TestCase
{
    use RefreshDatabase;

    public function test_counters_are_isolated_by_tenant_type_and_year(): void
    {
        $a = $this->tenantWithNumbers(42);
        $b = $this->tenantWithNumbers(7);
        $context = app(TenantContext::class);
        $service = app(DocumentNumbering::class);
        $issue = fn (Tenant $tenant, string $type, int $year) => $context->runForJob(
            $tenant->id,
            fn () => $service->issue($type, $year, fn (string $number) => $number),
        );

        $this->assertSame('FAT2026-000042', $issue($a, 'invoice', 2026));
        $this->assertSame('FAT2026-000043', $issue($a, 'invoice', 2026));
        $this->assertSame('FAT2026-000007', $issue($b, 'invoice', 2026));
        $this->assertSame('NC2026-000001', $issue($a, 'credit_note', 2026));
        $this->assertSame('FAT2027-000001', $issue($a, 'invoice', 2027));
    }

    public function test_failed_document_write_rolls_back_the_counter(): void
    {
        $tenant = $this->tenantWithNumbers(42);
        app(TenantContext::class)->runForJob($tenant->id, function () use ($tenant): void {
            $numbering = app(DocumentNumbering::class);
            try {
                $numbering->issue('invoice', 2026, function (): void {
                    throw new RuntimeException('Salvataggio fallito.');
                });
                $this->fail('Il salvataggio fallito deve essere segnalato.');
            } catch (RuntimeException $exception) {
                $this->assertSame('Salvataggio fallito.', $exception->getMessage());
            }
            $this->assertFalse(DB::table('document_counters')->where('tenant_id', $tenant->id)->exists());
            $this->assertSame('FAT2026-000042', $numbering->issue('invoice', 2026, fn (string $number) => $number));
        });
    }

    public function test_nested_issuance_cannot_allocate_the_same_number(): void
    {
        $tenant = $this->tenantWithNumbers(42);
        app(TenantContext::class)->runForJob($tenant->id, function (): void {
            $numbering = app(DocumentNumbering::class);
            $numbers = $numbering->issue('invoice', 2026, fn (string $first) => [
                $first,
                $numbering->issue('invoice', 2026, fn (string $second) => $second),
            ]);
            $this->assertSame(['FAT2026-000042', 'FAT2026-000043'], $numbers);
        });
    }

    #[DataProvider('documents')]
    public function test_drafts_do_not_consume_numbers_and_confirmation_is_permanent(
        string $model, string $dateColumn, string $numberColumn, string $confirmed, string $prefix
    ): void {
        $tenant = $this->tenantWithNumbers(1);
        app(TenantContext::class)->runForJob($tenant->id, function () use ($model, $dateColumn, $numberColumn, $confirmed, $prefix): void {
            $customer = Customer::factory()->create();
            $attributes = ['customer_id' => $customer->id, $dateColumn => '2026-03-01', 'status' => 'draft', 'total' => 0];
            $discarded = $model::create($attributes);
            $this->assertNull($discarded->$numberColumn);
            $discarded->delete();

            $document = $model::create($attributes);
            $document->update([$dateColumn => '2027-01-01']);
            $document->update([$dateColumn => '2026-03-01', 'status' => $confirmed]);
            $this->assertSame("{$prefix}2026-000001", $document->$numberColumn);
            try {
                $document->update([$dateColumn => '2027-01-01']);
                $this->fail('Il cambio di anno deve essere rifiutato.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey($dateColumn, $exception->errors());
            }
            $document->refresh();
            $document->delete();
            $next = $model::create($attributes);
            $next->update(['status' => $confirmed]);
            $this->assertSame("{$prefix}2026-000002", $next->$numberColumn);
        });
    }

    public static function documents(): array
    {
        return [
            'fattura' => [Invoice::class, 'invoice_date', 'invoice_number', 'issued', 'FAT'],
            'nota' => [CreditNote::class, 'credit_note_date', 'credit_note_number', 'issued', 'NC'],
            'ddt' => [Ddt::class, 'ddt_date', 'ddt_number', 'confirmed', 'DDT'],
            'preventivo' => [Quote::class, 'quote_date', 'quote_number', 'confirmed', 'QUO'],
            'ordine' => [Order::class, 'order_date', 'order_number', 'pending', 'ORD'],
        ];
    }

    public function test_stale_and_partially_loaded_documents_keep_the_assigned_number(): void
    {
        $tenant = $this->tenantWithNumbers(1);
        app(TenantContext::class)->runForJob($tenant->id, function () use ($tenant): void {
            $customer = Customer::factory()->create();
            $invoice = Invoice::create([
                'customer_id' => $customer->id, 'invoice_date' => '2026-03-01',
                'status' => 'draft', 'total' => 0,
            ]);
            $stale = Invoice::findOrFail($invoice->id);
            $invoice->update(['status' => 'issued']);
            $stale->update(['status' => 'issued']);
            $this->assertSame('FAT2026-000001', $stale->invoice_number);
            $this->assertSame(2, (int) DB::table('document_counters')->where('tenant_id', $tenant->id)->value('next_number'));

            $partial = Invoice::query()->select('id', 'tenant_id', 'status')->findOrFail($invoice->id);
            $partial->update(['notes' => 'Aggiornata']);
            $this->assertSame('FAT2026-000001', $partial->fresh()->invoice_number);
        });
    }

    public function test_unknown_document_status_is_rejected_by_forms(): void
    {
        $this->withoutMiddleware(BlockBusinessDuringTransition::class);
        $tenant = $this->tenantWithNumbers(1);
        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $user->assignRole(Role::findOrCreate('admin', 'web'));
        $customer = app(TenantContext::class)->runForJob($tenant->id, fn () => Customer::factory()->create());
        $this->actingAs($user);

        foreach ([
            ['invoices.store', 'invoice_date'],
            ['credit-notes.store', 'quote_date'],
            ['ddts.store', 'ddt_date'],
            ['quotes.store', 'quote_date'],
            ['orders.store', 'order_date'],
        ] as [$route, $date]) {
            $this->post(route($route), [
                'customer_name' => $customer->company_name, $date => '2026-03-01',
                'status' => 'invalid', 'total' => 0, 'items' => [],
            ])->assertSessionHasErrors('status');
        }
        $this->assertFalse(DB::table('document_counters')->where('tenant_id', $tenant->id)->exists());
    }

    public function test_failed_item_save_rolls_back_document_and_number(): void
    {
        $this->withoutMiddleware(BlockBusinessDuringTransition::class);
        $tenant = $this->tenantWithNumbers(1);
        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $user->assignRole(Role::findOrCreate('admin', 'web'));
        $customer = app(TenantContext::class)->runForJob($tenant->id, fn () => Customer::factory()->create());
        $product = app(TenantContext::class)->runForJob($tenant->id, fn () => Product::factory()->create());
        $this->actingAs($user);
        $this->withoutExceptionHandling();

        foreach ([
            ['invoices.store', 'invoice_date', 'issued', 'invoices', 'InvoiceItem'],
            ['ddts.store', 'ddt_date', 'confirmed', 'ddts', 'DdtItem'],
            ['credit-notes.store', 'quote_date', 'issued', 'credit_notes', 'CreditNoteItem'],
            ['quotes.store', 'quote_date', 'confirmed', 'quotes', 'QuoteItem'],
            ['orders.store', 'order_date', 'pending', 'orders', 'OrderItem'],
        ] as [$route, $date, $status, $table, $itemModel]) {
            $event = "eloquent.creating: App\\Models\\$itemModel";
            Event::listen($event, fn () => throw new RuntimeException('Errore salvataggio riga'));
            try {
                $this->post(route($route), [
                    'customer_name' => $customer->company_name, $date => '2026-03-01',
                    'status' => $status, 'total' => 10,
                    'items' => [['product_id' => $product->id, 'quantity' => 1, 'price' => 10, 'vat_rate' => 22, 'subtotal' => 10]],
                ]);
                $this->fail('Il salvataggio della riga doveva fallire.');
            } catch (RuntimeException $exception) {
                $this->assertSame('Errore salvataggio riga', $exception->getMessage());
            } finally {
                Event::forget($event);
            }
            $this->assertFalse(DB::table($table)->where('tenant_id', $tenant->id)->exists());
        }
        $this->assertFalse(DB::table('document_counters')->where('tenant_id', $tenant->id)->exists());
    }

    public function test_failed_invoice_item_update_rolls_back_confirmation_and_number(): void
    {
        $this->withoutMiddleware(BlockBusinessDuringTransition::class);
        $tenant = $this->tenantWithNumbers(1);
        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $user->assignRole(Role::findOrCreate('admin', 'web'));
        [$customer, $product, $invoice] = app(TenantContext::class)->runForJob($tenant->id, function () {
            $customer = Customer::factory()->create();
            $product = Product::factory()->create();
            $invoice = Invoice::create([
                'customer_id' => $customer->id, 'invoice_date' => '2026-03-01',
                'status' => 'draft', 'total' => 10,
            ]);
            $invoice->items()->create(['product_id' => $product->id, 'quantity' => 1, 'price' => 10, 'subtotal' => 10]);
            return [$customer, $product, $invoice];
        });
        $this->actingAs($user)->withoutExceptionHandling();
        $event = 'eloquent.creating: App\Models\InvoiceItem';
        Event::listen($event, fn () => throw new RuntimeException('Errore salvataggio riga'));
        try {
            $this->put(route('invoices.update', $invoice), [
                'customer_name' => $customer->company_name, 'invoice_date' => '2026-03-01',
                'status' => 'issued', 'total' => 10,
                'items' => [['product_id' => $product->id, 'quantity' => 1, 'price' => 10, 'vat_rate' => 22, 'subtotal' => 10]],
            ]);
            $this->fail('Il salvataggio della riga doveva fallire.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Errore salvataggio riga', $exception->getMessage());
        } finally {
            Event::forget($event);
        }
        $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'status' => 'draft', 'invoice_number' => null]);
        $this->assertDatabaseHas('invoice_items', ['invoice_id' => $invoice->id, 'product_id' => $product->id]);
        $this->assertFalse(DB::table('document_counters')->where('tenant_id', $tenant->id)->exists());
    }

    public function test_invoice_is_accounted_and_scheduled_only_when_issued(): void
    {
        $this->withoutMiddleware(BlockBusinessDuringTransition::class);
        $tenant = $this->tenantWithNumbers(1);
        $tenant->featureSettings->update(['accounting' => true]);
        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $user->assignRole(Role::findOrCreate('admin', 'web'));
        [$customer, $product, $paymentMethod] = app(TenantContext::class)->runForJob($tenant->id, function () {
            CompanySetting::factory()->create(['is_active' => true]);
            $method = PaymentMethod::create([
                'name' => 'Bonifico 30 giorni', 'code' => 'BON30', 'method_type' => 'BONIFICO',
                'installment_plan' => '30', 'due_reference' => 'DT', 'is_active' => true,
            ]);
            return [
                Customer::factory()->create(['payment_method_id' => $method->id]),
                Product::factory()->create(['selling_price' => 100, 'vat_rate' => 22]),
                $method,
            ];
        });
        $this->actingAs($user);
        $payload = [
            'customer_name' => $customer->company_name, 'payment_method_id' => $paymentMethod->id,
            'invoice_date' => '2026-03-01', 'status' => 'draft', 'total' => 122,
            'items' => [['product_id' => $product->id, 'quantity' => 1, 'price' => 100, 'vat_rate' => 22, 'subtotal' => 100]],
        ];
        $this->post(route('invoices.store'), $payload)->assertRedirect(route('invoices.index'));
        $invoice = app(TenantContext::class)->runForJob($tenant->id, fn () => Invoice::query()->firstOrFail());
        $this->assertDatabaseMissing('scadenze', ['invoice_id' => $invoice->id]);
        $this->assertDatabaseMissing('prima_note', ['invoice_id' => $invoice->id]);

        $this->put(route('invoices.update', $invoice), array_replace($payload, ['status' => 'issued']))
            ->assertRedirect(route('invoices.index'));
        $this->assertDatabaseHas('scadenze', ['invoice_id' => $invoice->id]);
        $this->assertDatabaseHas('prima_note', ['invoice_id' => $invoice->id, 'tipo' => 'emissione_fattura_attiva']);
    }

    public function test_draft_is_rejected_by_accounting_scheduling_and_related_credit_note_xml(): void
    {
        $tenant = $this->tenantWithNumbers(1);
        app(TenantContext::class)->runForJob($tenant->id, function (): void {
            $customer = Customer::factory()->create();
            $invoice = Invoice::create([
                'customer_id' => $customer->id, 'invoice_date' => '2026-03-01',
                'status' => 'draft', 'total' => 0,
            ]);
            $creditNote = CreditNote::create([
                'customer_id' => $customer->id, 'invoice_id' => $invoice->id,
                'credit_note_date' => '2026-03-01', 'status' => 'issued', 'total' => 0,
            ]);
            foreach ([
                fn () => app(InvoiceScadenzaService::class)->syncForInvoice($invoice),
                fn () => app(AccountingService::class)->registerPrimaNotaFromInvoice($invoice),
                fn () => (new CreditNoteFatturaPaXmlGenerator($creditNote))->generate(),
            ] as $operation) {
                try {
                    $operation();
                    $this->fail('La fattura in bozza deve essere rifiutata.');
                } catch (ValidationException $exception) {
                    $this->assertArrayHasKey('status', $exception->errors());
                }
            }
        });
    }

    public function test_automatic_invoice_drafts_have_no_number_or_accounting_entries(): void
    {
        $tenant = $this->tenantWithNumbers(1);
        app(TenantContext::class)->runForJob($tenant->id, function () use ($tenant): void {
            $method = PaymentMethod::create([
                'name' => 'Bonifico 30 giorni', 'code' => 'BON30', 'method_type' => 'BONIFICO',
                'installment_plan' => '30', 'due_reference' => 'DT', 'is_active' => true,
            ]);
            $customer = Customer::factory()->create(['payment_method_id' => $method->id]);
            $product = Product::factory()->create();
            $ddt = Ddt::create([
                'customer_id' => $customer->id, 'ddt_date' => now(), 'status' => 'confirmed', 'total' => 100,
            ]);
            $ddt->items()->create(['product_id' => $product->id, 'quantity' => 1, 'price' => 100, 'subtotal' => 100]);
            $plan = Subscription::create([
                'name' => 'Assistenza', 'type' => 'hourly', 'monthly_hours' => 2,
                'price' => 100, 'hourly_rate' => 50, 'duration_months' => 1, 'is_active' => true,
            ]);
            $subscription = CustomerSubscription::create([
                'customer_id' => $customer->id, 'subscription_id' => $plan->id,
                'start_date' => now()->toDateString(), 'end_date' => now()->addMonth()->toDateString(),
                'monthly_hours' => 2, 'remaining_minutes' => 120, 'deferred_minutes' => 0,
                'negative_minutes_limit' => 0, 'extra_billing_mode' => 'invoice_immediate',
                'expiration_policy' => 'expire', 'status' => 'active',
            ]);
            $ticket = Ticket::create([
                'customer_id' => $customer->id, 'title' => 'Intervento', 'status' => 'closed', 'worked_minutes' => 60,
            ]);
            $invoices = [
                app(CreateInvoiceFromDdts::class)->execute([$ddt]),
                app(CustomerSubscriptionInvoicingService::class)->createDraftInvoiceForSubscription($subscription),
                app(TicketInvoicingService::class)->createDraftInvoiceFromTicket($ticket),
            ];
            foreach ($invoices as $invoice) {
                $this->assertSame('draft', $invoice->status);
                $this->assertNull($invoice->invoice_number);
                $this->assertGreaterThan(0, $invoice->items()->count());
                $this->assertDatabaseMissing('scadenze', ['invoice_id' => $invoice->id]);
                $this->assertDatabaseMissing('prima_note', ['invoice_id' => $invoice->id]);
            }
            $this->assertFalse(DB::table('document_counters')->where('tenant_id', $tenant->id)->where('document_type', 'invoice')->exists());
        });
    }

    public function test_document_forms_render_without_number_previews(): void
    {
        $this->withoutMiddleware(BlockBusinessDuringTransition::class);
        $tenant = $this->tenantWithNumbers(1);
        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $user->assignRole(Role::findOrCreate('admin', 'web'));
        $documents = app(TenantContext::class)->runForJob($tenant->id, function () {
            $customer = Customer::factory()->create();
            $common = ['customer_id' => $customer->id, 'status' => 'draft', 'total' => 0];
            return [
                'invoices' => Invoice::create($common + ['invoice_date' => '2026-03-01']),
                'ddts' => Ddt::create($common + ['ddt_date' => '2026-03-01']),
                'quotes' => Quote::create($common + ['quote_date' => '2026-03-01']),
                'orders' => Order::create($common + ['order_date' => '2026-03-01']),
                'credit-notes' => CreditNote::create($common + ['credit_note_date' => '2026-03-01']),
            ];
        });
        $this->actingAs($user);
        foreach ($documents as $name => $document) {
            $this->get(route("$name.create"))->assertOk()->assertDontSee('predictedSelectContainer');
            $this->get(route("$name.edit", $document))->assertOk()->assertDontSee('predictedSelectContainer');
        }
        $this->get(route('invoices.create2'))->assertOk()->assertDontSee('predictedSelectContainer');
        $this->get(route('invoices.credit-notes.create', $documents['invoices']))
            ->assertOk()->assertSee('bozza (ID');
    }

    public function test_xml_pdf_company_data_and_chart_of_accounts_are_tenant_isolated(): void
    {
        $a = $this->tenantWithNumbers(1);
        $b = $this->tenantWithNumbers(1);
        $context = app(TenantContext::class);
        $results = [];
        foreach ([$a, $b] as $index => $tenant) {
            $name = $index === 0 ? 'Impresa Alfa' : 'Impresa Beta';
            $otherName = $index === 0 ? 'Impresa Beta' : 'Impresa Alfa';
            $results[] = $context->runForJob($tenant->id, function () use ($name, $otherName, $index) {
                \App\Models\TenantFatturapaSettings::current()->update([
                    'xml_progressivo_invio' => $index === 0 ? 'A0001' : 'B0001',
                    'xml_sistema_emittente' => 'A&B',
                ]);
                $logo = $index === 0 ? 'storage/company-logos/alfa.png' : 'storage/company-logos/beta.png';
                $address = $index === 0 ? 'Via Alfa 1' : 'Via Beta 2';
                $company = CompanySetting::factory()->create([
                    'company_name' => $name, 'is_active' => true, 'logo_path' => $logo,
                ]);
                CompanyAddress::factory()->for($company)->legal()->default()->create(['address' => $address]);
                $customer = Customer::factory()->create();
                $invoice = Invoice::create([
                    'customer_id' => $customer->id, 'invoice_date' => '2026-03-01', 'status' => 'issued', 'total' => 0,
                ]);
                $creditNote = CreditNote::create([
                    'customer_id' => $customer->id, 'credit_note_date' => '2026-03-01', 'status' => 'issued', 'total' => 0,
                ]);
                $xml = (new FatturaXmlGenerator($invoice))->generate();
                $this->assertStringContainsString('<ProgressivoInvio>'.($index === 0 ? 'A0001' : 'B0001').'</ProgressivoInvio>', $xml);
                $this->assertStringContainsString('SistemaEmittente="A&amp;B"', $xml);
                $this->assertStringContainsString($name, $xml);
                $this->assertStringNotContainsString($otherName, $xml);
                $this->assertStringContainsString($address, $xml);
                $creditXml = (new CreditNoteFatturaPaXmlGenerator($creditNote))->generate()['xml'];
                $this->assertStringContainsString('<ProgressivoInvio>'.($index === 0 ? 'A0001' : 'B0001').'</ProgressivoInvio>', $creditXml);
                $this->assertStringContainsString($name, $creditXml);
                $this->assertStringNotContainsString($otherName, $creditXml);
                $companyData = app(CompanyService::class)->getCompanyDataForPdf();
                $this->assertSame($name, $companyData['name']);
                $this->assertSame($logo, $companyData['logo_path']);
                $this->assertStringContainsString($address, $companyData['address']);
                $html = view('invoices.pdf', ['invoice' => $invoice, 'companyData' => $companyData])->render();
                $this->assertStringContainsString($name, $html);
                $this->assertStringNotContainsString($otherName, $html);
                $chart = PianoDeiConti::defaultFor($company);
                $this->assertSame((int) $company->tenant_id, (int) $chart->tenant_id);
                return [$company, $invoice, $creditNote, $chart];
            });
        }
        $this->assertSame($results[0][1]->invoice_number, $results[1][1]->invoice_number);
        $this->assertNotSame($results[0][3]->id, $results[1][3]->id);

        $context->runForJob($b->id, function () use ($results): void {
            [$foreignCompany, $foreignInvoice, $foreignCreditNote] = $results[0];
            foreach ([
                fn () => new FatturaXmlGenerator($foreignInvoice),
                fn () => new CreditNoteFatturaPaXmlGenerator($foreignCreditNote),
                fn () => app(FatturaXmlPreflightService::class)->validateInvoice($foreignInvoice),
                fn () => app(AccountingService::class)->registerPrimaNotaFromInvoice($foreignInvoice),
                fn () => PianoDeiConti::defaultFor($foreignCompany),
            ] as $operation) {
                try {
                    $operation();
                    $this->fail('Il documento o la configurazione di un altro tenant deve essere rifiutato.');
                } catch (AuthorizationException $exception) {
                    $this->assertNotEmpty($exception->getMessage());
                }
            }
        });
    }

    public function test_draft_pdfs_are_identified_and_draft_sending_is_blocked(): void
    {
        $this->withoutMiddleware(BlockBusinessDuringTransition::class);
        Mail::fake();
        $tenant = $this->tenantWithNumbers(1);
        $tenant->featureSettings->update(['fatturapa_send' => true]);
        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $user->assignRole(Role::findOrCreate('admin', 'web'));
        [$invoice, $ddt, $quote, $order, $creditNote] = app(TenantContext::class)->runForJob($tenant->id, function () {
            $customer = Customer::factory()->create();
            $common = ['customer_id' => $customer->id, 'status' => 'draft', 'total' => 0];

            return [
                Invoice::create($common + ['invoice_date' => '2026-03-01']),
                Ddt::create($common + ['ddt_date' => '2026-03-01']),
                Quote::create($common + ['quote_date' => '2026-03-01']),
                Order::create($common + ['order_date' => '2026-03-01']),
                CreditNote::create($common + ['credit_note_date' => '2026-03-01']),
            ];
        });

        app(TenantContext::class)->runForJob($tenant->id, function () use ($invoice, $ddt, $quote, $order, $creditNote): void {
            foreach ([
                ['invoices.pdf', ['invoice' => $invoice]],
                ['ddts.pdf', ['ddt' => $ddt]],
                ['quotes.pdf', ['quote' => $quote]],
                ['orders.pdf', ['order' => $order]],
                ['credit-notes.pdf', ['creditNote' => $creditNote]],
            ] as [$view, $data]) {
                $this->assertStringContainsString('BOZZA', view($view, $data + ['companyData' => []])->render());
            }
        });

        $this->actingAs($user);
        foreach ([
            ['invoices.pdf', $invoice],
            ['ddts.pdf', $ddt],
            ['quotes.pdf', $quote],
            ['orders.pdf', $order],
            ['credit-notes.pdf', $creditNote],
        ] as [$route, $document]) {
            $this->get(route($route, $document))->assertOk()->assertHeader('content-type', 'application/pdf');
        }
        $this->post(route('invoices.send_pdf_email', $invoice))->assertSessionHasErrors('status');
        $this->post(route('ddts.send_pdf_email', $ddt))->assertSessionHasErrors('status');
        $this->post(route('quotes.send_pdf_email', $quote))->assertSessionHas('error');
        $this->get(route('invoices.generate_xml', $invoice))->assertSessionHasErrors('status');
        $this->get(route('credit-notes.generate_xml', $creditNote))->assertSessionHasErrors('status');
        $this->post(route('fatturapa.send', $invoice))->assertSessionHasErrors('status');
        $this->post(route('fatturapa.credit-notes.send', $creditNote))->assertSessionHasErrors('status');
        Mail::assertNothingSent();
    }

    public function test_confirmed_documents_can_be_sent_by_email(): void
    {
        $this->withoutMiddleware(BlockBusinessDuringTransition::class);
        Mail::fake();
        $tenant = $this->tenantWithNumbers(1);
        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $user->assignRole(Role::findOrCreate('admin', 'web'));
        [$invoice, $ddt, $quote] = app(TenantContext::class)->runForJob($tenant->id, function () {
            $customer = Customer::factory()->create(['email' => 'cliente@example.test']);
            $common = ['customer_id' => $customer->id, 'total' => 0];
            return [
                Invoice::create($common + ['invoice_date' => '2026-03-01', 'status' => 'issued']),
                Ddt::create($common + ['ddt_date' => '2026-03-01', 'status' => 'confirmed']),
                Quote::create($common + ['quote_date' => '2026-03-01', 'status' => 'confirmed']),
            ];
        });
        $this->actingAs($user);
        foreach ([
            ['invoices.send_pdf_email', $invoice],
            ['ddts.send_pdf_email', $ddt],
            ['quotes.send_pdf_email', $quote],
        ] as [$route, $document]) {
            $this->post(route($route, $document))->assertSessionHas('success');
        }
        Mail::assertSent(InvoicePdfMail::class, 1);
        Mail::assertSent(DdtPdfMail::class, 1);
        Mail::assertSent(QuotePdfMail::class, 1);
    }

    public function test_concurrent_requests_allocate_distinct_numbers(): void
    {
        $connection = DB::connectUsing('numbering_race_fixture', config('database.connections.'.DB::getDefaultConnection()));
        if ($connection->getDatabaseName() !== 'laravel_gestiolab_tenant_test') {
            throw new RuntimeException('Database di test inatteso.');
        }

        $tenantId = null;
        $customerId = null;
        $processes = [];
        try {
            $tenantId = $connection->table('tenants')->insertGetId([
                'name' => 'Prova concorrenza numerazione', 'status' => Tenant::STATUS_ACTIVE,
            ]);
            $connection->table('tenant_document_numbering')->insert([
                'tenant_id' => $tenantId, 'start_year' => 2026,
                'invoice_start' => 42, 'credit_note_start' => 1,
                'ddt_start' => 1, 'quote_start' => 1, 'order_start' => 1,
            ]);
            $customerId = $connection->table('subjects')->insertGetId([
                'tenant_id' => $tenantId, 'company_name' => 'Cliente concorrenza', 'is_customer' => true,
            ]);

            for ($i = 0; $i < 2; $i++) {
                $process = new Process(
                    [PHP_BINARY, '-r', $this->requestScript(), (string) $tenantId, (string) $customerId],
                    base_path(),
                    ['APP_ENV' => 'testing', 'DB_DATABASE' => 'laravel_gestiolab_tenant_test', 'AUDIT_ENABLED' => 'false'],
                    null,
                    15,
                );
                $process->start();
                $processes[] = $process;
            }
            $numbers = [];
            foreach ($processes as $process) {
                $process->wait();
                $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());
                $numbers[] = trim($process->getOutput());
            }
            sort($numbers);
            $this->assertSame(['FAT2026-000042', 'FAT2026-000043'], $numbers);
            $this->assertSame(44, (int) $connection->table('document_counters')->where('tenant_id', $tenantId)->value('next_number'));
            $this->assertSame(2, $connection->table('invoices')->where('tenant_id', $tenantId)->count());

            $draftId = $connection->table('invoices')->insertGetId([
                'tenant_id' => $tenantId, 'customer_id' => $customerId,
                'invoice_date' => '2026-03-01', 'status' => 'draft', 'total' => 0,
            ]);
            $connection->beginTransaction();
            $connection->table('tenants')->where('id', $tenantId)->lockForUpdate()->first();
            $processes = [];
            for ($i = 0; $i < 2; $i++) {
                $process = new Process(
                    [PHP_BINARY, '-r', $this->requestScript(), (string) $tenantId, (string) $customerId, (string) $draftId],
                    base_path(),
                    ['APP_ENV' => 'testing', 'DB_DATABASE' => 'laravel_gestiolab_tenant_test', 'AUDIT_ENABLED' => 'false'],
                    null,
                    15,
                );
                $process->start();
                $processes[] = $process;
            }
            $deadline = microtime(true) + 10;
            foreach ($processes as $process) {
                while (!str_contains($process->getOutput(), "READY\n") && $process->isRunning() && microtime(true) < $deadline) {
                    usleep(10000);
                }
                $this->assertStringContainsString("READY\n", $process->getOutput(), $process->getErrorOutput());
            }
            $connection->commit();
            foreach ($processes as $process) {
                $process->wait();
                $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());
                $this->assertSame("READY\nFAT2026-000044", trim($process->getOutput()));
            }
            $this->assertSame(45, (int) $connection->table('document_counters')->where('tenant_id', $tenantId)->value('next_number'));
        } finally {
            if ($connection->transactionLevel() > 0) {
                $connection->rollBack();
            }
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop();
                }
            }
            if ($tenantId !== null) {
                $connection->table('invoices')->where('tenant_id', $tenantId)->delete();
                if ($customerId !== null) {
                    $connection->table('subjects')->where('id', $customerId)->delete();
                }
                $connection->table('document_counters')->where('tenant_id', $tenantId)->delete();
                $connection->table('tenant_document_numbering')->where('tenant_id', $tenantId)->delete();
                $connection->table('tenants')->where('id', $tenantId)->delete();
            }
            DB::purge('numbering_race_fixture');
        }
    }

    private function requestScript(): string
    {
        return <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (Illuminate\Support\Facades\DB::connection()->getDatabaseName() !== 'laravel_gestiolab_tenant_test') {
    throw new RuntimeException('Database di test inatteso.');
}
echo app(App\Services\TenantContext::class)->runForJob((int) $argv[1], function () use ($argv) {
    if (isset($argv[3])) {
        $invoice = App\Models\Invoice::findOrFail((int) $argv[3]);
        echo "READY\n";
        flush();
        $invoice->update(['status' => 'issued']);
        return $invoice->invoice_number;
    }

    return App\Models\Invoice::create([
        'customer_id' => (int) $argv[2],
        'invoice_date' => '2026-03-01',
        'status' => 'issued',
        'total' => 0,
    ])->invoice_number;
});
PHP;
    }

    private function tenantWithNumbers(int $invoiceStart): Tenant
    {
        $tenant = Tenant::create(['name' => 'Azienda', 'status' => Tenant::STATUS_ACTIVE]);
        $tenant->documentNumbering()->update([
            'start_year' => 2026,
            'invoice_start' => $invoiceStart,
            'credit_note_start' => 1,
            'ddt_start' => 1,
            'quote_start' => 1,
            'order_start' => 1,
        ]);

        return $tenant;
    }
}
