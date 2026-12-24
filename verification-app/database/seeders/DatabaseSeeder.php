<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    /**
     * Demo data for local development and staging only. Roles are created by
     * the users migration, so production needs no seeding.
     */
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Demo data must never be loaded into production.');
        }

        $this->call(DemoSeeder::class);
    }
}
