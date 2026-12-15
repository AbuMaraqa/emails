<?php

namespace Modules\Core\database\seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Modules\Core\Entities\User;
use Modules\Core\Enums\UserRole;
use Modules\Core\Enums\UserStatus;
use Spatie\Permission\PermissionRegistrar;

/**
 * The platform's first account: a Super Admin, from ADMIN_NAME, ADMIN_EMAIL and ADMIN_PASSWORD in .env
 * (config/admin.php). There is no default password: while ADMIN_PASSWORD is empty nothing is created.
 * Created once: when the account exists, its name, password, status and role are left as they are.
 */
class AdminSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $password = (string) config('admin.password');
        $email = Str::lower(trim((string) config('admin.email')));

        if ($email !== '' && User::query()->where('email', $email)->exists()) {
            $this->command?->info("Admin account already exists: {$email}");

            return;
        }

        // CHANGE_ME is what .env.production.example carries: a password anyone can read there.
        if ($password === '' || $password === 'CHANGE_ME' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->command?->warn('ADMIN_EMAIL or ADMIN_PASSWORD is not filled in in .env: no admin account was created.');

            return;
        }

        $user = User::query()->create([
            'email' => $email,
            'name' => config('admin.name'),
            'password' => Hash::make($password),
            'status' => UserStatus::ACTIVE,
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        $user->syncRoles([UserRole::SUPER_ADMIN->value]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->command?->info("Admin account: {$email}");
    }
}
