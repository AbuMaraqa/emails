<?php

namespace Tests\Feature\Company;

use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Modules\Company\Entities\Company;
use Modules\Core\Entities\User;
use Modules\Core\Support\CurrentCompany;
use Modules\Employee\Entities\Department;
use Modules\Employee\Entities\Employee;
use Modules\Employee\Enums\EmployeeStatus;
use Modules\Employee\Services\EmployeeCsvService;
use Modules\Mail\Entities\Account;
use Modules\Mail\Enums\AccountStatus;
use Modules\Mail\Enums\AccountType;
use Tests\Concerns\MakesEmployees;
use Tests\DatabaseTestCase;

/**
 * The current company lives in the session, which every tab shares: a page opened for company A may
 * be sent after another tab switched to B. What writes into "the current company" carries the
 * company its page was opened for, and is refused when that is no longer the current one.
 */
class StaleCompanyPageTest extends DatabaseTestCase
{
    use MakesEmployees;

    public function test_import_from_a_stale_page_changes_nothing(): void
    {
        [$opened, $current, $admin] = $this->twoCompanies();
        $existing = $this->makeEmployee($current, 'Existing', 'Person', ['employee_number' => 'E-001']);

        foreach ([['company_id' => $opened->id], ['company_id' => ''], []] as $sent) {
            $this->assertRefused($this->send($admin, $current, '/ar/admin/employees/import', ['file' => $this->csv(), ...$sent]));
        }

        $this->assertSame('Existing Person', $existing->fresh()->fullName('en'));
        $this->assertSame(1, Employee::withoutCompanyScope()->count());

        // From a page opened for the current company the same file goes in.
        $this->send($admin, $current, '/ar/admin/employees/import', ['file' => $this->csv(), 'company_id' => $current->id])
            ->assertSessionHasNoErrors();
        $this->assertSame(2, Employee::withoutCompanyScope()->where('company_id', $current->id)->count());
    }

    public function test_adding_from_a_stale_page_is_refused(): void
    {
        [$opened, $current, $admin] = $this->twoCompanies();
        $domain = $this->makeDomain($current, 'current.ps');
        $names = ['ar' => ['first_name' => 'أ', 'last_name' => 'ب'], 'en' => ['first_name' => 'A', 'last_name' => 'B']];

        $forms = [
            '/ar/admin/departments' => ['translations' => ['ar' => ['name' => 'المبيعات'], 'en' => ['name' => 'Sales']], 'status' => 1],
            '/ar/admin/employees' => ['translations' => $names, 'status' => EmployeeStatus::ACTIVE->value],
            '/ar/admin/accounts' => ['local_part' => 'info', 'domain_id' => $domain->id, 'type' => AccountType::SHARED->value, 'status' => AccountStatus::ACTIVE->value],
        ];

        foreach ($forms as $path => $data) {
            $this->assertRefused($this->send($admin, $current, $path, [...$data, 'company_id' => $opened->id]));
            $this->assertRefused($this->send($admin, $current, $path, $data));
        }

        $this->assertSame([0, 0, 0], [Department::withoutCompanyScope()->count(), Employee::withoutCompanyScope()->count(), Account::withoutCompanyScope()->count()]);

        foreach ($forms as $path => $data) {
            $this->send($admin, $current, $path, [...$data, 'company_id' => $current->id])->assertSessionHasNoErrors();
        }

        $this->assertSame($current->id, Department::withoutCompanyScope()->value('company_id'));
        $this->assertSame($current->id, Employee::withoutCompanyScope()->value('company_id'));
        $this->assertSame($current->id, Account::withoutCompanyScope()->value('company_id'));
    }

    public function test_bulk_action_from_a_stale_page_is_refused(): void
    {
        [$opened, $current, $admin] = $this->twoCompanies();
        $employee = $this->makeEmployee($current, 'Shadi');
        $data = ['action' => 'deactivate', 'ids' => [$employee->id]];

        $this->assertRefused($this->send($admin, $current, '/ar/admin/employees/bulk', [...$data, 'company_id' => $opened->id]));
        $this->assertRefused($this->send($admin, $current, '/ar/admin/employees/bulk', $data));
        $this->assertSame(EmployeeStatus::ACTIVE, $employee->fresh()->status);

        // "All companies" is a choice too: a list opened there works there, and only there.
        $superAdmin = $this->superAdmin();
        $this->assertRefused($this->send($superAdmin, $current, '/ar/admin/employees/bulk', [...$data, 'company_id' => null]));
        $this->assertRefused($this->send($superAdmin, null, '/ar/admin/employees/bulk', [...$data, 'company_id' => $current->id]));
        $this->assertRefused($this->send($superAdmin, null, '/ar/admin/employees/bulk', $data));
        $this->assertSame(EmployeeStatus::ACTIVE, $employee->fresh()->status);

        $this->send($superAdmin, null, '/ar/admin/employees/bulk', [...$data, 'company_id' => null])->assertSessionHasNoErrors();
        $this->assertSame(EmployeeStatus::INACTIVE, $employee->fresh()->status);
    }

    /**
     * @return array{0: Company, 1: Company, 2: User} the page's company, the session's, their admin
     */
    private function twoCompanies(): array
    {
        $opened = $this->makeCompany('Opened');
        $current = $this->makeCompany('Current');

        return [$opened, $current, $this->companyAdmin($opened, $current)];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function send(User $user, ?Company $current, string $path, array $data): TestResponse
    {
        return $this->actingAs($user)
            ->withSession([CurrentCompany::SESSION_KEY => $current?->id])
            ->post($this->siteUrl($path), $data);
    }

    private function assertRefused(TestResponse $response): void
    {
        $response->assertSessionHasErrors(['company' => __('The current company changed since you opened this page. Reload the page and try again.')]);
    }

    private function csv(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('employees.csv', implode(',', EmployeeCsvService::COLUMNS)."\nE-001,أ,ب,A,B,,,,,,,\nE-002,ج,د,C,D,,,,,,,\n");
    }
}
