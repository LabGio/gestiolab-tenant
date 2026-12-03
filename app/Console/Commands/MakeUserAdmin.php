<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class MakeUserAdmin extends Command
{
    protected $signature = 'users:make-admin {email : Email dell\'utente da promuovere}';

    protected $description = 'Assegna il ruolo admin a un utente (creando ruolo/permessi se mancanti)';

    public function handle(): int
    {
        app(\App\Support\TenantTransitionLock::class)->checkBusinessOperation();
        $email = (string) $this->argument('email');

        $user = User::where('email', $email)->first();
        if (!$user) {
            $this->error("Utente non trovato: {$email}");
            return self::FAILURE;
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $manageUsers = Permission::firstOrCreate(['name' => 'manage users']);
        $adminRole = Role::firstOrCreate(['name' => 'admin']);
        $adminRole->givePermissionTo($manageUsers);

        DB::transaction(fn () => $user->syncRoles([$adminRole]));

        $this->info("OK: {$email} ora è admin");
        return self::SUCCESS;
    }
}
