<?php

namespace Tests\Feature;

use App\Http\Controllers\PassiveInvoiceController;
use App\Models\ReceivedInvoice;
use App\Models\ReceivedInvoiceLine;
use App\Services\PassiveInvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PassiveInvoiceWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpTenantContext();
    }

    #[DataProvider('lineHandlingCases')]
    public function test_update_lines_only_processes_handled_lines_when_automatic_steps_succeed(
        ?string $productId,
        string $expectedStatus,
        bool $expectedProcessed,
    ): void
    {
        app(\App\Services\TenantContext::class)->current()->featureSettings->update(['accounting' => false]);

        $invoice = ReceivedInvoice::create([
            'fatturapa_key' => 'TEST-RI-001',
            'invoice_number' => 'FAT-001',
            'invoice_date' => '2026-07-30',
            'supplier_name' => 'Fornitore Test',
            'supplier_vat' => 'IT12345678901',
            'subtotal' => 100,
            'vat_amount' => 22,
            'total' => 122,
            'xml_file_path' => 'fatturapa/test.xml',
            'xml_file_name' => 'test.xml',
            'status' => ReceivedInvoice::STATUS_RECEIVED,
        ]);

        $line = ReceivedInvoiceLine::create([
            'received_invoice_id' => $invoice->id,
            'source_hash' => 'line-hash-1',
            'line_no' => 1,
            'descrizione' => 'Riga test',
            'imponibile' => 100,
            'aliquota_iva' => 22,
        ]);

        $service = Mockery::mock(PassiveInvoiceService::class);
        $service->shouldReceive('applyInventoryMovementsForReceivedInvoice')
            ->once()
            ->withArgs(fn (ReceivedInvoice $passedInvoice) => $passedInvoice->is($invoice))
            ->andReturn(['created' => 0, 'skipped' => 0]);
        $this->app->instance(PassiveInvoiceService::class, $service);

        $session = app('session')->driver();
        $session->start();

        $request = Request::create(route('passive-invoices.lines.update', $invoice), 'POST', [
            'lines' => [
                $line->id => [
                    'inventory_enabled' => '0',
                    'product_id' => $productId,
                ],
            ],
        ], [], [], ['HTTP_REFERER' => route('passive-invoices.show', $invoice)]);
        $request->setLaravelSession($session);
        $this->app->instance('request', $request);

        $response = $this->app->make(PassiveInvoiceController::class)->updateLines($request, $invoice);

        $this->assertSame(302, $response->getStatusCode());
        $this->assertNotNull($session->get('success'));

        $invoice->refresh();

        $this->assertSame($expectedStatus, $invoice->status);
        if ($expectedProcessed) {
            $this->assertNotNull($invoice->processed_at);
        } else {
            $this->assertNull($invoice->processed_at);
        }
    }

    public static function lineHandlingCases(): array
    {
        return [
            'unhandled line remains received' => [null, ReceivedInvoice::STATUS_RECEIVED, false],
            'explicit no-product line is processed' => ['__none__', ReceivedInvoice::STATUS_PROCESSED, true],
        ];
    }

    public function test_update_lines_keeps_invoice_received_when_automatic_steps_fail(): void
    {
        app(\App\Services\TenantContext::class)->current()->featureSettings->update(['accounting' => false]);

        $invoice = ReceivedInvoice::create([
            'fatturapa_key' => 'TEST-RI-002',
            'invoice_number' => 'FAT-002',
            'invoice_date' => '2026-07-30',
            'supplier_name' => 'Fornitore Test',
            'supplier_vat' => 'IT12345678901',
            'subtotal' => 100,
            'vat_amount' => 22,
            'total' => 122,
            'xml_file_path' => 'fatturapa/test.xml',
            'xml_file_name' => 'test.xml',
            'status' => ReceivedInvoice::STATUS_RECEIVED,
        ]);

        $line = ReceivedInvoiceLine::create([
            'received_invoice_id' => $invoice->id,
            'source_hash' => 'line-hash-2',
            'line_no' => 1,
            'descrizione' => 'Riga test',
            'imponibile' => 100,
            'aliquota_iva' => 22,
        ]);

        $service = Mockery::mock(PassiveInvoiceService::class);
        $service->shouldReceive('applyInventoryMovementsForReceivedInvoice')
            ->once()
            ->withArgs(fn (ReceivedInvoice $passedInvoice) => $passedInvoice->is($invoice))
            ->andThrow(new \RuntimeException('inventory failed'));
        $this->app->instance(PassiveInvoiceService::class, $service);

        $session = app('session')->driver();
        $session->start();

        $request = Request::create(route('passive-invoices.lines.update', $invoice), 'POST', [
            'lines' => [
                $line->id => [
                    'inventory_enabled' => '0',
                    'product_id' => '__none__',
                ],
            ],
        ], [], [], ['HTTP_REFERER' => route('passive-invoices.show', $invoice)]);
        $request->setLaravelSession($session);
        $this->app->instance('request', $request);

        $response = $this->app->make(PassiveInvoiceController::class)->updateLines($request, $invoice);

        $this->assertSame(302, $response->getStatusCode());
        $this->assertTrue(str_contains((string) $session->get('success'), 'Stato fattura lasciato su RICEVUTA'));

        $invoice->refresh();

        $this->assertSame(ReceivedInvoice::STATUS_RECEIVED, $invoice->status);
        $this->assertNull($invoice->processed_at);
        $this->assertTrue($line->fresh()->isNoProduct());
    }

    public function test_batch_processing_reports_inventory_failure_and_continues_other_invoices(): void
    {
        app(\App\Services\TenantContext::class)->current()->featureSettings->update(['accounting' => false]);
        $invoices = [];
        foreach (['FAIL', 'OK'] as $suffix) {
            $invoice = ReceivedInvoice::create([
                'fatturapa_key' => 'BATCH-'.$suffix,
                'invoice_number' => $suffix,
                'invoice_date' => now(),
                'supplier_name' => 'Fornitore Test',
                'total' => 100,
                'xml_file_path' => 'fatturapa/test.xml',
                'xml_file_name' => 'test.xml',
                'status' => ReceivedInvoice::STATUS_RECEIVED,
            ]);
            ReceivedInvoiceLine::create([
                'received_invoice_id' => $invoice->id,
                'source_hash' => 'batch-'.$suffix,
                'line_no' => 1,
                'descrizione' => 'Riga test',
                'imponibile' => 100,
                'aliquota_iva' => 22,
                'meta' => ['product_match' => ['source' => 'no_product']],
            ]);
            $invoices[] = $invoice;
        }

        $service = Mockery::mock(PassiveInvoiceService::class)->makePartial();
        $service->shouldReceive('applyInventoryMovementsForReceivedInvoice')
            ->once()->withArgs(fn (ReceivedInvoice $invoice) => $invoice->is($invoices[0]))
            ->andThrow(new \RuntimeException('Errore magazzino'));
        $service->shouldReceive('applyInventoryMovementsForReceivedInvoice')
            ->once()->withArgs(fn (ReceivedInvoice $invoice) => $invoice->is($invoices[1]))
            ->andReturn(['created' => 0, 'skipped' => 0]);

        try {
            $service->processPendingReceivedInvoices();
            $this->fail('Il batch deve segnalare il fallimento.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('incompleta', $exception->getMessage());
        }
        $this->assertSame(ReceivedInvoice::STATUS_RECEIVED, $invoices[0]->fresh()->status);
        $this->assertSame(ReceivedInvoice::STATUS_PROCESSED, $invoices[1]->fresh()->status);
    }

    public function test_batch_archiving_reports_failure_and_continues_other_invoices(): void
    {
        $invoices = [];
        foreach (['FAIL', 'OK'] as $suffix) {
            $invoices[] = ReceivedInvoice::create([
                'fatturapa_key' => 'ARCHIVE-'.$suffix,
                'invoice_number' => $suffix,
                'invoice_date' => now()->subDays(100),
                'supplier_name' => 'Fornitore Test',
                'total' => 100,
                'xml_file_path' => 'fatturapa/test.xml',
                'xml_file_name' => 'test.xml',
                'status' => ReceivedInvoice::STATUS_PROCESSED,
                'processed_at' => now()->subDays(100),
            ]);
        }
        ReceivedInvoice::updating(function (ReceivedInvoice $invoice) use ($invoices): void {
            if ($invoice->is($invoices[0]) && $invoice->status === ReceivedInvoice::STATUS_ARCHIVED) {
                throw new \RuntimeException('Errore archiviazione');
            }
        });

        try {
            (new PassiveInvoiceService())->archiveOldReceivedInvoices(90);
            $this->fail('Il batch deve segnalare il fallimento.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('incompleta', $exception->getMessage());
        }
        $this->assertSame(ReceivedInvoice::STATUS_PROCESSED, $invoices[0]->fresh()->status);
        $this->assertSame(ReceivedInvoice::STATUS_ARCHIVED, $invoices[1]->fresh()->status);
    }

    public function test_batch_archiving_rechecks_status_before_archiving(): void
    {
        $invoice = ReceivedInvoice::create([
            'fatturapa_key' => 'ARCHIVE-CHANGED',
            'invoice_number' => 'CHANGED',
            'invoice_date' => now()->subDays(100),
            'supplier_name' => 'Fornitore Test',
            'total' => 100,
            'xml_file_path' => 'fatturapa/test.xml',
            'xml_file_name' => 'test.xml',
            'status' => ReceivedInvoice::STATUS_PROCESSED,
            'processed_at' => now()->subDays(100),
        ]);
        $changed = false;
        DB::listen(function ($query) use ($invoice, &$changed): void {
            if ($changed || !str_contains($query->sql, 'select * from `received_invoices`')
                || !str_contains($query->sql, '`processed_at`')) {
                return;
            }
            $changed = true;
            DB::table('received_invoices')->where('id', $invoice->id)->update([
                'status' => ReceivedInvoice::STATUS_RECEIVED,
                'processed_at' => null,
            ]);
        });

        $this->assertSame(0, (new PassiveInvoiceService())->archiveOldReceivedInvoices(90));
        $this->assertTrue($changed);
        $this->assertDatabaseHas('received_invoices', ['id' => $invoice->id, 'status' => ReceivedInvoice::STATUS_RECEIVED]);
    }
}
