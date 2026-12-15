<?php

namespace Tests\Feature\Employee;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Company\Entities\Company;
use Modules\Core\Entities\User;
use Modules\Core\Enums\UserRole;
use Modules\Core\Enums\UserStatus;
use Modules\Employee\Entities\Employee;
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

    /**
     * An employee with a sign-in of their own (password "password").
     *
     * @return array{0: Employee, 1: User}
     */
    private function linkedEmployee(Company $company, string $firstName, array $attributes = []): array
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::EMPLOYEE->value);
        $user->companies()->attach($company->id);

        $employee = $this->makeEmployee($company, $firstName, 'Test', ['user_id' => $user->id, ...$attributes]);

        return [$employee, $user];
    }
}
