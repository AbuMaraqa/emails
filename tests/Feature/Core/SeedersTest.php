<?php

namespace Tests\Feature\Core;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Modules\Core\Entities\User;
use Modules\Core\Enums\UserRole;
use Modules\Core\Enums\UserStatus;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\DatabaseTestCase;

/**
 * `db:seed` gives a fresh platform its four system roles, every permission, and one Super Admin
 * from ADMIN_* in .env. Running it again changes nothing.
 */
class SeedersTest extends DatabaseTestCase
{
    public function test_the_four_system_roles_exist(): void
    {
        $this->assertEqualsCanonicalizing(
            ['Super Admin', 'Company Admin', 'IT Admin', 'Employee'],
            Role::pluck('name')->all(),
        );
        $this->assertSame(['Super Admin', 'Company Admin', 'IT Admin', 'Employee'], UserRole::system());
    }

    public function test_super_admin_has_every_permission(): void
    {
        $this->assertGreaterThan(0, Permission::count());
        $this->assertSame(Permission::count(), Role::findByName('Super Admin')->permissions()->count());
    }

    public function test_company_admin_cannot_manage_roles_or_settings(): void
    {
        $role = Role::findByName('Company Admin');

        $this->assertFalse($role->hasPermissionTo('Roles And Permissions Update'));
        $this->assertFalse($role->hasPermissionTo('Setting Update'));
        $this->assertTrue($role->hasPermissionTo('User Create'));
        $this->assertTrue($role->hasPermissionTo('Activity Log View List'));
    }

    public function test_it_admin_and_employee_get_only_their_permissions(): void
    {
        $this->assertEqualsCanonicalizing(
            ['Activity Log View List', 'Employee View List', 'Employee View', 'Mail Account View List', 'Mail Account Create', 'Mail Account Update', 'Mail Account View', 'Signature View List'],
            Role::findByName('IT Admin')->permissions()->pluck('name')->all(),
        );
        $this->assertSame(0, Role::findByName('Employee')->permissions()->count());
    }

    public function test_admin_account_is_seeded_as_super_admin(): void
    {
        $admin = User::where('email', config('admin.email'))->firstOrFail();

        $this->assertTrue($admin->hasRole('Super Admin'));
        $this->assertTrue($admin->isSuperAdmin());
        $this->assertTrue($admin->isStaff());
        $this->assertNotNull($admin->email_verified_at);
    }

    public function test_seeding_twice_changes_nothing(): void
    {
        $counts = fn () => [Role::count(), Permission::count(), User::count(), Role::findByName('Super Admin')->permissions()->count()];
        $before = $counts();

        Artisan::call('db:seed', ['--force' => true]);

        $this->assertSame($before, $counts());
    }

    /**
     * Seeding again on a live platform must not undo what was changed since: the admin's new
     * password, a switched-off account or another role stay as they are.
     */
    public function test_seeding_again_leaves_an_existing_admin_alone(): void
    {
        $admin = User::where('email', config('admin.email'))->firstOrFail();
        $admin->forceFill(['password' => 'Changed-later-2026', 'status' => UserStatus::INACTIVE, 'name' => 'Renamed'])->save();
        $admin->syncRoles([UserRole::COMPANY_ADMIN->value]);

        Artisan::call('db:seed', ['--force' => true]);

        $admin = $admin->fresh();
        $this->assertTrue(Hash::check('Changed-later-2026', $admin->password));
        $this->assertSame(UserStatus::INACTIVE, $admin->status);
        $this->assertSame('Renamed', $admin->name);
        $this->assertSame([UserRole::COMPANY_ADMIN->value], $admin->getRoleNames()->all());
    }

    public function test_admin_seeder_refuses_an_empty_password(): void
    {
        config(['admin.password' => null, 'admin.email' => 'second@admin.com']);

        Artisan::call('db:seed', ['--class' => 'Modules\\Core\\database\\seeders\\AdminSeeder', '--force' => true]);

        $this->assertDatabaseMissing('users', ['email' => 'second@admin.com']);
    }

    /**
     * .env.production.example carries CHANGE_ME: seeding before it is filled in must not leave a
     * Super Admin with a password anyone can read in the repository.
     */
    public function test_admin_seeder_refuses_the_example_values(): void
    {
        foreach ([['CHANGE_ME', 'CHANGE_ME'], ['real@admin.com', 'CHANGE_ME'], ['not-an-email', 'Strong-pass-2026']] as [$email, $password]) {
            config(['admin.email' => $email, 'admin.password' => $password]);

            Artisan::call('db:seed', ['--class' => 'Modules\\Core\\database\\seeders\\AdminSeeder', '--force' => true]);

            $this->assertDatabaseMissing('users', ['email' => strtolower($email)]);
        }
    }
}
