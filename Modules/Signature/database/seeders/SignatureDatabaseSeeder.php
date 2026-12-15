<?php

namespace Modules\Signature\database\seeders;

use Illuminate\Database\Seeder;

class SignatureDatabaseSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $this->call([
            PermissionSeeder::class,
        ]);
    }
}
