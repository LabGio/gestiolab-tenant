<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();
/*
        User::firstOrCreate([
            'email' => 'test@example.com',
        ], [
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);
*/
        // Create a deterministic test user if it doesn't exist
        if (!User::where('email', 'test@example.com')->exists()) {
            User::factory()->testUser()->create();
        }
        $this->call([
            ItalianCitiesSeeder::class,
            CustomerSeeder::class,
            AddressSeeder::class,
            CustomerContactSeeder::class,
            ProductCategorySeeder::class,
            ProductSeeder::class,
            OrderSeeder::class,
            QuoteSeeder::class,
            DdtSeeder::class,
            InvoiceSeeder::class,
        ]);
    }
}
