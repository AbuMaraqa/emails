<?php

namespace Tests\Feature\Company;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Company\Entities\Company;
use Modules\Company\Enums\CompanyStatus;
use Modules\Core\Entities\User;
use Modules\Core\Enums\UserStatus;
use Modules\Core\Support\CurrentCompany;
use Modules\Employee\Entities\Employee;
use Modules\Employee\Enums\EmployeeStatus;
use Tests\Concerns\MakesEmployees;
use Tests\DatabaseTestCase;

/**
 * A company that is not active (deactivated or archived) is out of reach for everyone but a Super
 * Admin. Nothing is deleted and nobody's status changes: active again, it opens as it was.
 */
class SuspendedCompanyTest extends DatabaseTestCase
{
    use MakesEmployees;

    public function test_staff_of_a_suspended_company_are_blocked_until_it_is_active_again(): void
    {
        $company = $this->makeCompany('Mazaya');
        $admin = $this->companyAdmin($company);
        $employee = $this->makeEmployee($company, 'Shadi');

        foreach ([CompanyStatus::INACTIVE, CompanyStatus::ARCHIVED] as $status) {
            $this->changeStatus($company, $status);

            foreach (['/ar/admin', '/ar/admin/employees', '/ar/admin/employees/add', '/ar/admin/profile'] as $path) {
                $this->assertSuspended($this->as($admin)->get($this->siteUrl($path)));
            }
            // Its records are as if they did not exist.
            $this->as($admin)->get($this->siteUrl("/ar/admin/employees/{$employee->id}/edit"))->assertNotFound();
            $this->as($admin)->delete($this->siteUrl("/ar/admin/employees/{$employee->id}"))->assertNotFound();

            // Signing in still works and leads to the same page, not round in circles.
            $this->post($this->siteUrl('/logout'));
            $this->post($this->siteUrl('/login'), ['email' => $admin->email, 'password' => 'password'])->assertRedirect('/ar/admin');
            $this->assertSuspended($this->get($this->siteUrl('/ar/admin')));

            $this->assertNotSoftDeleted($employee);
            $this->assertSame(EmployeeStatus::ACTIVE, Employee::withoutCompanyScope()->findOrFail($employee->id)->status);
            $this->assertSame(UserStatus::ACTIVE, $admin->fresh()->status);
            $this->assertSame([$company->id], $admin->fresh()->companyIds());

            $this->changeStatus($company, CompanyStatus::ACTIVE);
            $this->as($admin)->get($this->siteUrl("/ar/admin/employees/{$employee->id}/edit"))->assertOk();
        }
    }

    public function test_someone_with_another_active_company_works_there_only(): void
    {
        $suspended = $this->makeCompany('Suspended');
        $active = $this->makeCompany('Active');
        $admin = $this->companyAdmin($suspended, $active);
        $theirs = $this->makeEmployee($suspended, 'Theirs');
        $mine = $this->makeEmployee($active, 'Mine');

        $this->as($admin)
            ->withSession([CurrentCompany::SESSION_KEY => $suspended->id])
            ->get($this->siteUrl("/ar/admin/employees/{$theirs->id}/edit"))
            ->assertOk();

        $this->changeStatus($suspended, CompanyStatus::INACTIVE);

        // The session still held it: they fall back to the active one.
        $this->as($admin)
            ->withSession([CurrentCompany::SESSION_KEY => $suspended->id])
            ->get($this->siteUrl('/en/admin/employees'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('currentCompany.id', $active->id)
                ->where('companies', [['id' => $active->id, 'name' => 'Active']])
                ->where('table.data', fn ($rows) => collect($rows)->pluck('id')->all() === [$mine->id]));
        $this->assertSame($active->id, session(CurrentCompany::SESSION_KEY));

        $this->as($admin)->get($this->siteUrl("/ar/admin/employees/{$theirs->id}/edit"))->assertNotFound();
        $this->as($admin)->get($this->siteUrl("/ar/admin/companies/{$suspended->id}/edit"))->assertNotFound();
        $this->as($admin)->put($this->siteUrl('/ar/admin/current-company'), ['company_id' => $suspended->id])->assertForbidden();
        $this->assertSame($active->id, session(CurrentCompany::SESSION_KEY));
    }

    public function test_employee_of_a_suspended_company_cannot_open_or_change_me(): void
    {
        $company = $this->makeCompany('Mazaya');
        $company->update(['profile_approval_required' => false]);
        [$employee, $user] = $this->linkedEmployee($company, 'Shadi', ['extension' => '100']);
        $this->changeStatus($company, CompanyStatus::ARCHIVED);

        $this->assertSuspended($this->as($user)->get($this->siteUrl('/ar/me')));
        $this->assertSuspended($this->as($user)->put($this->siteUrl('/ar/me'), ['extension' => '999']));
        $this->assertSame('100', $employee->fresh()->extension);

        // Signing in leads to the page that says why.
        $this->post($this->siteUrl('/logout'));
        $this->post($this->siteUrl('/login'), ['email' => $user->email, 'password' => 'password'])->assertRedirect('/ar/me');

        $this->changeStatus($company, CompanyStatus::ACTIVE);
        $this->as($user)->get($this->siteUrl('/ar/me'))->assertOk();
    }

    public function test_employee_of_a_suspended_company_is_not_invited(): void
    {
        Notification::fake();

        $company = $this->makeCompany('Mazaya');
        $employee = $this->makeEmployee($company, 'Shadi');
        $this->changeStatus($company, CompanyStatus::INACTIVE);

        $this->as($this->superAdmin())
            ->post($this->siteUrl("/ar/admin/employees/{$employee->id}/invite"), ['email' => 'shadi@mazaya.ps'])
            ->assertSessionHasErrors(['email' => __('The company of this employee is suspended. Activate it first.')]);

        $this->assertFalse(User::query()->where('email', 'shadi@mazaya.ps')->exists());
        Notification::assertNothingSent();
    }

    public function test_super_admin_still_works_with_a_suspended_company(): void
    {
        $company = $this->makeCompany('Mazaya');
        $employee = $this->makeEmployee($company, 'Shadi');
        $this->changeStatus($company, CompanyStatus::INACTIVE);
        $superAdmin = $this->superAdmin();

        $this->as($superAdmin)->put($this->siteUrl('/ar/admin/current-company'), ['company_id' => $company->id])->assertSessionHasNoErrors();
        $this->as($superAdmin)
            ->get($this->siteUrl('/en/admin/employees'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('currentCompany.id', $company->id)
                ->where('table.data.0.id', $employee->id));
        $this->as($superAdmin)->get($this->siteUrl("/ar/admin/companies/{$company->id}/edit"))->assertOk();

        $this->changeStatus($company, CompanyStatus::ACTIVE);
        $this->assertSame(CompanyStatus::ACTIVE, Company::withoutGlobalScopes()->findOrFail($company->id)->status);
    }

    /**
     * Suspending B must not hand its people to A's admin: every membership counts.
     */
    public function test_a_shared_account_stays_locked_while_the_other_company_is_suspended(): void
    {
        $own = $this->makeCompany('Own');
        $other = $this->makeCompany('Other');
        $admin = $this->companyAdmin($own);
        $shared = $this->companyAdmin($own, $other);
        // An admin of both, too: the suspended one is out of their reach now.
        $both = $this->companyAdmin($own, $other);
        $this->changeStatus($other, CompanyStatus::INACTIVE);

        foreach ([$admin, $both] as $actor) {
            $this->as($actor)
                ->put($this->siteUrl("/ar/admin/users/{$shared->id}/password"), ['password' => 'Taken-over-2026', 'password_confirmation' => 'Taken-over-2026'])
                ->assertForbidden();
            $this->as($actor)
                ->put($this->siteUrl("/ar/admin/users/{$shared->id}"), ['email' => 'attacker@example.com', 'companies' => [$own->id]])
                ->assertSessionHasErrors('email');
            $this->as($actor)->delete($this->siteUrl("/ar/admin/users/{$shared->id}"))->assertSessionHas('error');
        }

        $this->assertTrue(Hash::check('password', $shared->fresh()->password));
        $this->assertSame($shared->email, $shared->fresh()->email);

        // Removing them from $own keeps the suspended membership.
        $this->as($admin)->put($this->siteUrl("/ar/admin/users/{$shared->id}"), ['companies' => []])->assertSessionHasNoErrors();
        $this->assertSame([$other->id], $shared->fresh()->companyIds());
    }

    public function test_suspending_ends_the_sessions_of_people_with_no_other_active_company(): void
    {
        $company = $this->makeCompany('Mazaya');
        $active = $this->makeCompany('Active');
        $suspended = $this->makeCompany('Suspended');
        $this->changeStatus($suspended, CompanyStatus::INACTIVE);

        $only = $this->companyAdmin($company);
        $withSuspended = $this->companyAdmin($company, $suspended);
        [, $employeeUser] = $this->linkedEmployee($company, 'Shadi');
        $withActive = $this->companyAdmin($company, $active);
        $elsewhere = $this->companyAdmin($active);

        foreach ([$only, $withSuspended, $employeeUser, $withActive, $elsewhere] as $user) {
            $this->openSession($user);
        }

        // Renaming or activating ends nothing.
        $company->update(['phone' => '+970 2 123 4567']);
        $this->assertSame(5, DB::table('sessions')->count());

        $this->changeStatus($company, CompanyStatus::ARCHIVED);

        $this->assertEqualsCanonicalizing([$withActive->id, $elsewhere->id], DB::table('sessions')->pluck('user_id')->all());
        $this->assertSame('old-remember-token', $withActive->fresh()->remember_token);
        $this->assertNotSame('old-remember-token', $only->fresh()->remember_token);
    }

    /**
     * Acts as the account read again, as every real request does.
     */
    private function as(User $user): static
    {
        return $this->actingAs(User::query()->findOrFail($user->id));
    }

    private function changeStatus(Company $company, CompanyStatus $status): void
    {
        $this->as($this->superAdmin())
            ->put($this->siteUrl("/ar/admin/companies/{$company->id}/status"), ['status' => $status->value])
            ->assertSessionHasNoErrors();
    }

    private function assertSuspended(TestResponse $response): void
    {
        $response->assertForbidden()->assertInertia(fn (Assert $page) => $page
            ->component('Errors/Error')
            ->where('status', 403)
            ->where('message', 'شركتك موقوفة حاليًا، فلا يمكن فتح صفحاتها. تواصل مع إدارة المنصة.'));
    }

    private function openSession(User $user): void
    {
        $user->forceFill(['remember_token' => 'old-remember-token'])->saveQuietly();

        DB::table('sessions')->insert([
            'id' => Str::random(40),
            'user_id' => $user->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Test',
            'payload' => base64_encode(serialize([])),
            'last_activity' => now()->getTimestamp(),
        ]);
    }
}
