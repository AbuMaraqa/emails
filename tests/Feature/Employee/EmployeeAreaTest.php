<?php

namespace Tests\Feature\Employee;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Company\Entities\Company;
use Modules\Core\Entities\User;
use Modules\Core\Enums\UserRole;
use Modules\Core\Enums\UserStatus;
use Spatie\Activitylog\Models\Activity;
use Tests\Concerns\MakesEmployees;
use Tests\DatabaseTestCase;

/**
 * An admin invites an employee by e-mail; the employee sets a password from the link and signs in
 * to their own area at /me, which only ever shows their own record and never takes an id.
 */
class EmployeeAreaTest extends DatabaseTestCase
{
    use MakesEmployees;

    public function test_inviting_creates_employee_user_and_sends_link(): void
    {
        Notification::fake();

        $company = $this->makeCompany('Mazaya');
        $admin = $this->companyAdmin($company);
        $employee = $this->makeEmployee($company, 'Shadi', 'Maraqa');

        $this->actingAs($admin)
            ->post($this->siteUrl("/ar/admin/employees/{$employee->id}/invite"), ['email' => '  Shadi@Mazaya.PS '])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $user = User::query()->where('email', 'shadi@mazaya.ps')->firstOrFail();
        $this->assertSame($user->id, $employee->fresh()->user_id);
        $this->assertTrue($user->hasRole(UserRole::EMPLOYEE->value));
        $this->assertFalse($user->isStaff());
        $this->assertSame(UserStatus::ACTIVE, $user->status);
        $this->assertSame([$company->id], $user->companyIds());
        Notification::assertSentTo($user, ResetPassword::class);

        $this->assertTrue(Activity::query()
            ->where('event', 'invited')
            ->where('subject_type', $user->getMorphClass())
            ->where('subject_id', $user->id)
            ->where('causer_id', $admin->id)
            ->exists());

        // Inviting again sends a new link to the same account.
        $this->actingAs($admin)
            ->post($this->siteUrl("/ar/admin/employees/{$employee->id}/invite"), ['email' => 'shadi@mazaya.ps'])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, User::query()->where('email', 'shadi@mazaya.ps')->count());
        Notification::assertSentToTimes($user, ResetPassword::class, 2);

        // An e-mail that belongs to a staff account is refused, and nothing is linked.
        $other = $this->makeEmployee($company, 'Rami');
        $this->actingAs($admin)
            ->post($this->siteUrl("/ar/admin/employees/{$other->id}/invite"), ['email' => $admin->email])
            ->assertSessionHasErrors('email');
        $this->assertNull($other->fresh()->user_id);
        $this->assertFalse($admin->fresh()->hasRole(UserRole::EMPLOYEE->value));

        // So is one already linked to another employee.
        $this->actingAs($admin)
            ->post($this->siteUrl("/ar/admin/employees/{$other->id}/invite"), ['email' => 'shadi@mazaya.ps'])
            ->assertSessionHasErrors('email');
        $this->assertNull($other->fresh()->user_id);

        // An employee account that is not linked yet is reused.
        $loose = User::factory()->create(['email' => 'rami@mazaya.ps']);
        $loose->assignRole(UserRole::EMPLOYEE->value);
        $this->actingAs($admin)
            ->post($this->siteUrl("/ar/admin/employees/{$other->id}/invite"), ['email' => 'rami@mazaya.ps'])
            ->assertSessionHasNoErrors();
        $this->assertSame($loose->id, $other->fresh()->user_id);

        // Someone who may not update employees invites nobody.
        $itAdmin = User::factory()->create();
        $itAdmin->assignRole(UserRole::IT_ADMIN->value);
        $itAdmin->companies()->attach($company->id);
        $third = $this->makeEmployee($company, 'Lina');
        $this->actingAs($itAdmin)
            ->post($this->siteUrl("/ar/admin/employees/{$third->id}/invite"), ['email' => 'lina@mazaya.ps'])
            ->assertForbidden();
    }

    /**
     * An account of another company is never pulled into this one by its e-mail, nor switched on
     * again, and the answer does not say where it belongs.
     */
    public function test_inviting_never_takes_an_account_of_another_company(): void
    {
        Notification::fake();

        $own = $this->makeCompany('Own');
        $foreign = $this->makeCompany('Foreign');
        $admin = $this->companyAdmin($own);
        $employee = $this->makeEmployee($own, 'Shadi');

        $disabled = $this->employeeAccount('disabled@foreign.ps', $foreign);
        $disabled->update(['status' => UserStatus::INACTIVE]);
        $active = $this->employeeAccount('active@foreign.ps', $foreign);
        $shared = $this->employeeAccount('shared@foreign.ps', $own, $foreign);
        $staff = $this->companyAdmin($foreign);

        foreach ([$disabled, $active, $shared, $staff] as $user) {
            $companies = $user->companyIds();
            $status = $user->status;

            $this->actingAs($admin)
                ->post($this->siteUrl("/ar/admin/employees/{$employee->id}/invite"), ['email' => $user->email])
                ->assertSessionHasErrors(['email' => __('This e-mail cannot be used for this employee. Use another one.')]);

            $fresh = User::query()->findOrFail($user->id);
            $this->assertSame($status, $fresh->status);
            $this->assertSame($companies, $fresh->companyIds());
            $this->assertNull($employee->fresh()->user_id);
        }

        Notification::assertNothingSent();
    }

    public function test_inviting_never_switches_a_disabled_account_on(): void
    {
        Notification::fake();

        $company = $this->makeCompany('Mazaya');
        $admin = $this->companyAdmin($company);
        $employee = $this->makeEmployee($company, 'Shadi');
        $disabled = $this->employeeAccount('shadi@mazaya.ps', $company);
        $disabled->update(['status' => UserStatus::INACTIVE]);

        $invite = fn () => $this->actingAs($admin)->post($this->siteUrl("/ar/admin/employees/{$employee->id}/invite"), ['email' => 'shadi@mazaya.ps']);

        $invite()->assertSessionHasErrors(['email' => __('This account is inactive. Activate it from the Users page, then send the invitation.')]);
        $this->assertSame(UserStatus::INACTIVE, $disabled->fresh()->status);
        $this->assertNull($employee->fresh()->user_id);

        // Nor when it is already this employee's account.
        $employee->forceFill(['user_id' => $disabled->id])->save();
        $invite()->assertSessionHasErrors('email');
        $this->assertSame(UserStatus::INACTIVE, $disabled->fresh()->status);

        // An account with no Employee role is not turned into one.
        $noRole = User::factory()->create(['email' => 'norole@mazaya.ps']);
        $noRole->companies()->attach($company->id);
        $other = $this->makeEmployee($company, 'Rami');
        $this->actingAs($admin)
            ->post($this->siteUrl("/ar/admin/employees/{$other->id}/invite"), ['email' => 'norole@mazaya.ps'])
            ->assertSessionHasErrors('email');
        $this->assertSame([], $noRole->fresh()->getRoleNames()->all());

        Notification::assertNothingSent();
    }

    public function test_employee_lands_on_me_after_login(): void
    {
        $company = $this->makeCompany('Mazaya');
        [$employee, $user] = $this->linkedEmployee($company, 'Shadi');

        $this->post($this->siteUrl('/login'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect('/ar/me');

        $this->get($this->siteUrl('/ar/me'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Employee/Me/Index'));

        // An employee account with no employee behind it keeps the 403 page (with its sign-out button).
        $this->post($this->siteUrl('/logout'));
        $loose = User::factory()->create();
        $loose->assignRole(UserRole::EMPLOYEE->value);

        $this->post($this->siteUrl('/login'), ['email' => $loose->email, 'password' => 'password'])
            ->assertRedirect('/ar/admin');
        $this->get($this->siteUrl('/ar/admin'))->assertForbidden();
    }

    public function test_me_shows_only_own_profile(): void
    {
        $company = $this->makeCompany('Mazaya');
        $department = $this->makeDepartment($company, 'Sales');
        [$shadi, $shadiUser] = $this->linkedEmployee($company, 'Shadi', ['department_id' => $department->id, 'mobile_phone' => '+970 599 000 001']);
        [$rami] = $this->linkedEmployee($company, 'Rami', ['mobile_phone' => '+970 599 000 002']);

        $this->actingAs($shadiUser)
            ->get($this->siteUrl('/en/me'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Employee/Me/Index')
                ->where('employee.name', 'Shadi Test')
                ->where('employee.department', 'Sales')
                ->where('employee.company', 'Mazaya')
                ->where('employee.mobile_phone', '+970 599 000 001')
                ->missing('employee.id')
                ->missing('employee.user_id'));

        // No id is ever read from the URL: guessing one finds no page.
        $this->actingAs($shadiUser)->get($this->siteUrl("/en/me/{$rami->id}"))->assertNotFound();
        $this->actingAs($shadiUser)->get($this->siteUrl("/en/me?employee={$rami->id}"))
            ->assertInertia(fn (Assert $page) => $page->where('employee.name', 'Shadi Test'));
    }

    public function test_employee_still_gets_403_on_admin(): void
    {
        $company = $this->makeCompany('Mazaya');
        [$employee, $user] = $this->linkedEmployee($company, 'Shadi');

        $this->actingAs($user)->get($this->siteUrl('/ar/admin'))->assertForbidden();
        $this->actingAs($user)->get($this->siteUrl('/ar/admin/employees'))->assertForbidden();
        $this->actingAs($user)->get($this->siteUrl("/ar/admin/employees/{$employee->id}/edit"))->assertForbidden();
        $this->actingAs($user)->post($this->siteUrl("/ar/admin/employees/{$employee->id}/invite"), ['email' => 'x@mazaya.ps'])->assertForbidden();
    }

    public function test_staff_without_employee_record_gets_403_on_me(): void
    {
        $company = $this->makeCompany('Mazaya');

        $this->actingAs($this->companyAdmin($company))->get($this->siteUrl('/ar/me'))->assertForbidden();
        $this->actingAs($this->superAdmin())->get($this->siteUrl('/ar/me'))->assertForbidden();

        $loose = User::factory()->create();
        $loose->assignRole(UserRole::EMPLOYEE->value);
        $this->actingAs($loose)->get($this->siteUrl('/ar/me'))->assertForbidden();

        $this->post($this->siteUrl('/logout'));
        $this->get($this->siteUrl('/ar/me'))->assertRedirect(route('login'));
    }

    public function test_inviting_employee_of_other_company_is_404(): void
    {
        Notification::fake();

        $own = $this->makeCompany('Own');
        $foreign = $this->makeCompany('Foreign');
        $foreignEmployee = $this->makeEmployee($foreign, 'Stranger');
        $admin = $this->companyAdmin($own);

        $this->actingAs($admin)
            ->post($this->siteUrl("/ar/admin/employees/{$foreignEmployee->id}/invite"), ['email' => 'stranger@foreign.ps'])
            ->assertNotFound();

        $this->assertNull($foreignEmployee->fresh()->user_id);
        $this->assertFalse(User::query()->where('email', 'stranger@foreign.ps')->exists());
        Notification::assertNothingSent();
    }

    private function employeeAccount(string $email, Company ...$companies): User
    {
        $user = User::factory()->create(['email' => $email]);
        $user->assignRole(UserRole::EMPLOYEE->value);
        $user->companies()->attach(array_map(fn (Company $company) => $company->id, $companies));

        return $user;
    }
}
