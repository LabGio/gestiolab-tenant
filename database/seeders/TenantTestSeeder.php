<?php

namespace Database\Seeders;

use App\Models\Tenant;
use Illuminate\Database\Seeder;
use LogicException;

class TenantTestSeeder extends Seeder
{
    public function run(): void
    {
        if (!app()->environment('testing')) {
            throw new LogicException('Il seeder dei tenant di prova è disponibile solo in ambiente testing.');
        }

        foreach (['Azienda prova A', 'Azienda prova B'] as $name) {
            Tenant::query()->firstOrCreate(
                ['name' => $name],
                ['status' => Tenant::STATUS_ACTIVE],
            );
        }
    }
}
