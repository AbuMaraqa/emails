<?php

// The first admin account, created by Modules\Core\database\seeders\AdminSeeder from ADMIN_* in .env.
// There is no default password: this platform controls real mailboxes, so the seeder refuses to
// create the account while ADMIN_PASSWORD is empty.
return [
    'name' => env('ADMIN_NAME') ?: 'Super Admin',
    'email' => env('ADMIN_EMAIL') ?: 'admin@admin.com',
    'password' => env('ADMIN_PASSWORD') ?: null,
];
