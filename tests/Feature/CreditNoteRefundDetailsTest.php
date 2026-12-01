<?php

namespace Tests\Feature;

use App\Models\CreditNote;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\LegacyBusinessTestCase as TestCase;

class CreditNoteRefundDetailsTest extends TestCase
{
    use RefreshDatabase;

    public function test_refund_details_are_saved_updated_and_printed(): void
    {
        $this->actingAs(User::factory()->create());
        $customer = Customer::factory()->create(['company_name' => 'Cliente Rimborso SRL']);

        $payload = [
            'customer_name' => $customer->company_name,
            'quote_date' => '2026-10-24',
            'status' => 'issued',
            'total' => '100.00',
            'refund_method' => 'Bonifico bancario',
            'refund_date' => '2026-10-24',
            'refund_reference' => 'TRX-12345',
            'items' => [],
        ];

        $this->post(route('credit-notes.store'), $payload)
            ->assertRedirect(route('credit-notes.index'));

        $creditNote = CreditNote::query()->latest('id')->firstOrFail();
        $this->assertSame('Bonifico bancario', $creditNote->refund_method);
        $this->assertSame('2026-10-24', $creditNote->refund_date->toDateString());
        $this->assertSame('TRX-12345', $creditNote->refund_reference);

        $payload['refund_method'] = 'Carta';
        $payload['refund_date'] = '2026-10-25';
        $payload['refund_reference'] = 'TRX-67890';

        $this->put(route('credit-notes.update', $creditNote), $payload)
            ->assertRedirect(route('credit-notes.index'));

        $creditNote->refresh();
        $this->assertSame('Carta', $creditNote->refund_method);
        $this->assertSame('2026-10-25', $creditNote->refund_date->toDateString());
        $this->assertSame('TRX-67890', $creditNote->refund_reference);

        $html = view('credit-notes.pdf', [
            'creditNote' => $creditNote->load(
                'customer.paymentMethod',
                'customer.addresses',
                'invoice.customer.paymentMethod',
                'invoice.paymentMethod',
                'items.product.nature'
            ),
            'companyData' => [],
        ])->render();

        $this->assertStringContainsString('Modalità:</strong> Carta', $html);
        $this->assertStringContainsString('25/10/2026', $html);
        $this->assertStringContainsString('Riferimento:</strong> TRX-67890', $html);
    }
}
