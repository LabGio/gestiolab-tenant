<?php

namespace Tests\Unit;

use App\Models\ReceivedInvoice;
use App\Models\Scadenza;
use App\Services\Accounting\AccountingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountingServiceReceivedInvoiceStatusTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpTenantContext();
    }

    public function test_sync_received_invoice_archive_status_archives_fully_paid_invoice(): void
    {
        $invoice = ReceivedInvoice::create([
            'fatturapa_key' => 'TEST-RI-003',
            'invoice_number' => 'FAT-003',
            'invoice_date' => '2026-07-30',
            'supplier_name' => 'Fornitore Test',
            'supplier_vat' => 'IT12345678901',
            'subtotal' => 100,
            'vat_amount' => 22,
            'total' => 122,
            'xml_file_path' => 'fatturapa/test.xml',
            'xml_file_name' => 'test.xml',
            'status' => ReceivedInvoice::STATUS_PROCESSED,
            'processed_at' => now(),
        ]);

        Scadenza::create([
            'received_invoice_id' => $invoice->id,
            'data_scadenza' => '2026-08-30',
            'importo' => 122,
            'importo_pagato' => 122,
            'stato' => 'paid',
            'descrizione' => 'Saldo fattura passiva',
        ]);

        /** @var AccountingService $service */
        $service = app(AccountingService::class);
        $archived = $service->syncReceivedInvoiceArchiveStatus($invoice);

        $invoice->refresh();

        $this->assertTrue($archived);
        $this->assertSame(ReceivedInvoice::STATUS_ARCHIVED, $invoice->status);
    }

    public function test_sync_received_invoice_archive_status_does_not_archive_with_open_balance(): void
    {
        $invoice = ReceivedInvoice::create([
            'fatturapa_key' => 'TEST-RI-004',
            'invoice_number' => 'FAT-004',
            'invoice_date' => '2026-07-30',
            'supplier_name' => 'Fornitore Test',
            'supplier_vat' => 'IT12345678901',
            'subtotal' => 100,
            'vat_amount' => 22,
            'total' => 122,
            'xml_file_path' => 'fatturapa/test.xml',
            'xml_file_name' => 'test.xml',
            'status' => ReceivedInvoice::STATUS_PROCESSED,
            'processed_at' => now(),
        ]);

        Scadenza::create([
            'received_invoice_id' => $invoice->id,
            'data_scadenza' => '2026-08-30',
            'importo' => 122,
            'importo_pagato' => 20,
            'stato' => 'partial',
            'descrizione' => 'Saldo fattura passiva',
        ]);

        /** @var AccountingService $service */
        $service = app(AccountingService::class);
        $archived = $service->syncReceivedInvoiceArchiveStatus($invoice);

        $invoice->refresh();

        $this->assertFalse($archived);
        $this->assertSame(ReceivedInvoice::STATUS_PROCESSED, $invoice->status);
    }
}
