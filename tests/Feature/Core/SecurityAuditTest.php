<?php

namespace Tests\Feature\Core;

use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Core\Entities\User;
use Modules\Core\Enums\UserRole;
use Modules\Core\Enums\UserStatus;
use PragmaRX\Google2FA\Google2FA;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Concerns\MakesCompanies;
use Tests\DatabaseTestCase;

/**
 * Changes that open or close access are written to the activity log, with who did them and what
 * changed, and never with a secret.
 */
class SecurityAuditTest extends DatabaseTestCase
{
    use MakesCompanies;

    public function test_a_role_change_on_a_user_is_audited(): void
    {
        $superAdmin = $this->superAdmin();
        $user = User::factory()->create();
        $user->assignRole(UserRole::IT_ADMIN->value);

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

        $activity = $this->lastActivity('role-changed');

        $this->assertSame('User', $activity->log_name);
        $this->assertTrue($activity->subject->is($user));
        $this->assertTrue($activity->causer->is($superAdmin));
        $this->assertSame(UserRole::IT_ADMIN->value, $activity->properties['old_role']);
        $this->assertSame(UserRole::COMPANY_ADMIN->value, $activity->properties['new_role']);

        // Saving the same role again is not a change.
        $this->actingAs($superAdmin)->put($this->siteUrl("/ar/admin/users/{$user->id}"), [
            'name' => 'Renamed only',
            'email' => $user->email,
            'status' => UserStatus::ACTIVE->value,
            'locale' => 'ar',
            'role' => UserRole::COMPANY_ADMIN->value,
            'companies' => [$this->makeCompany()->id],
        ]);

        $this->assertSame(1, Activity::query()->where('event', 'role-changed')->where('subject_id', $user->id)->count());
    }

    public function test_role_create_rename_permission_changes_and_delete_are_audited(): void
    {
        $superAdmin = $this->superAdmin();
        $id = fn (string $name) => Permission::findByName($name)->id;

        $this->actingAs($superAdmin)->post($this->siteUrl('/ar/admin/roles'), [
            'name' => 'Auditor',
            'permissions' => [$id('User View List')],
        ])->assertSessionHasNoErrors();

        $role = Role::findByName('Auditor');
        $created = $this->lastActivity('created', 'Role');
        $this->assertTrue($created->causer->is($superAdmin));
        $this->assertSame($role->id, $created->subject_id);
        $this->assertSame(['User View List'], $created->properties['added']);

        $this->actingAs($superAdmin)->put($this->siteUrl("/ar/admin/roles/{$role->id}"), [
            'name' => 'Reviewer',
            'permissions' => [$id('User View List'), $id('Setting Update')],
        ])->assertSessionHasNoErrors();

        $renamed = $this->lastActivity('renamed', 'Role');
        $this->assertSame('Auditor', $renamed->attribute_changes['old']['name']);
        $this->assertSame('Reviewer', $renamed->attribute_changes['attributes']['name']);

        $changed = $this->lastActivity('permissions-changed', 'Role');
        $this->assertSame(['Setting Update'], $changed->properties['added']);
        $this->assertSame([], $changed->properties['removed']);

        $this->actingAs($superAdmin)->put($this->siteUrl("/ar/admin/roles/{$role->id}"), [
            'name' => 'Reviewer',
            'permissions' => [$id('Setting Update')],
        ])->assertSessionHasNoErrors();

        $this->assertSame(['User View List'], $this->lastActivity('permissions-changed', 'Role')->properties['removed']);

        $this->actingAs($superAdmin)->delete($this->siteUrl("/ar/admin/roles/{$role->id}"))->assertSessionHas('success');

        $deleted = $this->lastActivity('deleted', 'Role');
        $this->assertSame($role->id, $deleted->subject_id);
        $this->assertSame('Reviewer', $deleted->attribute_changes['old']['name']);

        // Role entries show to who may list roles.
        $this->actingAs($superAdmin)
            ->get($this->siteUrl('/ar/admin/activity-log?filter[log_name]=Role'))
            ->assertInertia(fn (Assert $page) => $page->where('table.meta.total', 5));
    }

    public function test_settings_update_is_audited_with_old_and_new_values(): void
    {
        $superAdmin = $this->superAdmin();

        $this->actingAs($superAdmin)->put($this->siteUrl('/ar/admin/settings'), [
            'site_name' => 'Mazaya Mail',
            'panel_color' => '#1B2A5E',
            'default_locale' => 'ar',
        ])->assertSessionHasNoErrors();

        $activity = $this->lastActivity('updated', 'Setting');
        $this->assertTrue($activity->causer->is($superAdmin));
        $this->assertSame(['site_name' => 'Maraqa Mail'], $activity->attribute_changes['old']);
        $this->assertSame(['site_name' => 'Mazaya Mail'], $activity->attribute_changes['attributes']);

        // Settings entries show to who may open the settings, and to nobody else.
        $this->actingAs($superAdmin)
            ->get($this->siteUrl('/ar/admin/activity-log?filter[log_name]=Setting'))
            ->assertInertia(fn (Assert $page) => $page->where('table.meta.total', 1));

        $companyAdmin = User::factory()->create();
        $companyAdmin->assignRole(UserRole::COMPANY_ADMIN->value);

        $this->actingAs($companyAdmin)
            ->get($this->siteUrl('/ar/admin/activity-log?filter[log_name]=Setting'))
            ->assertInertia(fn (Assert $page) => $page->where('table.meta.total', 0));
    }

    public function test_two_factor_changes_are_audited_without_secrets(): void
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::IT_ADMIN->value);

        $this->actingAs($user)->post($this->siteUrl('/ar/admin/profile/two-factor'), ['password' => 'password'])->assertSessionHasNoErrors();
        $secret = decrypt($user->fresh()->two_factor_secret);

        $this->actingAs($user)->post($this->siteUrl('/ar/admin/profile/two-factor/confirm'), [
            'code' => (new Google2FA)->getCurrentOtp($secret),
        ])->assertSessionHasNoErrors();
        $firstCodes = $user->fresh()->recoveryCodes();

        $this->actingAs($user)->post($this->siteUrl('/ar/admin/profile/two-factor/recovery-codes'), ['password' => 'password'])->assertSessionHasNoErrors();
        $secondCodes = $user->fresh()->recoveryCodes();

        $this->actingAs($user)->delete($this->siteUrl('/ar/admin/profile/two-factor'), ['password' => 'password'])->assertSessionHasNoErrors();

        foreach (['two-factor-enabled', 'two-factor-confirmed', 'recovery-codes-regenerated', 'two-factor-disabled'] as $event) {
            $activity = $this->lastActivity($event, 'User');
            $this->assertTrue($activity->subject->is($user), $event);
            $this->assertTrue($activity->causer->is($user), $event);
        }

        $logged = DB::table('activity_log')->get()->map(fn ($row) => json_encode($row))->implode("\n");
        $this->assertStringNotContainsString($secret, $logged);
        $this->assertStringNotContainsString('two_factor', $logged);
        foreach ([...$firstCodes, ...$secondCodes] as $code) {
            $this->assertStringNotContainsString($code, $logged);
        }
    }

    private function lastActivity(string $event, ?string $logName = null): Activity
    {
        return Activity::query()
            ->where('event', $event)
            ->when($logName, fn ($query) => $query->where('log_name', $logName))
            ->latest('id')
            ->firstOrFail();
    }

    private function superAdmin(): User
    {
        return User::where('email', config('admin.email'))->firstOrFail();
    }
}
