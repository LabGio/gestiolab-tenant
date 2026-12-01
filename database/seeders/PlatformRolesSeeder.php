<?php

namespace Database\Seeders;

use App\Models\PlatformAccount;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class PlatformRolesSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Role::findOrCreate(PlatformAccount::ROLE_ADMIN, 'platform');
        Role::findOrCreate(PlatformAccount::ROLE_SUPPORT_SUPER, 'platform');

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
