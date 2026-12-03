<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\TenantMailDelivery;
use App\Services\MailDeliveryStateException;
use App\Services\ReliableTenantMail;
use App\Services\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class TenantReliableMailTest extends TestCase
{
    private Tenant $tenant;
    private string $tenantName;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake();
        $this->tenantName = 'mail-test-'.Str::uuid();
        $this->tenant = Tenant::withoutEvents(fn () => Tenant::create([
            'name' => $this->tenantName, 'status' => Tenant::STATUS_ACTIVE,
        ]));
    }

    protected function tearDown(): void
    {
        if (isset($this->tenant)) {
            TenantMailDelivery::query()->where('tenant_id', $this->tenant->id)
                ->where('kind', 'like', 'test.%')->delete();
            DB::table('tenants')->where('id', $this->tenant->id)
                ->where('name', $this->tenantName)->delete();
        }
        parent::tearDown();
    }

    public function test_successful_delivery_is_not_sent_twice(): void
    {
        $sent = 0;
        app(TenantContext::class)->runForJob($this->tenant->id, function () use (&$sent): void {
            for ($i = 0; $i < 2; $i++) {
                app(ReliableTenantMail::class)->send('test.notice', 1, 'recipient@example.test', function () use (&$sent): bool {
                    $sent++;
                    return true;
                });
            }
        });

        $this->assertSame(1, $sent);
        $this->assertDatabaseHas('tenant_mail_deliveries', [
            'tenant_id' => $this->tenant->id, 'kind' => 'test.notice', 'status' => 'sent',
        ]);
    }

    public function test_uncertain_delivery_requires_platform_resolution_before_retry(): void
    {
        $service = app(ReliableTenantMail::class);
        $sent = 0;
        app(TenantContext::class)->runForJob($this->tenant->id, function () use ($service, &$sent): void {
            try {
                $service->send('test.notice', 1, 'recipient@example.test', function () use (&$sent): void {
                    $sent++;
                    throw new RuntimeException('Simulated transport failure');
                });
                $this->fail('Il fallimento deve essere propagato.');
            } catch (RuntimeException $exception) {
                $this->assertSame('Simulated transport failure', $exception->getMessage());
            }
            $delivery = TenantMailDelivery::query()->where('tenant_id', $this->tenant->id)->sole();
            $this->assertSame('uncertain', $delivery->status);

            try {
                $service->send('test.notice', 1, 'recipient@example.test', function () use (&$sent): bool {
                    $sent++;
                    return true;
                });
                $this->fail('Un esito incerto non deve essere reinviato.');
            } catch (MailDeliveryStateException) {
                $this->assertSame(1, $sent);
            }

            $service->resolve($delivery, 'retry_authorized');
            $service->send('test.notice', 1, 'recipient@example.test', function () use (&$sent): bool {
                $sent++;
                return true;
            });
        });

        $this->assertSame(2, $sent);
        $this->assertDatabaseHas('tenant_mail_deliveries', [
            'tenant_id' => $this->tenant->id, 'kind' => 'test.notice', 'status' => 'sent',
        ]);
    }

    public function test_marking_an_uncertain_delivery_as_sent_suppresses_retries(): void
    {
        $service = app(ReliableTenantMail::class);
        app(TenantContext::class)->runForJob($this->tenant->id, function () use ($service): void {
            try {
                $service->send('test.notice', 1, 'recipient@example.test', fn () => throw new RuntimeException('failure'));
            } catch (RuntimeException) {
            }
            $delivery = TenantMailDelivery::query()->where('tenant_id', $this->tenant->id)->sole();
            $service->resolve($delivery, 'sent');
            $service->send('test.notice', 1, 'recipient@example.test', fn () => $this->fail('Non reinviare.'));
            $this->assertSame('sent', $delivery->fresh()->status);
        });
    }

    public function test_distinct_agenda_recipients_are_tracked_independently(): void
    {
        $sent = [];
        app(TenantContext::class)->runForJob($this->tenant->id, function () use (&$sent): void {
            foreach (['a@example.test', 'b@example.test', 'a@example.test'] as $recipient) {
                app(ReliableTenantMail::class)->send(
                    'test.agenda', 1, $recipient,
                    function () use (&$sent, $recipient): bool { $sent[] = $recipient; return true; },
                    perRecipient: true,
                );
            }
        });
        $this->assertSame(['a@example.test', 'b@example.test'], $sent);
    }

    public function test_changed_recipient_requires_a_new_platform_verification(): void
    {
        $service = app(ReliableTenantMail::class);
        app(TenantContext::class)->runForJob($this->tenant->id, function () use ($service): void {
            try {
                $service->send('test.notice', 1, 'old@example.test', fn () => throw new RuntimeException('failure'));
            } catch (RuntimeException) {
            }
            $delivery = TenantMailDelivery::query()->where('tenant_id', $this->tenant->id)->sole();
            $service->resolve($delivery, 'retry_authorized');
            try {
                $service->send('test.notice', 1, 'new@example.test', fn () => $this->fail('Non inviare.'));
                $this->fail('Il nuovo destinatario richiede verifica.');
            } catch (MailDeliveryStateException) {
                $this->assertSame('uncertain', $delivery->fresh()->status);
                $this->assertSame('old@example.test', $delivery->fresh()->recipient);
                $this->assertSame('new@example.test', $delivery->fresh()->pending_recipient);
            }
            $service->resolve($delivery, 'retry_authorized');
            $service->send('test.notice', 1, 'new@example.test', fn () => true);
            $this->assertSame('sent', $delivery->fresh()->status);
        });
    }

    public function test_concurrent_resolution_is_rejected_while_send_is_running(): void
    {
        $original = DB::getDefaultConnection();
        config(['database.connections.mail_test_lock' => config('database.connections.'.$original)]);
        $service = app(ReliableTenantMail::class);
        try {
            app(TenantContext::class)->runForJob($this->tenant->id, function () use ($service, $original): void {
                $service->send('test.notice', 1, 'recipient@example.test', function () use ($service, $original): bool {
                    $delivery = TenantMailDelivery::query()->where('tenant_id', $this->tenant->id)->sole();
                    DB::setDefaultConnection('mail_test_lock');
                    try {
                        $service->resolve($delivery, 'retry_authorized');
                        $this->fail('La risoluzione non deve avvenire durante l’invio.');
                    } catch (MailDeliveryStateException $exception) {
                        $this->assertStringContainsString('già in corso', $exception->getMessage());
                    } finally {
                        DB::setDefaultConnection($original);
                    }
                    return true;
                });
            });
        } finally {
            DB::setDefaultConnection($original);
            DB::purge('mail_test_lock');
        }
        $this->assertDatabaseHas('tenant_mail_deliveries', [
            'tenant_id' => $this->tenant->id, 'status' => 'sent',
        ]);
    }

    public function test_real_mailer_result_is_confirmed_and_not_resent(): void
    {
        $mailer = Mail::mailer('array');
        $transport = $mailer->getSymfonyTransport();
        $transport->flush();

        app(TenantContext::class)->runForJob($this->tenant->id, function () use ($mailer): void {
            for ($i = 0; $i < 2; $i++) {
                app(ReliableTenantMail::class)->send(
                    'test.notice', 1, 'recipient@example.test',
                    fn () => $mailer->raw('Test', fn ($message) => $message->to('recipient@example.test')),
                );
            }
        });
        $this->assertCount(1, $transport->messages());
        $this->assertDatabaseHas('tenant_mail_deliveries', [
            'tenant_id' => $this->tenant->id, 'status' => 'sent',
        ]);
    }

    public function test_same_notification_identity_is_independent_between_companies(): void
    {
        $otherName = 'mail-test-'.Str::uuid();
        $other = Tenant::withoutEvents(fn () => Tenant::create([
            'name' => $otherName, 'status' => Tenant::STATUS_ACTIVE,
        ]));
        $sent = 0;
        try {
            foreach ([$this->tenant, $other] as $tenant) {
                app(TenantContext::class)->runForJob($tenant->id, function () use (&$sent): void {
                    app(ReliableTenantMail::class)->send(
                        'test.notice', 1, 'recipient@example.test',
                        function () use (&$sent): bool { $sent++; return true; },
                    );
                });
            }
            $this->assertSame(2, $sent);
        } finally {
            TenantMailDelivery::query()->where('tenant_id', $other->id)->where('kind', 'test.notice')->delete();
            DB::table('tenants')->where('id', $other->id)->where('name', $otherName)->delete();
        }
    }

    public function test_send_inside_a_transaction_fails_before_sending(): void
    {
        app(TenantContext::class)->runForJob($this->tenant->id, function (): void {
            DB::transaction(function (): void {
                try {
                    app(ReliableTenantMail::class)->send(
                        'test.notice', 1, 'recipient@example.test', fn () => $this->fail('Non inviare.'),
                    );
                    $this->fail('L’invio in transazione deve essere rifiutato.');
                } catch (RuntimeException $exception) {
                    $this->assertStringContainsString('transazione', $exception->getMessage());
                }
            });
        });
        $this->assertDatabaseMissing('tenant_mail_deliveries', ['tenant_id' => $this->tenant->id]);
    }

    public function test_unconfirmed_transport_result_is_uncertain(): void
    {
        app(TenantContext::class)->runForJob($this->tenant->id, function (): void {
            try {
                app(ReliableTenantMail::class)->send('test.notice', 1, 'recipient@example.test', fn () => null);
                $this->fail('Una consegna non confermata deve essere segnalata.');
            } catch (RuntimeException $exception) {
                $this->assertSame('Invio email non confermato.', $exception->getMessage());
            }
        });
        $this->assertDatabaseHas('tenant_mail_deliveries', [
            'tenant_id' => $this->tenant->id, 'status' => 'uncertain',
        ]);
    }
}
