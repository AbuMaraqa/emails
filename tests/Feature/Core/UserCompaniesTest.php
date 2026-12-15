<?php

namespace Tests\Feature\Core;

use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Company\Entities\Company;
use Modules\Core\Entities\User;
use Modules\Core\Enums\UserRole;
use Modules\Core\Enums\UserStatus;
use Spatie\Activitylog\Models\Activity;
use Tests\DatabaseTestCase;

/**
 * Which companies an account may manage. A Company Admin works only with the people of their own
 * companies and gives access only to those companies.
 */
class UserCompaniesTest extends DatabaseTestCase
{
    public function test_super_admin_assigns_companies(): void
    {
        $first = $this->company('first');
        $second = $this->company('second');

        $this->actingAs($this->superAdmin())
            ->post($this->siteUrl('/ar/admin/users'), $this->payload([
                'email' => 'it@example.com',
                'role' => UserRole::IT_ADMIN->value,
                'companies' => [$first->id, $second->id],
            ]))
            ->assertSessionHasNoErrors();

        $user = User::where('email', 'it@example.com')->firstOrFail();
        $this->assertEqualsCanonicalizing([$first->id, $second->id], $user->companyIds());

        $this->actingAs($this->superAdmin())
            ->put($this->siteUrl("/ar/admin/users/{$user->id}"), $this->edit([
                'email' => 'it@example.com',
                'role' => UserRole::IT_ADMIN->value,
                'companies' => [$second->id],
            ]))
            ->assertSessionHasNoErrors();
        $this->assertSame([$second->id], User::find($user->id)->companyIds());

        $this->actingAs($this->superAdmin())
            ->get($this->siteUrl("/ar/admin/users/{$user->id}/edit"))
            ->assertInertia(fn (Assert $page) => $page
                ->where('user.companies', [$second->id])
                ->where('companyOptions', fn ($options) => collect($options)->pluck('value')->sort()->values()->all() === Company::query()->orderBy('id')->pluck('id')->all()));

        // A Super Admin reaches every company: they keep no company rows.
        $this->actingAs($this->superAdmin())
            ->post($this->siteUrl('/ar/admin/users'), $this->payload([
                'email' => 'boss@example.com',
                'role' => UserRole::SUPER_ADMIN->value,
                'companies' => [$first->id],
            ]))
            ->assertSessionHasNoErrors();
        $this->assertSame([], User::where('email', 'boss@example.com')->firstOrFail()->companyIds());
    }

    public function test_company_admin_only_assigns_own_companies(): void
    {
        $own = $this->company('own');
        $foreign = $this->company('foreign');
        $admin = $this->companyAdmin($own);

        $this->actingAs($admin)
            ->post($this->siteUrl('/ar/admin/users'), $this->payload([
                'email' => 'smuggled@example.com',
                'companies' => [$foreign->id],
            ]))
            ->assertSessionHasErrors('companies.0');
        $this->assertDatabaseMissing('users', ['email' => 'smuggled@example.com']);

        $this->actingAs($admin)
            ->post($this->siteUrl('/ar/admin/users'), $this->payload([
                'email' => 'mixed@example.com',
                'companies' => [$own->id, $foreign->id],
            ]))
            ->assertSessionHasErrors('companies.1');
        $this->assertDatabaseMissing('users', ['email' => 'mixed@example.com']);

        $this->actingAs($admin)
            ->get($this->siteUrl('/en/admin/users/add'))
            ->assertInertia(fn (Assert $page) => $page->where('companyOptions', [['value' => $own->id, 'label' => 'Own']]));

        $this->actingAs($admin)
            ->post($this->siteUrl('/ar/admin/users'), $this->payload([
                'email' => 'colleague@example.com',
                'companies' => [$own->id],
            ]))
            ->assertSessionHasNoErrors();
        $this->assertSame([$own->id], User::where('email', 'colleague@example.com')->firstOrFail()->companyIds());
    }

    public function test_company_admin_lists_only_users_of_their_companies(): void
    {
        $own = $this->company('own');
        $foreign = $this->company('foreign');
        $admin = $this->companyAdmin($own);
        $colleague = $this->userIn(UserRole::IT_ADMIN, $own);
        $shared = $this->userIn(UserRole::IT_ADMIN, $own, $foreign);
        $stranger = $this->userIn(UserRole::IT_ADMIN, $foreign);

        $this->actingAs($admin)
            ->get($this->siteUrl('/en/admin/users'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('table.data', fn ($rows) => collect($rows)->pluck('id')->sort()->values()->all() === collect([$admin->id, $colleague->id, $shared->id])->sort()->values()->all())
                // Only the companies the viewer manages are shown, not the user's others.
                ->where('table.data', fn ($rows) => collect($rows)->firstWhere('id', $shared->id)['companies'] === [['id' => $own->id, 'name' => 'Own']]));

        // The Super Admin and the stranger are not in the list, not even through the filter.
        $this->actingAs($admin)
            ->get($this->siteUrl("/en/admin/users?filter[company]={$foreign->id}"))
            ->assertInertia(fn (Assert $page) => $page->where('table.meta.total', 0));

        $this->actingAs($this->superAdmin())
            ->get($this->siteUrl("/en/admin/users?filter[company]={$foreign->id}"))
            ->assertInertia(fn (Assert $page) => $page
                ->where('table.data', fn ($rows) => collect($rows)->pluck('id')->sort()->values()->all() === collect([$shared->id, $stranger->id])->sort()->values()->all()));

        $this->assertNotContains($stranger->id, User::query()->visibleTo($admin)->pluck('id')->all());
        $this->assertNotContains($this->superAdmin()->id, User::query()->visibleTo($admin)->pluck('id')->all());
    }

    public function test_user_of_other_company_is_404_for_company_admin(): void
    {
        $own = $this->company('own');
        $foreign = $this->company('foreign');
        $admin = $this->companyAdmin($own);
        $stranger = $this->userIn(UserRole::IT_ADMIN, $foreign);

        $this->actingAs($admin)->get($this->siteUrl("/ar/admin/users/{$stranger->id}/edit"))->assertNotFound();
        $this->actingAs($admin)
            ->put($this->siteUrl("/ar/admin/users/{$stranger->id}"), $this->edit(['email' => $stranger->email, 'companies' => [$own->id]]))
            ->assertNotFound();
        $this->actingAs($admin)
            ->put($this->siteUrl("/ar/admin/users/{$stranger->id}/password"), ['password' => 'Taken-over-2026', 'password_confirmation' => 'Taken-over-2026'])
            ->assertNotFound();
        $this->actingAs($admin)->delete($this->siteUrl("/ar/admin/users/{$stranger->id}"))->assertNotFound();

        $this->assertModelExists($stranger);
        $this->assertSame([$foreign->id], User::find($stranger->id)->companyIds());
    }

    public function test_foreign_assignments_are_kept_when_company_admin_saves(): void
    {
        $own = $this->company('own');
        $second = $this->company('second');
        $foreign = $this->company('foreign');
        $admin = $this->companyAdmin($own, $second);
        $shared = $this->userIn(UserRole::IT_ADMIN, $own, $foreign);

        $this->actingAs($admin)
            ->get($this->siteUrl("/ar/admin/users/{$shared->id}/edit"))
            ->assertInertia(fn (Assert $page) => $page->where('user.companies', [$own->id]));

        // Moved from $own to $second; $foreign is not theirs to give or take.
        $this->actingAs($admin)
            ->put($this->siteUrl("/ar/admin/users/{$shared->id}"), $this->edit([
                'name' => $shared->name,
                'email' => $shared->email,
                'companies' => [$second->id],
            ]))
            ->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing([$second->id, $foreign->id], User::find($shared->id)->companyIds());

        // Deleting the account would take it from the other company too: refused.
        $this->actingAs($admin)
            ->delete($this->siteUrl("/ar/admin/users/{$shared->id}"))
            ->assertSessionHas('error');
        $this->assertModelExists($shared);
    }

    /**
     * An account that also works in a company the actor does not manage is not theirs to take over:
     * they only add or remove their own companies on it. The rest needs a Super Admin.
     */
    public function test_company_admin_cannot_change_the_account_of_a_user_shared_with_another_company(): void
    {
        $own = $this->company('own');
        $second = $this->company('second');
        $foreign = $this->company('foreign');
        $admin = $this->companyAdmin($own, $second);
        $shared = $this->userIn(UserRole::IT_ADMIN, $own, $foreign);
        $shared->update(['name' => 'Shared Person', 'email' => 'shared@example.com']);
        $same = ['name' => 'Shared Person', 'email' => 'shared@example.com', 'companies' => [$own->id]];

        foreach ([
            'name' => 'Taken over',
            'email' => 'attacker@example.com',
            'role' => UserRole::COMPANY_ADMIN->value,
            'status' => UserStatus::INACTIVE->value,
            'locale' => 'en',
        ] as $field => $value) {
            $this->actingAs($admin)
                ->put($this->siteUrl("/ar/admin/users/{$shared->id}"), $this->edit([...$same, $field => $value]))
                ->assertSessionHasErrors($field);
        }

        $fresh = User::find($shared->id);
        $this->assertSame(['Shared Person', 'shared@example.com', 'ar'], [$fresh->name, $fresh->email, $fresh->locale]);
        $this->assertSame(UserStatus::ACTIVE, $fresh->status);
        $this->assertSame([UserRole::IT_ADMIN->value], $fresh->getRoleNames()->all());

        // The actor's own companies are still theirs to add and remove, with the other fields sent or not.
        $this->actingAs($admin)
            ->put($this->siteUrl("/ar/admin/users/{$shared->id}"), ['companies' => [$own->id, $second->id]])
            ->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing([$own->id, $second->id, $foreign->id], User::find($shared->id)->companyIds());

        $this->actingAs($admin)
            ->put($this->siteUrl("/ar/admin/users/{$shared->id}"), $this->edit([...$same, 'companies' => [$second->id]]))
            ->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing([$second->id, $foreign->id], User::find($shared->id)->companyIds());

        // A Super Admin still changes everything.
        $this->actingAs($this->superAdmin())
            ->put($this->siteUrl("/ar/admin/users/{$shared->id}"), $this->edit(['name' => 'Renamed', 'email' => 'renamed@example.com', 'companies' => [$own->id, $foreign->id]]))
            ->assertSessionHasNoErrors();
        $this->assertSame('Renamed', User::find($shared->id)->name);
    }

    /**
     * Someone who stopped working in the actor's company but still works elsewhere leaves it: the
     * list may be empty only for them.
     */
    public function test_company_admin_removes_a_shared_user_from_their_only_company(): void
    {
        $own = $this->company('own');
        $foreign = $this->company('foreign');
        $admin = $this->companyAdmin($own);
        $shared = $this->userIn(UserRole::IT_ADMIN, $own, $foreign);
        $colleague = $this->userIn(UserRole::IT_ADMIN, $own);

        // Someone with no other company must keep one, and a form that says nothing changes nothing.
        $this->actingAs($admin)
            ->put($this->siteUrl("/ar/admin/users/{$colleague->id}"), $this->edit(['name' => $colleague->name, 'email' => $colleague->email, 'companies' => []]))
            ->assertSessionHasErrors('companies');
        $this->actingAs($admin)
            ->put($this->siteUrl("/ar/admin/users/{$shared->id}"), [])
            ->assertSessionHasErrors('companies');
        $this->assertEqualsCanonicalizing([$own->id, $foreign->id], User::find($shared->id)->companyIds());

        $this->actingAs($admin)
            ->put($this->siteUrl("/ar/admin/users/{$shared->id}"), ['companies' => []])
            ->assertSessionHasNoErrors();
        $this->assertSame([$foreign->id], User::find($shared->id)->companyIds());

        $this->actingAs($admin)->get($this->siteUrl("/ar/admin/users/{$shared->id}/edit"))->assertNotFound();
    }

    public function test_company_admin_cannot_reset_the_password_of_a_user_shared_with_another_company(): void
    {
        $own = $this->company('own');
        $foreign = $this->company('foreign');
        $admin = $this->companyAdmin($own);
        $shared = $this->userIn(UserRole::COMPANY_ADMIN, $own, $foreign);
        $colleague = $this->userIn(UserRole::IT_ADMIN, $own);
        $password = ['password' => 'Taken-over-2026', 'password_confirmation' => 'Taken-over-2026'];

        $this->actingAs($admin)
            ->put($this->siteUrl("/ar/admin/users/{$shared->id}/password"), $password)
            ->assertForbidden();
        $this->assertTrue(Hash::check('password', User::find($shared->id)->password));

        $this->actingAs($admin)
            ->put($this->siteUrl("/ar/admin/users/{$colleague->id}/password"), $password)
            ->assertSessionHas('success');
        $this->assertTrue(Hash::check('Taken-over-2026', User::find($colleague->id)->password));
    }

    /**
     * The pages know it too, without naming the other company.
     */
    public function test_pages_lock_the_account_of_a_shared_user_without_naming_the_other_company(): void
    {
        $own = $this->company('own');
        $foreign = $this->company('foreign');
        $admin = $this->companyAdmin($own);
        $shared = $this->userIn(UserRole::IT_ADMIN, $own, $foreign);
        $colleague = $this->userIn(UserRole::IT_ADMIN, $own);

        $edit = $this->actingAs($admin)
            ->get($this->siteUrl("/en/admin/users/{$shared->id}/edit"))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('user.can_manage_account', false)
                // The role shows as it is, even one the actor could not give.
                ->where('roleOptions', [['value' => UserRole::IT_ADMIN->value, 'label' => UserRole::IT_ADMIN->value]]));
        $this->assertStringNotContainsString('Foreign', $edit->getContent());

        $this->actingAs($admin)
            ->get($this->siteUrl("/en/admin/users/{$colleague->id}/edit"))
            ->assertInertia(fn (Assert $page) => $page->where('user.can_manage_account', true));

        $this->actingAs($admin)
            ->get($this->siteUrl('/en/admin/users'))
            ->assertInertia(fn (Assert $page) => $page->where('table.data', fn ($rows) => collect($rows)->firstWhere('id', $shared->id)['can_manage_account'] === false
                && collect($rows)->firstWhere('id', $shared->id)['can_manage'] === true
                && collect($rows)->firstWhere('id', $colleague->id)['can_manage_account'] === true));
    }

    /**
     * The activity log follows the same line: a Company Admin reads the entries about the people
     * of their companies, never about another company's.
     */
    public function test_company_admin_sees_activity_only_of_their_users(): void
    {
        $own = $this->company('own');
        $foreign = $this->company('foreign');
        $admin = $this->companyAdmin($own);

        $this->actingAs($this->superAdmin())
            ->post($this->siteUrl('/ar/admin/users'), $this->payload(['email' => 'colleague@example.com', 'companies' => [$own->id]]))
            ->assertSessionHasNoErrors();
        $this->actingAs($this->superAdmin())
            ->post($this->siteUrl('/ar/admin/users'), $this->payload(['email' => 'stranger@example.com', 'companies' => [$foreign->id]]))
            ->assertSessionHasNoErrors();

        $colleague = User::where('email', 'colleague@example.com')->firstOrFail();
        $stranger = User::where('email', 'stranger@example.com')->firstOrFail();

        $this->assertDatabaseHas('activity_log', ['subject_id' => $colleague->id, 'event' => 'companies-changed']);

        $this->actingAs($admin)
            ->get($this->siteUrl('/ar/admin/activity-log'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('table.data', fn ($rows) => collect($rows)->contains('subject_id', $colleague->id)
                && ! collect($rows)->contains('subject_id', $stranger->id)));
    }

    /**
     * Companies show by name, and only those the viewer reaches: a change that touched only others
     * is not in their log at all.
     */
    public function test_activity_log_names_only_companies_the_viewer_reaches(): void
    {
        $own = $this->company('own');
        $foreign = $this->company('foreign');
        $admin = $this->companyAdmin($own);
        $user = $this->userIn(UserRole::IT_ADMIN, $own);

        $this->actingAs($this->superAdmin());
        $user->syncCompanies([$own->id, $foreign->id]);
        $hidden = Activity::query()->where('event', 'companies-changed')->latest('id')->value('id');
        $user->syncCompanies([$foreign->id]);
        $user->syncCompanies([$own->id, $foreign->id]);

        $entries = fn ($rows) => collect($rows)->where('event', 'companies-changed')->values();

        $page = $this->actingAs($admin)
            ->get($this->siteUrl('/en/admin/activity-log'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('table.data', fn ($rows) => $entries($rows)->pluck('changes')->all() === [
                [['key' => 'companies', 'old' => null, 'new' => 'Own']],
                [['key' => 'companies', 'old' => 'Own', 'new' => null]],
            ] && ! collect($rows)->contains('id', $hidden)));
        $this->assertStringNotContainsString('Foreign', $page->getContent());

        $this->actingAs($this->superAdmin())
            ->get($this->siteUrl('/en/admin/activity-log'))
            ->assertInertia(fn (Assert $page) => $page->where('table.data', fn ($rows) => $entries($rows)->count() === 3
                && $entries($rows)[2]['changes'] === [['key' => 'companies', 'old' => 'Own', 'new' => 'Own, Foreign']]));
    }

    public function test_non_super_admin_role_requires_a_company(): void
    {
        foreach ([UserRole::COMPANY_ADMIN, UserRole::IT_ADMIN, UserRole::EMPLOYEE] as $i => $role) {
            $this->actingAs($this->superAdmin())
                ->post($this->siteUrl('/ar/admin/users'), $this->payload([
                    'email' => "nocompany{$i}@example.com",
                    'role' => $role->value,
                    'companies' => [],
                ]))
                ->assertSessionHasErrors('companies');

            $this->assertDatabaseMissing('users', ['email' => "nocompany{$i}@example.com"]);
        }
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_replace([
            'name' => 'New Person',
            'email' => 'new@example.com',
            'password' => 'Strong-pass-2026',
            'status' => UserStatus::ACTIVE->value,
            'locale' => 'ar',
            'role' => UserRole::IT_ADMIN->value,
            'companies' => [],
        ], $overrides);
    }

    /**
     * The same fields without the password: it is changed on its own page.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function edit(array $overrides = []): array
    {
        return array_diff_key($this->payload($overrides), ['password' => true]);
    }

    private function company(string $slug): Company
    {
        $company = new Company(['slug' => $slug]);
        $company->translateOrNew('en')->fill(['name' => ucfirst($slug)]);
        $company->translateOrNew('ar')->fill(['name' => $slug]);
        $company->save();

        return $company;
    }

    private function companyAdmin(Company ...$companies): User
    {
        return $this->userIn(UserRole::COMPANY_ADMIN, ...$companies);
    }

    private function userIn(UserRole $role, Company ...$companies): User
    {
        $user = User::factory()->create();
        $user->assignRole($role->value);
        $user->companies()->attach(array_map(fn (Company $company) => $company->id, $companies));

        return $user;
    }

    private function superAdmin(): User
    {
        return User::where('email', config('admin.email'))->firstOrFail();
    }
}
