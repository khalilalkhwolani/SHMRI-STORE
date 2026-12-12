<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Intentionally empty. No invented company data and no demo data is
        // seeded by default in any environment — not even when
        // STORE_SEED_DEMO=true. Demo data exists only on explicit request:
        //   php artisan db:seed --class=DemoDataSeeder   (local/testing only)
        // Create the first administrator with: php artisan shmri:create-admin
        // Import the real initial catalog with:
        //   php artisan shmri:import-initial-catalog --path=<photos> --publish
    }
}
