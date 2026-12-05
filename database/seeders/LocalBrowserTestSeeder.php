<?php

namespace Database\Seeders;

use App\Models\CompanySetting;
use App\Models\PlatformAccount;
use App\Models\Tenant;
use App\Models\TenantAssistanceSettings;
use App\Models\TenantDocumentNumbering;
use App\Models\TenantFatturapaSettings;
use App\Models\User;
use App\Services\TenantContext;
use App\Services\TenantFeatures;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use RuntimeException;
use Spatie\Permission\Models\Role;

class LocalBrowserTestSeeder extends Seeder
{
    public function run(): void
    {
        $connection = config('database.default');
        $database = config('local_browser_test.database');
        if (! app()->environment('local') || config('local_browser_test.enabled') !== true
            || ! is_string($database) || $database === ''
            || config("database.connections.$connection.driver") !== 'mysql'
            || ! in_array(config("database.connections.$connection.host"), ['127.0.0.1', 'localhost', '::1'], true)
            || config("database.connections.$connection.url")
            || DB::connection()->getDatabaseName() !== $database
            || config('mail.default') !== 'array'
            || config('mail.mailers.array.transport') !== 'array') {
            throw new RuntimeException('Il seeder richiede la modalità browser locale, MySQL locale e posta array.');
        }
        if (! $this->command || $this->command->option('no-interaction')
            || ! defined('STDIN') || ! stream_isatty(STDIN)) {
            throw new RuntimeException('Eseguire il seeder in un terminale interattivo per inserire le password.');
        }
        if (Tenant::query()->exists() || PlatformAccount::query()->exists()
            || DB::table('users')->exists() || DB::table('workers')->exists() || DB::table('agents')->exists()) {
            throw new RuntimeException('Il seeder richiede archivi aziende e account vuoti; nessun dato è stato modificato.');
        }

        $passwords = [];
        foreach (['piattaforma', 'azienda A', 'azienda B'] as $label) {
            $password = $this->command->secret("Password per $label");
            if (! is_string($password) || Validator::make(
                ['password' => $password],
                ['password' => ['required', Password::min(10)->mixedCase()->numbers()->symbols()]],
            )->fails()) {
                throw new RuntimeException('Password non valida: usare almeno 10 caratteri, maiuscole, minuscole, numeri e simboli.');
            }
            $passwords[] = $password;
        }

        $auditConnection = config('audit.db_connection');
        config(['audit.db_connection' => DB::getDefaultConnection()]);
        try {
            DB::transaction(function () use ($passwords): void {
                $this->callWith(RolesAndPermissionsSeeder::class, ['preserveExisting' => true]);
                $this->callWith(VatRateSeeder::class, ['preserveExisting' => true]);
                $this->callWith(NatureSeeder::class, ['preserveExisting' => true]);

                $platform = PlatformAccount::create([
                    'name' => 'Piattaforma demo', 'email' => 'platform@gestiolab.test',
                    'password' => $passwords[0], 'is_active' => true,
                ]);
                $platform->assignRole(Role::findOrCreate(PlatformAccount::ROLE_ADMIN, 'platform'));

                foreach (['A', 'B'] as $index => $label) {
                    $tenant = Tenant::create(['name' => "Azienda demo $label", 'status' => Tenant::STATUS_ACTIVE]);
                    $tenant->featureSettings()->create(app(TenantFeatures::class)->values(array_keys(TenantFeatures::LABELS)));
                    $tenant->documentNumbering()->create([
                        'start_year' => now()->year,
                        ...array_fill_keys(array_keys(TenantDocumentNumbering::STARTS), 1),
                    ]);
                    $tenant->assistanceSettings()->create(TenantAssistanceSettings::DEFAULTS);
                    $tenant->fatturapaSettings()->create(TenantFatturapaSettings::DEFAULTS);
                    app(TenantContext::class)->runForJob($tenant->id, function () use ($tenant, $label, $index, $passwords): void {
                        CompanySetting::create(['company_name' => $tenant->name, 'is_active' => true]);
                        $this->call([SmallBusinessChartOfAccountsSeeder::class, PaymentMethodSeeder::class]);
                        $admin = new User([
                            'name' => "Amministratore demo $label",
                            'email' => 'admin-'.strtolower($label).'@gestiolab.test',
                            'password' => $passwords[$index + 1], 'is_active' => true,
                        ]);
                        $admin->tenant()->associate($tenant);
                        $admin->save();
                        $admin->assignRole('admin');
                    });
                }
            });
        } finally {
            config(['audit.db_connection' => $auditConnection]);
        }

        $this->command->info('Creati: platform@gestiolab.test, admin-a@gestiolab.test, admin-b@gestiolab.test.');
        $this->command->warn('Solo dati fittizi: la posta è disabilitata e i servizi esterni restano bloccati.');
    }
}
