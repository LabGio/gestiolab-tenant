<?php

namespace Tests\Feature;

use App\Http\Controllers\PassiveInvoiceController;
use App\Models\ReceivedInvoice;
use App\Models\ReceivedInvoiceLine;
use App\Services\PassiveInvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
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
}
