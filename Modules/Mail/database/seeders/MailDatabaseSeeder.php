<?php

namespace Modules\Mail\database\seeders;

use Illuminate\Database\Seeder;

class MailDatabaseSeeder extends Seeder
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
