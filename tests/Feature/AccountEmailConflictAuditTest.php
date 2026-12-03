<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\PlatformAccount;
use App\Models\User;
use App\Models\Worker;
use App\Services\AccountEmailConflictAudit;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AccountEmailConflictAuditTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('accountPairs')]
    public function test_database_rejects_collisions_between_account_types(string $first, string $second): void
    {
        $first::create([
            'name' => 'Account test A',
            'email' => 'persona@example.test',
            'password' => 'password-di-prova',
        ]);
        try {
            $second::create([
                'name' => 'Account test B',
                'email' => ' PERSONA@example.test ',
                'password' => 'password-di-prova',
            ]);
            $this->fail('Il database deve rifiutare email duplicate tra account.');
        } catch (QueryException $exception) {
            $this->assertSame('23000', $exception->getCode());
        }

        $this->assertSame(1, $first::count());
        $this->assertSame(0, $second::count());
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

    public function test_email_updates_and_deletes_keep_the_global_registry_consistent(): void
    {
        $user = User::factory()->create(['email' => 'Persona@example.test']);
        $worker = Worker::create([
            'name' => 'Operaio test',
            'email' => 'operaio@example.test',
            'password' => 'password-di-prova',
        ]);

        try {
            $worker->update(['email' => ' PERSONA@example.test ']);
            $this->fail('Il database deve rifiutare modifiche verso email già utilizzate.');
        } catch (QueryException $exception) {
            $this->assertSame('23000', $exception->getCode());
        }

        $this->assertSame('operaio@example.test', $worker->fresh()->email);
        $user->update(['email' => 'nuovo@example.test']);
        $worker->update(['email' => 'persona@example.test']);
        $worker->delete();

        $this->assertDatabaseMissing('account_email_registry', ['email' => 'persona@example.test']);
        $this->assertDatabaseHas('account_email_registry', ['email' => 'nuovo@example.test']);
    }

    public function test_direct_insert_without_a_registered_email_is_rejected(): void
    {
        $this->expectException(QueryException::class);

        DB::table('workers')->insert([
            'name' => 'Operaio test',
            'email' => 'senza-registro@example.test',
            'password' => 'password-di-prova',
        ]);
    }

    public function test_an_account_cannot_use_another_account_types_registry_entry(): void
    {
        User::factory()->create(['email' => 'utente@example.test']);

        $this->expectException(QueryException::class);

        DB::table('workers')->insert([
            'name' => 'Operaio test',
            'email' => 'utente@example.test',
            'account_registry_type' => 'users',
            'password' => 'password-di-prova',
        ]);
    }

    public function test_email_can_be_updated_when_the_account_was_partially_loaded(): void
    {
        $user = User::factory()->create(['email' => 'vecchia@example.test']);
        $partial = User::query()->select('id')->findOrFail($user->id);

        $partial->update(['email' => 'nuova@example.test']);

        $this->assertDatabaseMissing('account_email_registry', ['email' => 'vecchia@example.test']);
        $this->assertDatabaseHas('account_email_registry', ['email' => 'nuova@example.test']);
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
            ->expectsOutputToContain('Nessun conflitto di email rilevato')
            ->assertSuccessful();
    }
}
