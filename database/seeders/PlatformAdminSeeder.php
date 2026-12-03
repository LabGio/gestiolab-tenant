<?php

namespace Database\Seeders;

use App\Models\PlatformAccount;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class PlatformAdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = config('platform.admin_email');
        $password = config('platform.admin_password');

        if (!is_string($email) || !is_string($password)) {
            throw new RuntimeException('Configurare ADMIN_PLATFORM e ADMIN_PLATFORM_PW prima del seeder.');
        }

        $email = strtolower(trim($email));

        if (Validator::make(
            ['email' => $email, 'password' => $password],
            [
                'email' => ['required', 'email', 'max:255'],
                'password' => ['required', Password::min(10)->mixedCase()->numbers()->symbols()],
            ],
        )->fails()) {
            throw new RuntimeException('Credenziali piattaforma non valide: verificare email e requisiti della password.');
        }

        DB::transaction(function () use ($email, $password): void {
            if (PlatformAccount::query()->exists()) {
                throw new RuntimeException('Esiste già un account piattaforma: nessun account è stato modificato.');
            }

            foreach (['users', 'workers', 'agents'] as $table) {
                if (DB::table($table)->whereRaw('LOWER(TRIM(email)) = ?', [$email])->exists()) {
                    throw new RuntimeException('Email piattaforma già utilizzata da un account aziendale.');
                }
            }

            $this->callWith(RolesAndPermissionsSeeder::class, ['preserveExisting' => true]);
            $role = Role::findOrCreate(PlatformAccount::ROLE_ADMIN, 'platform');
            $account = PlatformAccount::create([
                'name' => 'Amministratore piattaforma',
                'email' => $email,
                'password' => $password,
                'is_active' => true,
            ]);
            $account->assignRole($role);
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
