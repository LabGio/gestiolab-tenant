<?php

namespace App\Console\Commands;

use App\Console\Concerns\RunsForTenant;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

class MakeUserAdmin extends Command
{
    use RunsForTenant;

    protected $signature = 'users:make-admin {email : Email dell\'utente da promuovere} {--tenant= : ID azienda}';

    protected $description = 'Assegna il ruolo admin a un utente aziendale';

    public function handle(): int
    {
        app(\App\Support\TenantTransitionLock::class)->checkBusinessOperation();
        return $this->runForTenant(null, fn (): int => $this->promote());
    }

    private function promote(): int
    {
        $email = (string) $this->argument('email');
        $role = Role::findByName('admin', 'web');
        $promoted = DB::transaction(function () use ($email, $role): bool {
            $user = User::query()->forCurrentTenant()->where('email', $email)->lockForUpdate()->first();
            if (!$user) {
                return false;
            }
            $user->syncRoles([$role]);

            return true;
        });
        if (!$promoted) {
            $this->error("Utente non trovato: {$email}");
            return self::FAILURE;
        }

        $this->info("OK: {$email} ora è admin");
        return self::SUCCESS;
    }
}
