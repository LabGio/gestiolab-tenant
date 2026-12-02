<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\Worker;
use App\Support\TenantTransitionLock;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

class PortalAccessSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        app(TenantTransitionLock::class)->checkBusinessOperation();
        $password = Hash::make('password123!');
        $adminRole = Role::findOrCreate('admin');

        User::query()
            ->whereIn('email', ['test@example.com', 'user@gestiolab.test'])
            ->get()
            ->each(function (User $user): void {
                $user->syncRoles([]);
                $user->delete();
            });

        $admin = User::query()->updateOrCreate(
            ['email' => 'admin@gestiolab.test'],
            [
                'name' => 'Amministratore Gestiolab',
                'password' => $password,
                'email_verified_at' => now(),
            ],
        );
        $admin->syncRoles([$adminRole]);

        foreach ([
            ['name' => 'Operaio Uno', 'email' => 'operaio1@gestiolab.test'],
            ['name' => 'Operaio Due', 'email' => 'operaio2@gestiolab.test'],
            ['name' => 'Operaio Tre', 'email' => 'operaio3@gestiolab.test'],
        ] as $worker) {
            Worker::query()->updateOrCreate(
                ['email' => $worker['email']],
                [
                    'name' => $worker['name'],
                    'password' => $password,
                    'is_active' => true,
                ],
            );
        }
    }
}
