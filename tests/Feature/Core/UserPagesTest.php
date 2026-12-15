<?php

namespace Tests\Feature\Core;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Core\Entities\User;
use Modules\Core\Enums\UserRole;
use Modules\Core\Enums\UserStatus;
use Spatie\Permission\Models\Role;
use Tests\Concerns\MakesCompanies;
use Tests\DatabaseTestCase;

class UserPagesTest extends DatabaseTestCase
{
    use MakesCompanies;

    public function test_index_lists_users_and_filters_by_role(): void
    {
        $this->userWithRole(UserRole::IT_ADMIN);
        $this->userWithRole(UserRole::IT_ADMIN);
        $this->userWithRole(UserRole::COMPANY_ADMIN);

        $this->actingAs($this->superAdmin())
            ->get($this->siteUrl('/ar/admin/users?filter[role]='.\Spatie\Permission\Models\Role::findByName(UserRole::IT_ADMIN->value)->id))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Core/Users/Index')
                ->where('table.meta.total', 2));
    }

    public function test_sidebar_has_users_under_administration(): void
    {
        $this->actingAs($this->superAdmin())
            ->get($this->siteUrl('/ar/admin'))
            ->assertInertia(fn (Assert $page) => $page->where('sidebar', fn ($sidebar) => str_contains(json_encode($sidebar), '"users.index"')));
    }

    public function test_super_admin_creates_user_with_role(): void
    {
        $this->actingAs($this->superAdmin())
            ->post($this->siteUrl('/ar/admin/users'), [
                'name' => 'Shadi',
                'email' => ' Shadi@Mazayaco.PS ',
                'password' => 'Strong-pass-2026',
                'status' => UserStatus::ACTIVE->value,
                'locale' => 'ar',
                'role' => UserRole::COMPANY_ADMIN->value,
                'companies' => [$this->makeCompany()->id],
            ])
            ->assertRedirect('/ar/admin/users');

        $user = User::where('email', 'shadi@mazayaco.ps')->firstOrFail();
        $this->assertTrue(Hash::check('Strong-pass-2026', $user->password));
        $this->assertTrue($user->hasRole(UserRole::COMPANY_ADMIN->value));
    }

    public function test_company_admin_cannot_assign_super_admin(): void
    {
        $companyAdmin = $this->userWithRole(UserRole::COMPANY_ADMIN);

        $this->actingAs($companyAdmin)
            ->post($this->siteUrl('/ar/admin/users'), [
                'name' => 'Intruder',
                'email' => 'intruder@example.com',
                'password' => 'Strong-pass-2026',
                'status' => UserStatus::ACTIVE->value,
                'locale' => 'ar',
                'role' => UserRole::SUPER_ADMIN->value,
            ])
            ->assertSessionHasErrors('role');

        $this->assertDatabaseMissing('users', ['email' => 'intruder@example.com']);

        $this->actingAs($companyAdmin)
            ->put($this->siteUrl("/ar/admin/users/{$companyAdmin->id}"), [
                'name' => $companyAdmin->name,
                'email' => $companyAdmin->email,
                'status' => UserStatus::ACTIVE->value,
                'locale' => 'ar',
                'role' => UserRole::SUPER_ADMIN->value,
            ])
            ->assertSessionHasErrors('role');

        $this->assertFalse($companyAdmin->fresh()->isSuperAdmin());
    }

    /**
     * MySQL compares role names without case: `super admin` must not slip past the policy as a
     * different name and then match the Super Admin role.
     */
    public function test_company_admin_cannot_assign_super_admin_in_another_case(): void
    {
        $companyAdmin = $this->userWithRole(UserRole::COMPANY_ADMIN);

        foreach (['super admin', 'SUPER ADMIN'] as $i => $name) {
            $this->actingAs($companyAdmin)
                ->post($this->siteUrl('/ar/admin/users'), [
                    'name' => 'Intruder',
                    'email' => "intruder{$i}@example.com",
                    'password' => 'Strong-pass-2026',
                    'status' => UserStatus::ACTIVE->value,
                    'locale' => 'ar',
                    'role' => $name,
                ])
                ->assertSessionHasErrors('role');

            $this->assertDatabaseMissing('users', ['email' => "intruder{$i}@example.com"]);

            $this->actingAs($companyAdmin)
                ->put($this->siteUrl("/ar/admin/users/{$companyAdmin->id}"), [
                    'name' => $companyAdmin->name,
                    'email' => $companyAdmin->email,
                    'status' => UserStatus::ACTIVE->value,
                    'locale' => 'ar',
                    'role' => $name,
                ])
                ->assertSessionHasErrors('role');

            $this->assertFalse($companyAdmin->fresh()->isSuperAdmin());
        }

        $this->assertSame(1, User::role(UserRole::SUPER_ADMIN->value)->count());
    }

    /**
     * A role is given only by someone who holds every permission in it: a custom role with
     * `Setting Update` must not be a way for a Company Admin to take that permission.
     */
    public function test_company_admin_cannot_assign_a_role_with_permissions_they_lack(): void
    {
        $companyAdmin = $this->userWithRole(UserRole::COMPANY_ADMIN);
        Role::create(['name' => 'Settings Editor', 'guard_name' => 'web'])->givePermissionTo('Setting Update', 'User View List');

        $this->actingAs($companyAdmin)
            ->get($this->siteUrl('/ar/admin/users/add'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('roleOptions', fn ($options) => ! collect($options)->contains('value', 'Settings Editor')
                    && ! collect($options)->contains('value', UserRole::SUPER_ADMIN->value)
                    && collect($options)->contains('value', UserRole::COMPANY_ADMIN->value)));

        $this->actingAs($companyAdmin)
            ->post($this->siteUrl('/ar/admin/users'), [
                'name' => 'Helper',
                'email' => 'helper@example.com',
                'password' => 'Strong-pass-2026',
                'status' => UserStatus::ACTIVE->value,
                'locale' => 'ar',
                'role' => 'Settings Editor',
            ])
            ->assertSessionHasErrors('role');

        $this->assertDatabaseMissing('users', ['email' => 'helper@example.com']);

        $this->actingAs($companyAdmin)
            ->put($this->siteUrl("/ar/admin/users/{$companyAdmin->id}"), [
                'name' => $companyAdmin->name,
                'email' => $companyAdmin->email,
                'status' => UserStatus::ACTIVE->value,
                'locale' => 'ar',
                'role' => 'Settings Editor',
            ])
            ->assertSessionHasErrors('role');

        $this->assertFalse($companyAdmin->fresh()->hasRole('Settings Editor'));
        $this->assertFalse($companyAdmin->fresh()->can('Setting Update'));
    }

    public function test_a_user_has_exactly_one_role(): void
    {
        $superAdmin = $this->superAdmin();

        $this->actingAs($superAdmin)
            ->post($this->siteUrl('/ar/admin/users'), [
                'name' => 'Two Roles',
                'email' => 'two@example.com',
                'password' => 'Strong-pass-2026',
                'status' => UserStatus::ACTIVE->value,
                'locale' => 'ar',
                'role' => [UserRole::IT_ADMIN->value, UserRole::COMPANY_ADMIN->value],
            ])
            ->assertSessionHasErrors('role');

        $this->assertDatabaseMissing('users', ['email' => 'two@example.com']);

        $user = $this->userWithRole(UserRole::IT_ADMIN);

        $this->actingAs($superAdmin)
            ->put($this->siteUrl("/ar/admin/users/{$user->id}"), [
                'name' => $user->name,
                'email' => $user->email,
                'status' => UserStatus::ACTIVE->value,
                'locale' => 'ar',
                'role' => UserRole::COMPANY_ADMIN->value,
                'companies' => [$this->makeCompany()->id],
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame([UserRole::COMPANY_ADMIN->value], $user->fresh()->getRoleNames()->all());

        $this->actingAs($superAdmin)
            ->get($this->siteUrl("/ar/admin/users/{$user->id}/edit"))
            ->assertInertia(fn (Assert $page) => $page->where('user.role', UserRole::COMPANY_ADMIN->value)->missing('user.roles'));
    }

    public function test_deactivating_a_user_ends_their_sessions(): void
    {
        $user = $this->userWithRole(UserRole::IT_ADMIN);
        $user->forceFill(['remember_token' => 'old-remember-token'])->saveQuietly();
        $this->openSession($user, 'their-session');
        $other = $this->userWithRole(UserRole::IT_ADMIN);
        $this->openSession($other, 'other-session');

        $this->actingAs($this->superAdmin())
            ->put($this->siteUrl("/ar/admin/users/{$user->id}"), [
                'name' => $user->name,
                'email' => $user->email,
                'status' => UserStatus::INACTIVE->value,
                'locale' => 'ar',
                'role' => UserRole::IT_ADMIN->value,
                'companies' => [$this->makeCompany()->id],
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
        $this->assertDatabaseHas('sessions', ['id' => 'other-session']);
        $this->assertNotSame('old-remember-token', $user->fresh()->remember_token);
    }

    public function test_company_admin_cannot_edit_a_super_admin(): void
    {
        $companyAdmin = $this->userWithRole(UserRole::COMPANY_ADMIN);
        $superAdmin = $this->superAdmin();

        $this->actingAs($companyAdmin)->get($this->siteUrl("/ar/admin/users/{$superAdmin->id}/edit"))->assertForbidden();

        $this->actingAs($companyAdmin)
            ->put($this->siteUrl("/ar/admin/users/{$superAdmin->id}"), [
                'name' => 'Taken over',
                'email' => $superAdmin->email,
                'status' => UserStatus::ACTIVE->value,
                'locale' => 'ar',
                'role' => UserRole::COMPANY_ADMIN->value,
            ])
            ->assertForbidden();

        $this->actingAs($companyAdmin)->put($this->siteUrl("/ar/admin/users/{$superAdmin->id}/password"), [
            'password' => 'Hijacked-2026',
            'password_confirmation' => 'Hijacked-2026',
        ])->assertForbidden();

        $this->actingAs($companyAdmin)->delete($this->siteUrl("/ar/admin/users/{$superAdmin->id}"))->assertForbidden();

        $this->assertNotSame('Taken over', $superAdmin->fresh()->name);
    }

    public function test_user_cannot_delete_themself(): void
    {
        $superAdmin = $this->superAdmin();
        $this->userWithRole(UserRole::SUPER_ADMIN);

        $this->actingAs($superAdmin)
            ->delete($this->siteUrl("/ar/admin/users/{$superAdmin->id}"))
            ->assertSessionHas('error', __('You cannot delete your own account.'));

        $this->assertModelExists($superAdmin);
    }

    public function test_last_super_admin_cannot_be_deleted_or_demoted(): void
    {
        $superAdmin = $this->superAdmin();
        $other = $this->userWithRole(UserRole::SUPER_ADMIN);

        // Two Super Admins: one may go.
        $this->actingAs($other)->delete($this->siteUrl("/ar/admin/users/{$superAdmin->id}"))->assertSessionHas('success');

        // Now $other is the last one: it cannot be demoted or deactivated, even by itself.
        $this->actingAs($other)
            ->put($this->siteUrl("/ar/admin/users/{$other->id}"), [
                'name' => $other->name,
                'email' => $other->email,
                'status' => UserStatus::ACTIVE->value,
                'locale' => 'ar',
                'role' => UserRole::COMPANY_ADMIN->value,
            ])
            ->assertSessionHasErrors('role');

        $this->actingAs($other)
            ->put($this->siteUrl("/ar/admin/users/{$other->id}"), [
                'name' => $other->name,
                'email' => $other->email,
                'status' => UserStatus::INACTIVE->value,
                'locale' => 'ar',
                'role' => UserRole::SUPER_ADMIN->value,
            ])
            ->assertSessionHasErrors('status');

        $this->assertTrue($other->fresh()->isSuperAdmin());
        $this->assertTrue($other->fresh()->isActive());
    }

    public function test_password_change_is_not_in_activity_log(): void
    {
        $superAdmin = $this->superAdmin();

        $this->actingAs($superAdmin)->post($this->siteUrl('/ar/admin/users'), [
            'name' => 'Logged',
            'email' => 'logged@example.com',
            'password' => 'Secret-first-2026',
            'status' => UserStatus::ACTIVE->value,
            'locale' => 'ar',
            'role' => UserRole::IT_ADMIN->value,
            'companies' => [$this->makeCompany()->id],
        ]);
        $user = User::where('email', 'logged@example.com')->firstOrFail();

        $this->actingAs($superAdmin)->put($this->siteUrl("/ar/admin/users/{$user->id}/password"), [
            'password' => 'Secret-second-2026',
            'password_confirmation' => 'Secret-second-2026',
        ])->assertSessionHas('success');

        $this->assertTrue(Hash::check('Secret-second-2026', $user->fresh()->password));

        // The reset itself is audited, but no field of the log carries the password or other secrets.
        $this->assertDatabaseHas('activity_log', ['subject_id' => $user->id, 'event' => 'password-reset']);

        $rows = DB::table('activity_log')->get();
        $changes = $rows->map(fn ($row) => $row->attribute_changes.' '.$row->properties)->implode("\n");
        $this->assertStringContainsString('logged@example.com', $changes);
        foreach (['password', 'remember_token', 'two_factor'] as $field) {
            $this->assertStringNotContainsString($field, $changes);
        }
        $this->assertStringNotContainsString('Secret-', $rows->map(fn ($row) => json_encode($row))->implode("\n"));
    }

    public function test_user_without_permission_gets_403(): void
    {
        $this->actingAs($this->userWithRole(UserRole::IT_ADMIN))
            ->get($this->siteUrl('/ar/admin/users'))
            ->assertForbidden();
    }

    private function superAdmin(): User
    {
        return User::where('email', config('admin.email'))->firstOrFail();
    }

    /**
     * A row in the database session table, as a signed-in browser leaves it.
     */
    private function openSession(User $user, string $id): void
    {
        DB::table('sessions')->insert([
            'id' => $id,
            'user_id' => $user->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Test',
            'payload' => base64_encode(serialize([])),
            'last_activity' => now()->getTimestamp(),
        ]);
    }

    private function userWithRole(UserRole $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role->value);

        return $user;
    }
}
