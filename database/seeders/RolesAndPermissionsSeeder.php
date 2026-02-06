<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $manageUsers = Permission::firstOrCreate(['name' => 'manage users']);

        $adminRole = Role::firstOrCreate(['name' => 'admin']);
        $userRole = Role::firstOrCreate(['name' => 'user']);

        $adminRole->givePermissionTo($manageUsers);

        // Convenience for local/dev: ensure at least one admin.
        if (!app()->environment('production')) {
            $adminUser = User::updateOrCreate(
                ['email' => 'admin@gestiolab.test'],
                [
                    'name' => 'Admin',
                    'password' => 'Password123!',
                    'email_verified_at' => now(),
                ]
            );
            $adminUser->syncRoles([$adminRole]);

            $standardUser = User::updateOrCreate(
                ['email' => 'user@gestiolab.test'],
                [
                    'name' => 'User',
                    'password' => 'Password123!',
                    'email_verified_at' => now(),
                ]
            );
            $standardUser->syncRoles([$userRole]);

            if (User::role('admin')->count() === 0) {
                $candidate = User::where('email', 'admin@example.com')->first() ?? User::query()->orderBy('id')->first();
                if ($candidate) {
                    $candidate->assignRole($adminRole);
                }
            }

            // Default role assignment for users without roles.
            User::query()->doesntHave('roles')->each(function (User $user) use ($userRole) {
                $user->assignRole($userRole);
            });
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
