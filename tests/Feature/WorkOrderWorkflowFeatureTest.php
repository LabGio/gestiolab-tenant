<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\CustomerSubscription;
use App\Models\Subscription;
use App\Models\Ticket;
use App\Models\Ddt;
use App\Models\Product;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderTimeEntry;
use App\Models\WorkTeam;
use App\Models\Worker;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\LegacyBusinessTestCase as TestCase;

class WorkOrderWorkflowFeatureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        config()->set('audit.db_connection', config('database.default'));
    }

    public function test_admin_can_close_and_reopen_a_signed_workorder(): void
    {
        $admin = $this->createAdminUser();
        $workOrder = $this->createWorkOrder(WorkOrder::STATUS_SIGNED);
        $owner = $workOrder->workOrderable;

        $workOrder->signature()->create([
            'signed_by_name' => 'Mario Rossi',
            'signed_at' => now(),
            'signature_path' => 'workorder-signatures/test-signature.png',
            'signature_mime' => 'image/png',
        ]);

        $this->actingAs($admin)
            ->post(route('work-orders.close', $workOrder))
            ->assertRedirect(route('ddts.work-order.edit', $owner))
            ->assertSessionHas('success');

        $workOrder = $workOrder->fresh();

        $this->assertSame(WorkOrder::STATUS_CLOSED, $workOrder->status);
        $this->assertNotNull($workOrder->closed_at);
        $this->assertSame(User::class, $workOrder->closed_by_type);
        $this->assertSame($admin->id, $workOrder->closed_by_id);

        $this->actingAs($admin)
            ->post(route('work-orders.reopen', $workOrder))
            ->assertRedirect(route('ddts.work-order.edit', $owner))
            ->assertSessionHas('success');

        $workOrder = $workOrder->fresh();

        $this->assertSame(WorkOrder::STATUS_SIGNED, $workOrder->status);
        $this->assertNotNull($workOrder->reopened_at);
        $this->assertSame(User::class, $workOrder->reopened_by_type);
        $this->assertSame($admin->id, $workOrder->reopened_by_id);
        $this->assertNotNull($workOrder->closed_at);
    }

    public function test_closed_workorders_are_read_only_for_admin_and_worker(): void
    {
        $admin = $this->createAdminUser();
        $worker = $this->createWorker('operaio@example.test');
        $workOrder = $this->createWorkOrder(WorkOrder::STATUS_CLOSED);
        $owner = $workOrder->workOrderable;

        $workOrder->workers()->attach($worker);

        $this->actingAs($admin)
            ->put(route('ddts.work-order.update', $owner), [
                'status' => WorkOrder::STATUS_OPEN,
                'job_description' => 'Descrizione modificata',
            ])
            ->assertRedirect(route('ddts.work-order.edit', $owner))
            ->assertSessionHas('error');

        $workOrder->refresh();

        $this->assertSame(WorkOrder::STATUS_CLOSED, $workOrder->status);
        $this->assertSame('Intervento iniziale', $workOrder->job_description);

        $this->actingAs($worker, 'worker')
            ->post(route('wo.work-orders.time.store', $workOrder), [
                'started_at' => now()->setTime(9, 0)->format('Y-m-d\TH:i'),
                'duration_hours' => '1',
                'note' => 'Tentativo su workorder chiusa',
            ])
            ->assertRedirect(route('wo.work-orders.show', $workOrder))
            ->assertSessionHas('error');

        $this->assertSame(0, WorkOrderTimeEntry::query()->count());
    }

    public function test_admin_can_view_worker_hours_report_filtered_by_date_range(): void
    {
        $admin = $this->createAdminUser();
        $worker = $this->createWorker('report@example.test', 'Operaio Report');
        $team = WorkTeam::query()->create([
            'name' => 'Team Report',
            'is_active' => true,
        ]);
        $workOrder = $this->createWorkOrder(WorkOrder::STATUS_COMPLETED, $team->id);
        $otherWorkOrder = $this->createWorkOrder(WorkOrder::STATUS_OPEN);

        WorkOrderTimeEntry::query()->create([
            'work_order_id' => $workOrder->id,
            'worker_id' => $worker->id,
            'started_at' => now()->startOfMonth()->addDays(2)->setTime(8, 0),
            'ended_at' => now()->startOfMonth()->addDays(2)->setTime(10, 0),
            'minutes' => 120,
            'included_minutes' => 60,
            'extra_minutes' => 30,
            'deferred_minutes' => 30,
            'note' => 'Registrazione in range',
        ]);

        WorkOrderTimeEntry::query()->create([
            'work_order_id' => $otherWorkOrder->id,
            'worker_id' => $worker->id,
            'started_at' => now()->startOfMonth()->addDays(4)->setTime(8, 0),
            'ended_at' => now()->startOfMonth()->addDays(4)->setTime(9, 0),
            'minutes' => 60,
            'included_minutes' => 60,
            'extra_minutes' => 0,
            'deferred_minutes' => 0,
            'note' => 'Registrazione fuori filtro',
        ]);

        $filters = [
            'from_date' => now()->startOfMonth()->toDateString(),
            'to_date' => now()->endOfMonth()->toDateString(),
            'worker_id' => $worker->id,
            'team_id' => $team->id,
            'status' => WorkOrder::STATUS_COMPLETED,
        ];

        $response = $this->actingAs($admin)->get(route('workers.hours-report', $filters));

        $response->assertOk();
        $response->assertSee('Report ore operai');
        $response->assertSee('Operaio Report');
        $response->assertSee('Registrazione in range');
        $response->assertDontSee('Registrazione fuori filtro');
        $response->assertSee('120');

        $exportResponse = $this->actingAs($admin)->get(route('workers.hours-report.export', $filters));

        $exportResponse->assertOk();
        $exportResponse->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('attachment;', (string) $exportResponse->headers->get('content-disposition'));
    }

    public function test_worker_can_create_update_and_soft_delete_owned_time_entry_with_audit_log(): void
    {
        $worker = $this->createWorker('worker-time@example.test');
        $workOrder = $this->createWorkOrder();
        $workOrder->workers()->attach($worker);

        $createResponse = $this->actingAs($worker, 'worker')
            ->post(route('wo.work-orders.time.store', $workOrder), [
                'started_at' => '2026-05-10T08:30',
                'duration_hours' => '1.5',
                'note' => 'Installazione iniziale',
            ]);

        $createResponse
            ->assertRedirect(route('wo.work-orders.show', $workOrder))
            ->assertSessionHas('success');

        $timeEntry = WorkOrderTimeEntry::query()->firstOrFail();

        $this->assertSame(90, $timeEntry->minutes);
        $this->assertSame('2026-05-10 08:30', $timeEntry->started_at?->format('Y-m-d H:i'));
        $this->assertSame('Installazione iniziale', $timeEntry->note);

        $updateResponse = $this->actingAs($worker, 'worker')
            ->patch(route('wo.work-orders.time.update', [$workOrder, $timeEntry]), [
                'edit_entry_id' => $timeEntry->id,
                'started_at' => '2026-05-10T09:00',
                'duration_hours' => '2',
                'note' => 'Intervento corretto dopo verifica',
            ]);

        $updateResponse
            ->assertRedirect(route('wo.work-orders.show', $workOrder))
            ->assertSessionHas('success');

        $timeEntry->refresh();

        $this->assertSame(120, $timeEntry->minutes);
        $this->assertSame('2026-05-10 09:00', $timeEntry->started_at?->format('Y-m-d H:i'));
        $this->assertSame('Intervento corretto dopo verifica', $timeEntry->note);

        $deleteResponse = $this->actingAs($worker, 'worker')
            ->delete(route('wo.work-orders.time.destroy', [$workOrder, $timeEntry]));

        $deleteResponse
            ->assertRedirect(route('wo.work-orders.show', $workOrder))
            ->assertSessionHas('success');

        $timeEntry = WorkOrderTimeEntry::withTrashed()->firstOrFail();

        $this->assertSoftDeleted('work_order_time_entries', [
            'id' => $timeEntry->id,
        ]);

        $messages = AuditLog::query()
            ->where('model_type', WorkOrderTimeEntry::class)
            ->pluck('message')
            ->all();

        $this->assertContains('workorder.time_entry.created', $messages);
        $this->assertContains('workorder.time_entry.updated', $messages);
        $this->assertContains('workorder.time_entry.deleted', $messages);
    }

    public function test_worker_cannot_edit_or_delete_another_workers_time_entry(): void
    {
        $worker = $this->createWorker('worker-owner@example.test');
        $otherWorker = $this->createWorker('worker-other@example.test');
        $workOrder = $this->createWorkOrder();
        $workOrder->workers()->attach([$worker->id, $otherWorker->id]);

        $timeEntry = WorkOrderTimeEntry::query()->create([
            'work_order_id' => $workOrder->id,
            'worker_id' => $otherWorker->id,
            'started_at' => now()->setTime(8, 0),
            'ended_at' => now()->setTime(9, 0),
            'minutes' => 60,
            'note' => 'Registrazione altro operaio',
        ]);

        $this->actingAs($worker, 'worker')
            ->patch(route('wo.work-orders.time.update', [$workOrder, $timeEntry]), [
                'edit_entry_id' => $timeEntry->id,
                'started_at' => now()->setTime(10, 0)->format('Y-m-d\TH:i'),
                'duration_hours' => '1',
                'note' => 'Tentativo non autorizzato',
            ])
            ->assertForbidden();

        $this->actingAs($worker, 'worker')
            ->delete(route('wo.work-orders.time.destroy', [$workOrder, $timeEntry]))
            ->assertForbidden();

        $this->assertDatabaseHas('work_order_time_entries', [
            'id' => $timeEntry->id,
            'note' => 'Registrazione altro operaio',
            'deleted_at' => null,
        ]);
    }

    public function test_worker_can_create_multiple_ddts_for_an_assigned_workorder(): void
    {
        $worker = $this->createWorker('worker-ddt@example.test');
        $workOrder = $this->createWorkOrder();
        $workOrder->workers()->attach($worker);
        $product = Product::query()->create([
            'sku' => 'MAT-001',
            'name' => 'Materiale test',
            'cost_price' => 7.50,
            'selling_price' => 12.50,
            'vat_rate' => 22,
            'stock' => 10,
            'is_active' => true,
        ]);

        $this->actingAs($worker, 'worker')
            ->post(route('wo.work-orders.ddts.store', $workOrder), [
                'ddt_date' => '2026-10-03',
                'status' => 'draft',
                'items' => [[
                    'product_id' => $product->id,
                    'quantity' => '2',
                ]],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $firstDdt = Ddt::query()->where('work_order_id', $workOrder->id)->latest('id')->firstOrFail();
        $this->assertSame('25.00', $firstDdt->total);
        $this->assertSame($workOrder->workOrderable->customer_id, $firstDdt->customer_id);

        $secondDdt = Ddt::factory()->create(['work_order_id' => $workOrder->id]);
        $this->assertCount(3, $workOrder->fresh()->ddts);

        $otherWorker = $this->createWorker('worker-ddt-other@example.test');
        $this->actingAs($otherWorker, 'worker')
            ->get(route('wo.work-orders.ddts.index', $workOrder))
            ->assertForbidden();

        $workOrder->update(['status' => WorkOrder::STATUS_CLOSED]);
        $this->actingAs($worker, 'worker')
            ->delete(route('wo.work-orders.ddts.destroy', [$workOrder, $secondDdt]))
            ->assertForbidden();
    }

    public function test_worker_cannot_delete_owner_ddt_or_its_signature(): void
    {
        Storage::fake('signatures');
        $worker = $this->createWorker('owner-ddt@example.test');
        $workOrder = $this->createWorkOrder();
        $workOrder->workers()->attach($worker);
        $ddt = $workOrder->workOrderable;
        $ddt->forceFill(['recipient_signature_path' => 'signatures/owner.png'])->save();
        Storage::disk('signatures')->put('signatures/owner.png', 'firma');

        $this->actingAs($worker, 'worker')->from('/')
            ->delete(route('wo.work-orders.ddts.destroy', [$workOrder, $ddt]))
            ->assertRedirect('/')
            ->assertSessionHas('error', 'DDT collegato a una WorkOrder: eliminazione non consentita.');

        $this->assertDatabaseHas('ddts', ['id' => $ddt->id]);
        Storage::disk('signatures')->assertExists('signatures/owner.png');
    }

    public function test_signature_reads_and_replacement_require_the_document_owned_path(): void
    {
        $admin = $this->createAdminUser();
        $workOrder = $this->createWorkOrder();
        $other = $this->createWorkOrder();
        $ddt = $workOrder->workOrderable;
        $otherDdt = $other->workOrderable;
        $tenantId = $ddt->tenant_id;
        $driverPath = "tenant-$tenantId/ddt/ddt_{$ddt->id}_driver_test.png";
        $workOrderPath = "tenant-$tenantId/workorder/wo_{$workOrder->id}_test.png";
        $ddt->forceFill(['driver_signature_path' => $driverPath])->save();
        $workOrder->signature()->create([
            'signed_by_name' => 'Cliente', 'signed_at' => now(),
            'signature_path' => $workOrderPath, 'signature_mime' => 'image/png',
        ]);
        $file = tmpfile();
        $this->assertNotFalse($file);
        fwrite($file, 'firma di prova');
        $filePath = stream_get_meta_data($file)['uri'];
        $disk = \Mockery::mock();
        $disk->shouldReceive('path')->with('')->andReturn(storage_path('app/signatures'));
        $disk->shouldReceive('exists')->with($driverPath)->once()->andReturn(true);
        $disk->shouldReceive('path')->with($driverPath)->once()->andReturn($filePath);
        $disk->shouldReceive('exists')->with($workOrderPath)->once()->andReturn(true);
        $disk->shouldReceive('path')->with($workOrderPath)->once()->andReturn($filePath);
        Storage::shouldReceive('disk')->with('signatures')->andReturn($disk);

        $this->actingAs($admin)->get(route('ddts.signature-image', [$ddt, 'driver']))->assertOk();
        $this->get(route('work-orders.signature-image', $workOrder))->assertOk();
        $ddt->forceFill(['driver_signature_path' => "tenant-$tenantId/ddt/ddt_{$otherDdt->id}_driver_test.png"])->save();
        $this->get(route('ddts.signature-image', [$ddt, 'driver']))->assertForbidden();
        $this->put(route('ddts.signatures.update', $ddt), ['driver_signature_clear' => '1'])->assertForbidden();
        $this->assertDatabaseHas('ddts', ['id' => $ddt->id, 'driver_signature_path' => $ddt->driver_signature_path]);
        $workOrder->signature->update(['signature_path' => "tenant-$tenantId/workorder/wo_{$other->id}_test.png"]);
        $this->get(route('work-orders.signature-image', $workOrder))->assertForbidden();
        $ddt->forceFill(['driver_signature_path' => 'tenant-'.($tenantId + 999)."/ddt/ddt_{$ddt->id}_driver_test.png"])->save();
        $this->get(route('ddts.signature-image', [$ddt, 'driver']))->assertForbidden();
        fclose($file);
    }

    public function test_invalid_signature_path_blocks_ddt_deletion_and_pdf(): void
    {
        $ddt = Ddt::factory()->create();
        $other = Ddt::factory()->create();
        $path = "tenant-{$ddt->tenant_id}/ddt/ddt_{$other->id}_recipient_test.png";
        $ddt->forceFill(['recipient_signature_path' => $path])->save();
        Storage::shouldReceive('disk')->with('signatures')->never();

        try {
            app(\App\Services\WorkOrderDdtService::class)->delete($ddt);
            $this->fail('La cancellazione avrebbe dovuto essere bloccata.');
        } catch (\Illuminate\Auth\Access\AuthorizationException $exception) {
            $this->assertStringContainsString('Percorso firma', $exception->getMessage());
        }
        $this->assertDatabaseHas('ddts', ['id' => $ddt->id, 'recipient_signature_path' => $path]);

        $this->expectException(\Illuminate\View\ViewException::class);
        $this->expectExceptionMessage('Percorso firma non autorizzato');
        view('ddts.pdf', ['ddt' => $ddt, 'companyData' => []])->render();
    }

    public function test_signatures_are_private_and_available_only_to_authorized_tenant_accounts(): void
    {
        $this->assertSame(storage_path('app/signatures'), config('filesystems.disks.signatures.root'));
        $this->assertFalse(config('filesystems.disks.signatures.serve'));
        Storage::fake('signatures');
        $admin = $this->createAdminUser();
        $worker = $this->createWorker('signature-worker@example.test');
        $otherWorker = $this->createWorker('signature-other@example.test');
        $workOrder = $this->createWorkOrder();
        $workOrder->workers()->attach($worker);
        $ddt = $workOrder->workOrderable;
        $data = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAAC0lEQVQImWNgQAYAAA4AAbGa6gYAAAAASUVORK5CYII=';

        $this->actingAs($admin)->put(route('ddts.signatures.update', $ddt), [
            'driver_signature_data' => $data,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $ddt->refresh();
        $driverPath = $ddt->driver_signature_path;
        $this->assertStringStartsWith('tenant-'.$ddt->tenant_id.'/ddt/', $driverPath);
        Storage::disk('signatures')->assertExists($driverPath);
        Storage::disk('public')->assertMissing($driverPath);
        $this->get(route('ddts.signature-image', [$ddt, 'driver']))->assertOk();
        $this->from('/')->put(route('ddts.signatures.update', $ddt), [
            'driver_signature_data' => $data, 'recipient_signature_data' => 'non valido',
        ])->assertRedirect('/')->assertSessionHasErrors('recipient_signature_data');
        $this->assertSame($driverPath, $ddt->fresh()->driver_signature_path);
        $this->assertSame([$driverPath], Storage::disk('signatures')->files('tenant-'.$ddt->tenant_id.'/ddt'));

        $this->actingAs($worker, 'worker')->post(route('wo.work-orders.ddts.signature.store', [$workOrder, $ddt]), [
            'recipient_signature' => 'Cliente', 'recipient_signature_data' => $data,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $ddt->refresh();
        $recipientPath = $ddt->recipient_signature_path;
        Storage::disk('signatures')->assertExists($recipientPath);
        Storage::disk('public')->assertMissing($recipientPath);
        $this->get(route('wo.work-orders.ddts.signature-image', [$workOrder, $ddt]))->assertOk();

        $this->post(route('wo.work-orders.signature.store', $workOrder), [
            'signed_by_name' => 'Cliente', 'signature_data' => $data,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $signaturePath = $workOrder->fresh()->signature->signature_path;
        $this->assertStringStartsWith('tenant-'.$workOrder->tenant_id.'/workorder/', $signaturePath);
        Storage::disk('signatures')->assertExists($signaturePath);
        Storage::disk('public')->assertMissing($signaturePath);
        $this->post(route('wo.work-orders.signature.store', $workOrder), [
            'signed_by_name' => 'Cliente', 'signature_data' => $data,
        ])->assertRedirect()->assertSessionHasNoErrors();
        Storage::disk('signatures')->assertMissing($signaturePath);
        $signaturePath = $workOrder->fresh()->signature->signature_path;
        Storage::disk('signatures')->assertExists($signaturePath);
        $this->get(route('wo.work-orders.signature-image', $workOrder))->assertOk();
        $this->assertStringContainsString('/Subtype /Image', $this->get(route('wo.work-orders.pdf', $workOrder))->assertOk()->getContent());
        $this->assertStringContainsString('/Subtype /Image', $this->get(route('wo.work-orders.ddts.pdf', [$workOrder, $ddt]))->assertOk()->getContent());
        $timeEntry = WorkOrderTimeEntry::create([
            'work_order_id' => $workOrder->id, 'worker_id' => $worker->id,
            'started_at' => now(), 'minutes' => 60,
        ]);
        $this->assertStringContainsString('/Subtype /Image', $this->get(route('wo.work-orders.time.pdf', [$workOrder, $timeEntry]))->assertOk()->getContent());
        $this->actingAs($otherWorker, 'worker')
            ->get(route('wo.work-orders.signature-image', $workOrder))->assertForbidden();

        $otherTenant = \App\Models\Tenant::create(['name' => 'Altro', 'status' => \App\Models\Tenant::STATUS_ACTIVE]);
        $foreignAdmin = User::factory()->create(['tenant_id' => $otherTenant->id]);
        app(TenantContext::class)->clear();
        $this->actingAs($foreignAdmin, 'web');
        app(TenantContext::class)->resolveForGuard('web');
        $this->get(route('ddts.signature-image', [$ddt, 'driver']))->assertNotFound();
        $this->get(route('work-orders.signature-image', $workOrder))->assertNotFound();

        foreach ([$driverPath, $recipientPath, $signaturePath] as $path) {
            $this->assertFileDoesNotExist(public_path('storage/'.$path));
            $this->assertContains($this->get('/storage/'.$path)->status(), [403, 404]);
        }
    }

    public function test_ticket_subscription_recalculates_minutes_on_worker_update_and_delete(): void
    {
        $worker = $this->createWorker('worker-ticket@example.test');
        [$ticket, $workOrder, $subscription] = $this->createTicketWorkOrderWithSubscription([
            'remaining_minutes' => 120,
            'negative_minutes_limit' => 0,
            'extra_billing_mode' => 'invoice_immediate',
            'deferred_minutes' => 0,
        ]);
        $workOrder->workers()->attach($worker);

        $this->actingAs($worker, 'worker')
            ->post(route('wo.work-orders.time.store', $workOrder), [
                'started_at' => '2026-05-10T08:00',
                'duration_hours' => '2',
                'note' => 'Intervento ticket iniziale',
            ])
            ->assertRedirect(route('wo.work-orders.show', $workOrder));

        $entry = WorkOrderTimeEntry::query()->firstOrFail();
        $ticket->refresh();
        $subscription->refresh();

        $this->assertSame(120, $entry->included_minutes);
        $this->assertSame(0, $entry->extra_minutes);
        $this->assertSame(0, $entry->deferred_minutes);
        $this->assertSame(0, $subscription->remaining_minutes);
        $this->assertSame(120, $ticket->worked_minutes);
        $this->assertSame(0, $ticket->extra_minutes);

        $this->actingAs($worker, 'worker')
            ->patch(route('wo.work-orders.time.update', [$workOrder, $entry]), [
                'edit_entry_id' => $entry->id,
                'started_at' => '2026-05-10T08:00',
                'duration_hours' => '3',
                'note' => 'Intervento ticket corretto',
            ])
            ->assertRedirect(route('wo.work-orders.show', $workOrder));

        $entry->refresh();
        $ticket->refresh();
        $subscription->refresh();

        $this->assertSame(120, $entry->included_minutes);
        $this->assertSame(60, $entry->extra_minutes);
        $this->assertSame(0, $entry->deferred_minutes);
        $this->assertSame(0, $subscription->remaining_minutes);
        $this->assertSame(180, $ticket->worked_minutes);
        $this->assertSame(60, $ticket->extra_minutes);

        $this->actingAs($worker, 'worker')
            ->delete(route('wo.work-orders.time.destroy', [$workOrder, $entry]))
            ->assertRedirect(route('wo.work-orders.show', $workOrder));

        $ticket->refresh();
        $subscription->refresh();

        $this->assertSame(120, $subscription->remaining_minutes);
        $this->assertSame(0, $subscription->deferred_minutes);
        $this->assertSame(0, $ticket->worked_minutes);
        $this->assertSame(0, $ticket->extra_minutes);
    }

    public function test_ticket_subscription_recalculates_deferred_minutes_on_worker_update_and_delete(): void
    {
        $worker = $this->createWorker('worker-ticket-deferred@example.test');
        [$ticket, $workOrder, $subscription] = $this->createTicketWorkOrderWithSubscription([
            'remaining_minutes' => 60,
            'negative_minutes_limit' => 0,
            'extra_billing_mode' => 'defer_to_next_subscription',
            'deferred_minutes' => 0,
        ]);
        $workOrder->workers()->attach($worker);

        $this->actingAs($worker, 'worker')
            ->post(route('wo.work-orders.time.store', $workOrder), [
                'started_at' => '2026-05-10T08:00',
                'duration_hours' => '2',
                'note' => 'Intervento con differiti',
            ])
            ->assertRedirect(route('wo.work-orders.show', $workOrder));

        $entry = WorkOrderTimeEntry::query()->firstOrFail();
        $ticket->refresh();
        $subscription->refresh();

        $this->assertSame(60, $entry->included_minutes);
        $this->assertSame(0, $entry->extra_minutes);
        $this->assertSame(60, $entry->deferred_minutes);
        $this->assertSame(0, $subscription->remaining_minutes);
        $this->assertSame(60, $subscription->deferred_minutes);
        $this->assertSame(120, $ticket->worked_minutes);
        $this->assertSame(0, $ticket->extra_minutes);

        $this->actingAs($worker, 'worker')
            ->patch(route('wo.work-orders.time.update', [$workOrder, $entry]), [
                'edit_entry_id' => $entry->id,
                'started_at' => '2026-05-10T08:00',
                'duration_hours' => '1',
                'note' => 'Intervento ridotto',
            ])
            ->assertRedirect(route('wo.work-orders.show', $workOrder));

        $entry->refresh();
        $ticket->refresh();
        $subscription->refresh();

        $this->assertSame(60, $entry->included_minutes);
        $this->assertSame(0, $entry->extra_minutes);
        $this->assertSame(0, $entry->deferred_minutes);
        $this->assertSame(0, $subscription->remaining_minutes);
        $this->assertSame(0, $subscription->deferred_minutes);
        $this->assertSame(60, $ticket->worked_minutes);

        $this->actingAs($worker, 'worker')
            ->delete(route('wo.work-orders.time.destroy', [$workOrder, $entry]))
            ->assertRedirect(route('wo.work-orders.show', $workOrder));

        $ticket->refresh();
        $subscription->refresh();

        $this->assertSame(60, $subscription->remaining_minutes);
        $this->assertSame(0, $subscription->deferred_minutes);
        $this->assertSame(0, $ticket->worked_minutes);
        $this->assertSame(0, $ticket->extra_minutes);
    }

    private function createAdminUser(): User
    {
        $admin = User::factory()->create(['tenant_id' => app(TenantContext::class)->current()->id]);

        Role::findOrCreate('admin');
        $admin->assignRole('admin');

        return $admin;
    }

    private function createWorker(string $email, string $name = 'Operaio Test'): Worker
    {
        $worker = new Worker([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
        $worker->tenant()->associate(app(TenantContext::class)->current());
        $worker->save();

        return $worker;
    }

    private function createWorkOrder(string $status = WorkOrder::STATUS_OPEN, ?int $teamId = null): WorkOrder
    {
        $ddt = Ddt::factory()->create();

        $workOrder = WorkOrder::query()->create([
            'team_id' => $teamId,
            'status' => $status,
            'job_description' => 'Intervento iniziale',
            'customer_notes' => 'Note cliente iniziali',
            'work_orderable_type' => Ddt::class,
            'work_orderable_id' => $ddt->id,
        ]);

        $ddt->workOrder()->associate($workOrder);
        $ddt->save();

        return $workOrder;
    }

    /**
     * @param array<string, mixed> $subscriptionOverrides
     * @return array{0: Ticket, 1: WorkOrder, 2: CustomerSubscription}
     */
    private function createTicketWorkOrderWithSubscription(array $subscriptionOverrides = []): array
    {
        $customer = Customer::factory()->create();

        $plan = Subscription::query()->create([
            'name' => 'Piano orario test',
            'type' => 'hourly',
            'monthly_hours' => 2,
            'price' => 100,
            'hourly_rate' => 50,
            'duration_months' => 1,
            'is_active' => true,
        ]);

        $subscription = CustomerSubscription::query()->create(array_merge([
            'customer_id' => $customer->id,
            'subscription_id' => $plan->id,
            'start_date' => now()->subDay()->toDateString(),
            'end_date' => now()->addMonth()->toDateString(),
            'monthly_hours' => 2,
            'remaining_minutes' => 120,
            'deferred_minutes' => 0,
            'negative_minutes_limit' => 0,
            'extra_billing_mode' => 'invoice_immediate',
            'expiration_policy' => 'expire',
            'status' => 'active',
        ], $subscriptionOverrides));

        $ticket = Ticket::query()->create([
            'customer_id' => $customer->id,
            'customer_subscription_id' => $subscription->id,
            'title' => 'Ticket test abbonamento',
            'description' => 'Descrizione ticket test',
            'status' => 'open',
            'worked_minutes' => 0,
            'extra_minutes' => 0,
        ]);

        $workOrder = $ticket->workOrder()->create([
            'status' => WorkOrder::STATUS_OPEN,
            'job_description' => 'Intervento ticket',
            'customer_notes' => 'Note ticket',
        ]);

        return [$ticket, $workOrder, $subscription];
    }
}
