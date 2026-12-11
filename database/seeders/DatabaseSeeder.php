<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // No invented company data is seeded by default.
        // Create the first administrator with: php artisan shmri:create-admin
        // Labelled demo data runs only when explicitly enabled outside
        // production (STORE_SEED_DEMO=true in local/testing).
        if (config('store.seed_demo') && app()->environment(['local', 'testing'])) {
            $this->call(DemoDataSeeder::class);
        }
    }
}
