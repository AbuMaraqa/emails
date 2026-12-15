<?php

namespace Tests\Feature\Core;

use Inertia\Testing\AssertableInertia as Assert;
use Modules\Core\Entities\User;
use Modules\Core\Enums\UserRole;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\DatabaseTestCase;

class RolePagesTest extends DatabaseTestCase
{
    public function test_permissions_are_grouped_by_module(): void
    {
        $this->actingAs($this->superAdmin())
            ->get($this->siteUrl('/ar/admin/roles'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Core/Roles/Index')
                ->where('table.meta.total', Role::count())
                ->where('permissionGroups', function ($groups): bool {
                    $groups = collect($groups)->keyBy('key');
                    $users = Permission::where('module_name', 'User Management')->pluck('id')->sort()->values()->all();

                    return $groups->has('user_management')
                        && $groups->has('roles_and_permissions')
                        && $groups->has('settings')
                        && $groups->has('activity_log')
                        && collect($groups['user_management']['permissions'])->pluck('id')->sort()->values()->all() === $users;
                }));
    }

    public function test_sidebar_has_roles_under_administration(): void
    {
        $this->actingAs($this->superAdmin())
            ->get($this->siteUrl('/ar/admin'))
            ->assertInertia(fn (Assert $page) => $page->where('sidebar', fn ($sidebar) => str_contains(json_encode($sidebar), '"roles.index"')));
    }

    public function test_custom_role_can_be_created_and_deleted(): void
    {
        $superAdmin = $this->superAdmin();
        $permission = Permission::findByName('Activity Log View List');

        $this->actingAs($superAdmin)
            ->post($this->siteUrl('/ar/admin/roles'), ['name' => 'Auditor', 'permissions' => [$permission->id]])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $role = Role::findByName('Auditor');
        $this->assertTrue($role->hasPermissionTo('Activity Log View List'));

        $this->actingAs($superAdmin)
            ->put($this->siteUrl("/ar/admin/roles/{$role->id}"), ['name' => 'Auditors', 'permissions' => []])
            ->assertSessionHasNoErrors();

        $this->assertSame('Auditors', $role->fresh()->name);
        $this->assertCount(0, $role->fresh()->permissions);

        $this->actingAs($superAdmin)
            ->delete($this->siteUrl("/ar/admin/roles/{$role->id}"))
            ->assertSessionHas('success');

        $this->assertModelMissing($role);
    }

    public function test_role_given_to_users_cannot_be_deleted(): void
    {
        $role = Role::create(['name' => 'Auditor', 'guard_name' => 'web']);
        User::factory()->create()->assignRole($role);

        $this->actingAs($this->superAdmin())
            ->delete($this->siteUrl("/ar/admin/roles/{$role->id}"))
            ->assertSessionHas('error');

        $this->assertModelExists($role);
    }

    public function test_system_roles_cannot_be_renamed_or_deleted(): void
    {
        $superAdmin = $this->superAdmin();

        foreach ([UserRole::COMPANY_ADMIN, UserRole::IT_ADMIN, UserRole::EMPLOYEE] as $system) {
            $role = Role::findByName($system->value);

            $this->actingAs($superAdmin)
                ->put($this->siteUrl("/ar/admin/roles/{$role->id}"), ['name' => 'Renamed', 'permissions' => []])
                ->assertSessionHasErrors('name');

            $this->assertSame($system->value, $role->fresh()->name);
        }

        foreach (UserRole::system() as $name) {
            $role = Role::findByName($name);

            $this->actingAs($superAdmin)->delete($this->siteUrl("/ar/admin/roles/{$role->id}"))->assertForbidden();

            $this->assertModelExists($role);
        }

        // A Super Admin may still change a system role's permissions, keeping its name.
        $itAdmin = Role::findByName(UserRole::IT_ADMIN->value);
        $permission = Permission::findByName('User View List');

        $this->actingAs($superAdmin)
            ->put($this->siteUrl("/ar/admin/roles/{$itAdmin->id}"), ['name' => UserRole::IT_ADMIN->value, 'permissions' => [$permission->id]])
            ->assertSessionHasNoErrors();

        $this->assertTrue($itAdmin->fresh()->hasPermissionTo('User View List'));
        $this->assertFalse($itAdmin->fresh()->hasPermissionTo('Activity Log View List'));
    }

    public function test_super_admin_permissions_cannot_be_changed(): void
    {
        $role = Role::findByName(UserRole::SUPER_ADMIN->value);
        $before = $role->permissions()->count();

        $this->actingAs($this->superAdmin())
            ->put($this->siteUrl("/ar/admin/roles/{$role->id}"), ['name' => UserRole::SUPER_ADMIN->value, 'permissions' => []])
            ->assertForbidden();

        $this->assertSame($before, $role->fresh()->permissions()->count());
        $this->assertSame(Permission::count(), $before);
    }

    public function test_company_admin_cannot_change_system_role_permissions(): void
    {
        $companyAdmin = $this->userWithRole(UserRole::COMPANY_ADMIN);
        $companyAdminRole = Role::findByName(UserRole::COMPANY_ADMIN->value);
        $companyAdminRole->givePermissionTo(['Roles And Permissions View List', 'Roles And Permissions Update']);

        $setting = Permission::findByName('Setting Update');

        foreach ([UserRole::COMPANY_ADMIN, UserRole::IT_ADMIN, UserRole::EMPLOYEE] as $system) {
            $role = Role::findByName($system->value);

            $this->actingAs($companyAdmin)
                ->put($this->siteUrl("/ar/admin/roles/{$role->id}"), ['name' => $system->value, 'permissions' => [$setting->id]])
                ->assertForbidden();

            $this->assertFalse($role->fresh()->hasPermissionTo('Setting Update'));
        }
    }

    public function test_admin_cannot_grant_a_permission_they_do_not_hold(): void
    {
        $companyAdmin = $this->userWithRole(UserRole::COMPANY_ADMIN);
        Role::findByName(UserRole::COMPANY_ADMIN->value)->givePermissionTo(['Roles And Permissions View List', 'Roles And Permissions Create']);

        $this->actingAs($companyAdmin)
            ->post($this->siteUrl('/ar/admin/roles'), ['name' => 'Escalated', 'permissions' => [Permission::findByName('Setting Update')->id]])
            ->assertSessionHasErrors('permissions');

        $this->assertDatabaseMissing((new Role)->getTable(), ['name' => 'Escalated']);

        $this->actingAs($companyAdmin)
            ->post($this->siteUrl('/ar/admin/roles'), ['name' => 'Helpers', 'permissions' => [Permission::findByName('User View List')->id]])
            ->assertSessionHasNoErrors();

        $this->assertTrue(Role::findByName('Helpers')->hasPermissionTo('User View List'));
    }

    public function test_user_without_permission_gets_403(): void
    {
        $this->actingAs($this->userWithRole(UserRole::COMPANY_ADMIN))
            ->get($this->siteUrl('/ar/admin/roles'))
            ->assertForbidden();
    }

    private function superAdmin(): User
    {
        return User::where('email', config('admin.email'))->firstOrFail();
    }

    private function userWithRole(UserRole $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role->value);

        return $user;
    }
}
