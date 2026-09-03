<?php

namespace Database\Seeders;

use Database\Seeders\Admin\RolePermissionSeeder;
use Database\Seeders\Admin\SuperAdminSeeder;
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
        // Roles and permissions first: SuperAdminSeeder assigns one of them.
        $this->call([
            RolePermissionSeeder::class,
            SuperAdminSeeder::class,
            // Badges are matched on slug, so re-seeding refreshes the wording
            // without detaching anybody's earned badge.
            BadgeSeeder::class,
        ]);
    }
}
