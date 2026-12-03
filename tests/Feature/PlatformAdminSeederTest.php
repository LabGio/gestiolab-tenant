<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\PlatformAccount;
use App\Models\User;
use App\Models\Worker;
use Database\Seeders\PlatformAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class PlatformAdminSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'platform.admin_email' => 'Platform@example.test',
            'platform.admin_password' => 'ValidPassword123!',
        ]);
    }

    public function test_it_creates_one_active_platform_administrator(): void
    {
        $this->seed(PlatformAdminSeeder::class);

        $account = PlatformAccount::query()->sole();
        $this->assertSame('platform@example.test', $account->email);
        $this->assertTrue($account->is_active);
        $this->assertTrue(Hash::check('ValidPassword123!', $account->password));
        $this->assertSame([PlatformAccount::ROLE_ADMIN], $account->getRoleNames()->all());
    }

    public function test_it_does_not_replace_an_existing_platform_account(): void
    {
        $this->seed(PlatformAdminSeeder::class);
        config(['platform.admin_password' => 'AnotherPassword123!']);

        try {
            $this->seed(PlatformAdminSeeder::class);
            $this->fail('Il seeder non deve modificare account esistenti.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Esiste già un account piattaforma', $exception->getMessage());
        }

        $this->assertSame(1, PlatformAccount::count());
        $this->assertTrue(Hash::check('ValidPassword123!', PlatformAccount::query()->sole()->password));
    }

    #[DataProvider('businessAccountTypes')]
    public function test_it_rejects_an_email_used_by_another_account_type(string $model): void
    {
        $model::create([
            'name' => 'Account aziendale',
            'email' => 'platform@example.test',
            'password' => 'ValidPassword123!',
        ]);

        try {
            $this->seed(PlatformAdminSeeder::class);
            $this->fail('Il seeder non deve creare account con email già usata.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Email piattaforma già utilizzata', $exception->getMessage());
        }

        $this->assertSame(0, PlatformAccount::count());
    }

    public static function businessAccountTypes(): array
    {
        return [
            'utente' => [User::class],
            'operaio' => [Worker::class],
            'agente' => [Agent::class],
        ];
    }

    public function test_it_rejects_invalid_configuration_without_creating_an_account(): void
    {
        config(['platform.admin_password' => 'weak']);

        try {
            $this->seed(PlatformAdminSeeder::class);
            $this->fail('Il seeder deve rifiutare una password non valida.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Credenziali piattaforma non valide', $exception->getMessage());
        }

        $this->assertSame(0, PlatformAccount::count());
    }
}
