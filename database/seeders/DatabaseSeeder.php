<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database. Reference data lives in the migrations,
     * so there is nothing to seed outside local development.
     */
    public function run(): void
    {
        if (app()->environment('local')) {
            $this->call(DevelopmentSeeder::class);
        }
    }
}
