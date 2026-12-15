<?php

namespace Tests\Feature\Employee;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Company\Entities\Company;
use Modules\Core\Entities\User;
use Modules\Core\Enums\UserRole;
use Modules\Core\Enums\UserStatus;
use Modules\Employee\Entities\Employee;
use Modules\Employee\Enums\EmployeeStatus;
use Modules\Employee\Notifications\EmployeeInvitation;
use Modules\Employee\Services\EmployeeCsvService;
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
        Notification::assertSentTo($user, EmployeeInvitation::class);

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
        Notification::assertSentToTimes($user, EmployeeInvitation::class, 2);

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

    /**
     * One sign-in, one employee: the database says so too, a deleted employee's link included.
     */
    public function test_a_sign_in_belongs_to_one_employee_only(): void
    {
        Notification::fake();

        $company = $this->makeCompany('Mazaya');
        $admin = $this->companyAdmin($company);
        [$deleted, $user] = $this->linkedEmployee($company, 'Deleted');
        $deleted->delete();
        $employee = $this->makeEmployee($company, 'Shadi');

        $this->actingAs($admin)
            ->post($this->siteUrl("/ar/admin/employees/{$employee->id}/invite"), ['email' => $user->email])
            ->assertSessionHasErrors(['email' => __('This e-mail belongs to a deleted employee. Restore them from the employees list, or use another e-mail.')]);
        $this->assertNull($employee->fresh()->user_id);

        // Another request links the account between the check and the save: a message, not a 500.
        $other = $this->makeEmployee($company, 'Other');
        $loose = $this->employeeAccount('loose@mazaya.ps', $company);
        Employee::updating(fn () => DB::table($other->getTable())->where('id', $other->id)->update(['user_id' => $loose->id]));

        $this->actingAs($admin)
            ->post($this->siteUrl("/ar/admin/employees/{$employee->id}/invite"), ['email' => 'loose@mazaya.ps'])
            ->assertSessionHasErrors(['email' => __('This e-mail is already used by another employee.')]);
        $this->assertNull($employee->fresh()->user_id);
        Notification::assertNothingSent();

        $this->expectException(UniqueConstraintViolationException::class);
        DB::table($other->getTable())->whereIn('id', [$other->id, $employee->id])->update(['user_id' => $loose->id]);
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

    public function test_employee_who_is_not_active_cannot_open_or_change_me(): void
    {
        $company = $this->makeCompany('Mazaya');
        $company->update(['profile_approval_required' => false]);
        [$employee, $user] = $this->linkedEmployee($company, 'Shadi', ['extension' => '100']);

        foreach ([EmployeeStatus::INACTIVE, EmployeeStatus::LEFT] as $status) {
            $employee->update(['status' => $status]);

            $this->actingAs($user->fresh())
                ->get($this->siteUrl('/ar/me'))
                ->assertForbidden()
                ->assertInertia(fn (Assert $page) => $page->component('Errors/Error')->where('status', 403));
            $this->actingAs($user->fresh())
                ->put($this->siteUrl('/ar/me'), ['extension' => '999'])
                ->assertForbidden();
        }

        $this->assertSame('100', $employee->fresh()->extension);

        $employee->update(['status' => EmployeeStatus::ACTIVE]);
        $this->actingAs($user->fresh())->get($this->siteUrl('/ar/me'))->assertOk();
    }

    public function test_employee_who_is_not_active_is_not_invited(): void
    {
        Notification::fake();

        $company = $this->makeCompany('Mazaya');
        $employee = $this->makeEmployee($company, 'Shadi', 'Test', ['status' => EmployeeStatus::LEFT]);

        $this->actingAs($this->companyAdmin($company))
            ->post($this->siteUrl("/ar/admin/employees/{$employee->id}/invite"), ['email' => 'shadi@mazaya.ps'])
            ->assertSessionHasErrors('email');

        $this->assertNull($employee->fresh()->user_id);
        $this->assertFalse(User::query()->where('email', 'shadi@mazaya.ps')->exists());
        Notification::assertNothingSent();
    }

    /**
     * However an employee stops being active (form, bulk action, import, deletion), their sign-in
     * is signed out everywhere.
     */
    public function test_employee_who_leaves_is_signed_out_everywhere(): void
    {
        $company = $this->makeCompany('Mazaya');
        $admin = $this->companyAdmin($company);

        $ways = [
            'edit' => fn (Employee $employee) => $this->actingAs($admin)->put($this->siteUrl("/ar/admin/employees/{$employee->id}"), [
                'translations' => ['ar' => ['first_name' => 'Edit', 'last_name' => 'Test'], 'en' => ['first_name' => 'Edit', 'last_name' => 'Test']],
                'status' => EmployeeStatus::LEFT->value,
            ]),
            'bulk' => fn (Employee $employee) => $this->actingAs($admin)->post($this->siteUrl('/ar/admin/employees/bulk'), ['action' => 'deactivate', 'ids' => [$employee->id], 'company_id' => $company->id]),
            'bulk delete' => fn (Employee $employee) => $this->actingAs($admin)->post($this->siteUrl('/ar/admin/employees/bulk'), ['action' => 'delete', 'ids' => [$employee->id], 'company_id' => $company->id]),
            'import' => fn (Employee $employee) => $this->actingAs($admin)->post($this->siteUrl('/ar/admin/employees/import'), [
                'company_id' => $company->id,
                'file' => UploadedFile::fake()->createWithContent('employees.csv', implode(',', EmployeeCsvService::COLUMNS)."\n{$employee->employee_number},أ,ب,A,B,,,,,,,left\n"),
            ]),
            'delete' => fn (Employee $employee) => $this->actingAs($admin)->delete($this->siteUrl("/ar/admin/employees/{$employee->id}")),
        ];

        [, $staying] = $this->linkedEmployee($company, 'Staying');
        $this->openSession($staying);

        foreach (array_keys($ways) as $i => $way) {
            [$employee, $user] = $this->linkedEmployee($company, 'Leaving', ['employee_number' => "E-{$i}"]);
            $user->forceFill(['remember_token' => 'old-remember-token'])->saveQuietly();
            $this->openSession($user);

            $ways[$way]($employee)->assertSessionHasNoErrors();

            $this->assertFalse(Employee::withoutCompanyScope()->whereKey($employee->id)->where('status', EmployeeStatus::ACTIVE)->exists(), "{$way}: the employee must have left.");
            $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
            $this->assertNotSame('old-remember-token', $user->fresh()->remember_token, "{$way} must end the remember-me cookie.");
        }

        $this->assertDatabaseHas('sessions', ['user_id' => $staying->id]);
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
     * A row in the database session table, as a signed-in browser leaves it.
     */
    private function openSession(User $user): void
    {
        DB::table('sessions')->insert([
            'id' => Str::random(40),
            'user_id' => $user->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Test',
            'payload' => base64_encode(serialize([])),
            'last_activity' => now()->getTimestamp(),
        ]);
    }

    private function employeeAccount(string $email, Company ...$companies): User
    {
        $user = User::factory()->create(['email' => $email]);
        $user->assignRole(UserRole::EMPLOYEE->value);
        $user->companies()->attach(array_map(fn (Company $company) => $company->id, $companies));

        return $user;
    }
}
