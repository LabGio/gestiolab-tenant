<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\PlatformAccount;
use App\Models\User;
use App\Models\Worker;
use App\Services\AccountEmailConflictAudit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AccountEmailConflictAuditTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('accountPairs')]
    public function test_audit_finds_collisions_for_each_pair_of_account_types(string $first, string $second): void
    {
        $first::create([
            'name' => 'Account test A',
            'email' => 'persona@example.test',
            'password' => 'password-di-prova',
        ]);
        $second::create([
            'name' => 'Account test B',
            'email' => ' PERSONA@example.test ',
            'password' => 'password-di-prova',
        ]);

        $this->assertSame(1, app(AccountEmailConflictAudit::class)->countConflictingEmails());
    }

    public static function accountPairs(): array
    {
        return [
            'utente e operaio' => [User::class, Worker::class],
            'utente e agente' => [User::class, Agent::class],
            'utente e piattaforma' => [User::class, PlatformAccount::class],
            'operaio e agente' => [Worker::class, Agent::class],
            'operaio e piattaforma' => [Worker::class, PlatformAccount::class],
            'agente e piattaforma' => [Agent::class, PlatformAccount::class],
        ];
    }

    public function test_audit_counts_conflicts_between_all_account_types_without_modifying_them(): void
    {
        $user = User::factory()->create(['email' => 'Persona@example.test']);
        $worker = Worker::create([
            'name' => 'Operaio test',
            'email' => ' persona@example.test ',
            'password' => 'password-di-prova',
        ]);
        Agent::create([
            'name' => 'Agente test',
            'email' => 'altra@example.test',
            'password' => 'password-di-prova',
        ]);
        PlatformAccount::create([
            'name' => 'Piattaforma test',
            'email' => 'ALTRA@example.test',
            'password' => 'password-di-prova',
        ]);

        $this->assertSame(2, app(AccountEmailConflictAudit::class)->countConflictingEmails());
        $this->assertSame('Persona@example.test', $user->fresh()->email);
        $this->assertSame(' persona@example.test ', $worker->fresh()->email);

        $this->artisan('accounts:audit-email-conflicts')
            ->expectsOutputToContain('2 gruppi')
            ->assertFailed();
        $this->assertSame(1, Artisan::call('accounts:audit-email-conflicts'));
        $this->assertStringNotContainsString('@example.test', Artisan::output());
    }

    public function test_audit_succeeds_when_emails_are_distinct(): void
    {
        User::factory()->create(['email' => 'utente@example.test']);
        Worker::create([
            'name' => 'Operaio test',
            'email' => 'operaio@example.test',
            'password' => 'password-di-prova',
        ]);
        Agent::create([
            'name' => 'Agente test',
            'email' => 'agente@example.test',
            'password' => 'password-di-prova',
        ]);
        PlatformAccount::create([
            'name' => 'Piattaforma test',
            'email' => 'piattaforma@example.test',
            'password' => 'password-di-prova',
        ]);

        $this->assertSame(0, app(AccountEmailConflictAudit::class)->countConflictingEmails());
        $this->artisan('accounts:audit-email-conflicts')
            ->expectsOutputToContain('unicità globale non è ancora applicata')
            ->assertSuccessful();
    }
}
