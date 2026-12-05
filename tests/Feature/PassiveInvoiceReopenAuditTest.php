<?php

namespace Tests\Feature;

use App\Http\Controllers\PassiveInvoiceController;
use App\Models\ReceivedInvoice;
use App\Models\User;
use App\Services\PassiveInvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Mockery;
use Tests\TestCase;

class PassiveInvoiceReopenAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpTenantContext();
    }

    public function test_reopen_writes_audit_log_on_success(): void
    {
        $invoice = ReceivedInvoice::create([
            'fatturapa_key' => 'TEST-RI-AUDIT-001',
            'invoice_number' => 'FAT-AUDIT-001',
            'invoice_date' => '2026-07-31',
            'supplier_name' => 'Fornitore Audit',
            'supplier_vat' => 'IT12345678901',
            'subtotal' => 100,
            'vat_amount' => 22,
            'total' => 122,
            'xml_file_path' => 'fatturapa/test.xml',
            'xml_file_name' => 'test.xml',
            'status' => ReceivedInvoice::STATUS_ARCHIVED,
            'processed_at' => now(),
        ]);

        $user = User::factory()->create();
        $this->be($user);

        $service = Mockery::mock(PassiveInvoiceService::class);
        $service->shouldReceive('analyzeReopenReceivedInvoice')
            ->once()
            ->withArgs(fn (ReceivedInvoice $passedInvoice) => $passedInvoice->is($invoice))
            ->andReturn([
                'payments_count' => 1,
                'payments_total' => 122.0,
                'payment_prima_note_count' => 1,
                'movements_count' => 2,
                'serials_count' => 0,
            ]);
        $service->shouldReceive('reopenReceivedInvoice')
            ->once()
            ->withArgs(fn (ReceivedInvoice $passedInvoice) => $passedInvoice->is($invoice))
            ->andReturn([
                'reverted_movements' => 2,
                'deleted_payments' => 1,
                'deleted_scadenze' => 1,
                'reset_lines' => 3,
            ]);
        $this->app->instance(PassiveInvoiceService::class, $service);

        Log::shouldReceive('channel')->once()->with(config('audit.channel', 'audit'))->andReturnSelf();
        Log::shouldReceive('info')->once()->withArgs(function (string $message, array $context) use ($invoice, $user): bool {
            return $message === 'Passive invoice reopened'
                && ($context['actor']['id'] ?? null) === (string) $user->id
                && ($context['model']['id'] ?? null) === (string) $invoice->id
                && ($context['data']['original_status'] ?? null) === ReceivedInvoice::STATUS_ARCHIVED
                && ($context['data']['report']['deleted_payments'] ?? null) === 1;
        });

        $session = app('session')->driver();
        $session->start();
        $request = Request::create(route('passive-invoices.reopen', $invoice), 'POST', [], [], [], ['HTTP_REFERER' => route('passive-invoices.show', $invoice)]);
        $request->setLaravelSession($session);
        $this->app->instance('request', $request);

        $response = $this->app->make(PassiveInvoiceController::class)->reopen($invoice);

        $this->assertSame(302, $response->getStatusCode());
        $this->assertNotNull($session->get('success'));
    }

    public function test_reopen_writes_audit_log_on_failure(): void
    {
        $invoice = ReceivedInvoice::create([
            'fatturapa_key' => 'TEST-RI-AUDIT-002',
            'invoice_number' => 'FAT-AUDIT-002',
            'invoice_date' => '2026-07-31',
            'supplier_name' => 'Fornitore Audit',
            'supplier_vat' => 'IT12345678901',
            'subtotal' => 100,
            'vat_amount' => 22,
            'total' => 122,
            'xml_file_path' => 'fatturapa/test.xml',
            'xml_file_name' => 'test.xml',
            'status' => ReceivedInvoice::STATUS_PROCESSED,
            'processed_at' => now(),
        ]);

        $user = User::factory()->create();
        $this->be($user);

        $service = Mockery::mock(PassiveInvoiceService::class);
        $service->shouldReceive('analyzeReopenReceivedInvoice')
            ->once()
            ->withArgs(fn (ReceivedInvoice $passedInvoice) => $passedInvoice->is($invoice))
            ->andThrow(new \RuntimeException('Giacenza insufficiente per annullare il carico di Prodotto X.'));
        $service->shouldReceive('reopenReceivedInvoice')->never();
        $this->app->instance(PassiveInvoiceService::class, $service);

        Log::shouldReceive('warning')->once()->with('Riapertura fattura ricevuta fallita', [
            'invoice_id' => $invoice->id,
            'error' => 'RuntimeException',
        ]);
        Log::shouldReceive('channel')->once()->with(config('audit.channel', 'audit'))->andReturnSelf();
        Log::shouldReceive('warning')->once()->withArgs(function (string $message, array $context) use ($invoice, $user): bool {
            return $message === 'Passive invoice reopen blocked'
                && ($context['actor']['id'] ?? null) === (string) $user->id
                && ($context['model']['id'] ?? null) === (string) $invoice->id
                && ($context['data']['error'] ?? null) === 'RuntimeException';
        });

        $session = app('session')->driver();
        $session->start();
        $request = Request::create(route('passive-invoices.reopen', $invoice), 'POST', [], [], [], ['HTTP_REFERER' => route('passive-invoices.show', $invoice)]);
        $request->setLaravelSession($session);
        $this->app->instance('request', $request);

        $response = $this->app->make(PassiveInvoiceController::class)->reopen($invoice);

        $this->assertSame(302, $response->getStatusCode());
        $this->assertStringContainsString('Giacenza insufficiente', $session->get('error'));
    }
}
