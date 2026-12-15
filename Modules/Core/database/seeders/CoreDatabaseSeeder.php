<?php

namespace Modules\Core\database\seeders;

use Illuminate\Database\Seeder;

class CoreDatabaseSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $this->call([
            // First: the four system roles and Core's permissions.
            PermissionSeeder::class,
            // The Super Admin account (ADMIN_* in .env).
            AdminSeeder::class,
        ]);
    }
}
