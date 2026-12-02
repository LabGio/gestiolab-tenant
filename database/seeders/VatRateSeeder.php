<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class VatRateSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(bool $preserveExisting = false): void
    {
        $now = now();
        $rates = [0, 4, 5, 10, 22];

        foreach ($rates as $rate) {
            if ($preserveExisting) {
                if (!DB::table('vat_rates')->where('rate', $rate)->exists()) {
                    DB::table('vat_rates')->insert(['rate' => $rate, 'updated_at' => $now, 'created_at' => $now]);
                }
            } else {
                DB::table('vat_rates')->updateOrInsert(
                    ['rate' => $rate],
                    ['updated_at' => $now, 'created_at' => $now]
                );
            }
        }
    }
}
