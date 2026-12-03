<?php

namespace Tests\Feature;

use App\Models\AdvanceInvoiceRelation;
use App\Models\Customer;
use App\Models\Ddt;
use App\Models\InboundDdt;
use App\Models\InboundDdtItem;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Quote;
use App\Models\Tenant;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\TenantContext;
use App\Services\AssistanceNotificationService;
use App\Services\QuoteWorkflowService;
use App\Services\WorkOrderDdtService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TenantModelWriteIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_updates_cannot_transfer_records_or_change_associations_across_tenants(): void
    {
        $a = Tenant::create(['name' => 'A', 'status' => Tenant::STATUS_ACTIVE]);
        $b = Tenant::create(['name' => 'B', 'status' => Tenant::STATUS_ACTIVE]);
        $this->resolveTenant($a);
        $categoryA = ProductCategory::create(['name' => 'A']);
        $product = $this->product($categoryA, 'A');

        $this->resolveTenant($b);
        $categoryB = ProductCategory::create(['name' => 'B']);
        $this->assertRejected(fn () => $product->update(['name' => 'Altro tenant']));
        $this->assertRejected(fn () => $product->delete());

        $this->resolveTenant($a);
        $this->assertRejected(fn () => $product->update(['tenant_id' => $b->id]));
        $product->refresh();
        $this->assertRejected(fn () => $product->update(['category_id' => $categoryB->id]));
        $this->assertDatabaseHas('products', [
            'id' => $product->id, 'tenant_id' => $a->id, 'category_id' => $categoryA->id, 'name' => 'A',
        ]);
    }

    public function test_children_are_scoped_and_reject_cross_tenant_parents(): void
    {
        $a = Tenant::create(['name' => 'A', 'status' => Tenant::STATUS_ACTIVE]);
        $b = Tenant::create(['name' => 'B', 'status' => Tenant::STATUS_ACTIVE]);
        $this->resolveTenant($a);
        $customer = $this->customer('A');
        $product = $this->product(ProductCategory::create(['name' => 'A']), 'A');
        $inbound = InboundDdt::create([
            'document_number' => 'A', 'document_date' => '2026-12-02', 'principal_customer_id' => $customer->id,
        ]);
        $item = $inbound->items()->create(['product_id' => $product->id, 'quantity' => 1]);
        $invoiceA = Invoice::create(['customer_id' => $customer->id, 'invoice_date' => '2026-12-02']);
        $invoiceB = Invoice::create(['customer_id' => $customer->id, 'invoice_date' => '2026-12-02']);
        $relation = AdvanceInvoiceRelation::create([
            'advance_invoice_id' => $invoiceA->id, 'final_invoice_id' => $invoiceB->id, 'amount_used' => 10,
        ]);

        $this->assertDatabaseHas('inbound_ddt_items', ['id' => $item->id, 'tenant_id' => $a->id]);
        $this->assertDatabaseHas('advance_invoice_relations', ['id' => $relation->id, 'tenant_id' => $a->id]);
        $this->assertTrue($invoiceB->advanceInvoices()->whereKey($invoiceA->id)->exists());

        $this->resolveTenant($b);
        $this->assertNull(InboundDdtItem::find($item->id));
        $this->assertNull(AdvanceInvoiceRelation::find($relation->id));
        $this->assertRejected(fn () => InboundDdtItem::create([
            'inbound_ddt_id' => $inbound->id, 'product_id' => $product->id, 'quantity' => 1,
        ]));
        $this->assertRejected(fn () => AdvanceInvoiceRelation::create([
            'advance_invoice_id' => $invoiceA->id, 'final_invoice_id' => $invoiceB->id, 'amount_used' => 10,
        ]));
    }

    public function test_work_order_polymorphic_owner_is_checked_on_create_and_update(): void
    {
        $a = Tenant::create(['name' => 'A', 'status' => Tenant::STATUS_ACTIVE]);
        $b = Tenant::create(['name' => 'B', 'status' => Tenant::STATUS_ACTIVE]);
        $this->resolveTenant($a);
        $customerA = $this->customer('A');
        $ddtA = Ddt::create(['customer_id' => $customerA->id, 'ddt_date' => '2026-12-02']);
        $workOrder = WorkOrder::create(['work_orderable_type' => Ddt::class, 'work_orderable_id' => $ddtA->id]);

        $this->resolveTenant($b);
        $customerB = $this->customer('B');
        $ddtB = Ddt::create(['customer_id' => $customerB->id, 'ddt_date' => '2026-12-02']);
        $this->assertRejected(fn () => WorkOrder::create([
            'work_orderable_type' => Ddt::class, 'work_orderable_id' => $ddtA->id,
        ]));
        $this->assertRejected(fn () => WorkOrder::create([
            'work_orderable_type' => User::class, 'work_orderable_id' => $customerB->id,
        ]));

        $this->resolveTenant($a);
        $this->assertRejected(fn () => $workOrder->update(['work_orderable_id' => $ddtB->id]));
        $this->assertDatabaseHas('work_orders', ['id' => $workOrder->id, 'work_orderable_id' => $ddtA->id]);
    }

    public function test_silent_instance_writes_and_increment_cannot_cross_tenants(): void
    {
        $a = Tenant::create(['name' => 'A', 'status' => Tenant::STATUS_ACTIVE]);
        $b = Tenant::create(['name' => 'B', 'status' => Tenant::STATUS_ACTIVE]);
        $this->resolveTenant($a);
        $product = $this->product(ProductCategory::create(['name' => 'A']), 'A');
        $deleted = $this->product(ProductCategory::create(['name' => 'B']), 'B');
        $deleted->delete();

        $this->resolveTenant($b);
        $categoryB = ProductCategory::create(['name' => 'Esterno']);
        $this->assertRejected(fn () => $product->updateQuietly(['name' => 'Esterno']));
        $this->assertRejected(fn () => Model::withoutEvents(fn () => $product->save()));
        $this->assertRejected(fn () => $product->deleteQuietly());
        $this->assertRejected(fn () => $product->forceDeleteQuietly());
        $this->assertRejected(fn () => $deleted->restoreQuietly());
        $this->assertRejected(fn () => $product->incrementQuietly('stock', 1));
        $this->assertDatabaseHas('products', ['id' => $product->id, 'name' => 'A', 'tenant_id' => $a->id]);
        $this->assertNotNull(\Illuminate\Support\Facades\DB::table('products')->where('id', $deleted->id)->value('deleted_at'));

        $this->resolveTenant($a);
        $product->refresh();
        $this->assertRejected(fn () => $product->updateQuietly(['category_id' => $categoryB->id]));
        $product->refresh();
        $this->assertRejected(fn () => $product->incrementQuietly('stock', 1, ['tenant_id' => $b->id]));
        $product->refresh();
        $quietCategory = Model::withoutEvents(fn () => ProductCategory::create(['name' => 'Senza eventi']));
        $this->assertSame($a->id, $quietCategory->tenant_id);
        $product->updateQuietly(['name' => 'Locale']);
        $deleted->restoreQuietly();
        $this->assertDatabaseHas('products', ['id' => $product->id, 'name' => 'Locale']);
        $this->assertDatabaseHas('products', ['id' => $deleted->id, 'deleted_at' => null]);
    }

    public function test_foreign_loaded_ddt_cannot_replace_or_delete_a_signature(): void
    {
        Storage::fake('signatures');
        $a = Tenant::create(['name' => 'A', 'status' => Tenant::STATUS_ACTIVE]);
        $b = Tenant::create(['name' => 'B', 'status' => Tenant::STATUS_ACTIVE]);
        $this->resolveTenant($a);
        $ddt = Ddt::create(['customer_id' => $this->customer('A')->id, 'ddt_date' => '2026-12-02']);
        $ddt->forceFill(['recipient_signature_path' => 'signatures/owner.png'])->save();
        Storage::disk('signatures')->put('signatures/owner.png', 'firma');

        $this->resolveTenant($b);
        try {
            app(WorkOrderDdtService::class)->saveRecipientSignature($ddt, 'Altro', 'data:image/png;base64,' . base64_encode('nuova firma'));
            $this->fail('Una firma di un altro tenant non deve essere modificata.');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            Storage::disk('signatures')->assertExists('signatures/owner.png');
            $this->assertSame([], Storage::disk('signatures')->files('tenant-'.$b->id.'/ddt'));
            $this->assertDatabaseHas('ddts', ['id' => $ddt->id, 'recipient_signature_path' => 'signatures/owner.png']);
        }

        $this->resolveTenant($a);
        app(WorkOrderDdtService::class)->saveRecipientSignature($ddt, 'Locale', 'data:image/png;base64,' . base64_encode('nuova firma'));
        $ddt->refresh();
        Storage::disk('signatures')->assertMissing('signatures/owner.png');
        Storage::disk('signatures')->assertExists($ddt->recipient_signature_path);
        $this->assertSame('Locale', $ddt->recipient_signature);
    }

    public function test_document_and_ticket_mail_services_reload_models_in_the_current_tenant(): void
    {
        Mail::fake();
        $a = Tenant::create(['name' => 'A', 'status' => Tenant::STATUS_ACTIVE]);
        $b = Tenant::create(['name' => 'B', 'status' => Tenant::STATUS_ACTIVE]);
        $this->resolveTenant($a);
        $customerA = Customer::factory()->create(['email' => 'cliente-a@example.test']);
        $quoteA = Quote::create(['customer_id' => $customerA->id, 'quote_date' => now(), 'status' => 'draft', 'total' => 0]);
        $ticketA = Ticket::create(['customer_id' => $customerA->id, 'title' => 'A', 'status' => 'closed']);
        $invoiceA = Invoice::create(['customer_id' => $customerA->id, 'invoice_date' => now()]);
        $quoteA->load('customer');
        $ticketA->load('customer');

        $this->resolveTenant($b);
        $customerB = Customer::factory()->create(['email' => 'cliente-b@example.test']);
        $quoteB = Quote::create(['customer_id' => $customerB->id, 'quote_date' => now(), 'status' => 'confirmed', 'total' => 0]);
        $ticketB = Ticket::create(['customer_id' => $customerB->id, 'title' => 'B', 'status' => 'closed']);

        foreach ([
            fn () => app(QuoteWorkflowService::class)->buildPdf($quoteA),
            fn () => app(QuoteWorkflowService::class)->sendPdfEmail($quoteA),
            fn () => app(AssistanceNotificationService::class)->sendTicketClosedSummary($ticketA),
            fn () => app(AssistanceNotificationService::class)->sendTicketClosedSummary($ticketB, $invoiceA),
        ] as $operation) {
            try {
                $operation();
                $this->fail('Un documento di un altro tenant non deve essere utilizzato.');
            } catch (ModelNotFoundException) {
                $this->assertTrue(true);
            }
        }
        Mail::assertNothingSent();

        $quoteB->setRelation('customer', $customerA);
        $ticketB->setRelation('customer', $customerA);
        $this->assertSame('cliente-b@example.test', app(QuoteWorkflowService::class)->sendPdfEmail($quoteB));
        app(AssistanceNotificationService::class)->sendTicketClosedSummary($ticketB);
        Mail::assertSent(\App\Mail\QuotePdfMail::class, fn ($mail) => $mail->hasTo('cliente-b@example.test'));
        Mail::assertSent(\App\Mail\TicketClosedSummaryMail::class, fn ($mail) => $mail->hasTo('cliente-b@example.test'));
        Mail::assertSentCount(2);
    }

    private function resolveTenant(Tenant $tenant): void
    {
        app(TenantContext::class)->clear();
        $this->actingAs(User::factory()->create(['tenant_id' => $tenant->id]));
        app(TenantContext::class)->resolveForGuard('web');
    }

    private function customer(string $code): Customer
    {
        return Customer::create([
            'customer_code' => $code, 'company_name' => $code, 'customer_type' => 'COMPANY', 'status' => 'ACTIVE',
        ]);
    }

    private function product(ProductCategory $category, string $sku): Product
    {
        return Product::create([
            'category_id' => $category->id, 'sku' => $sku, 'name' => $sku, 'cost_price' => 10, 'selling_price' => 20,
        ]);
    }

    private function assertRejected(callable $operation): void
    {
        try {
            $operation();
            $this->fail('L’operazione tra tenant deve essere rifiutata.');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }
    }
}
