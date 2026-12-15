<?php

namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Core\Support\CurrentCompany;
use Modules\Employee\Enums\EmployeeStatus;
use Modules\Employee\Services\EmployeeCsvService;
use Modules\Mail\Entities\Account;
use Modules\Mail\Entities\Domain;
use Modules\Mail\Enums\AccountStatus;
use Modules\Mail\Enums\AccountType;
use Spatie\Activitylog\Models\Activity;
use Tests\Concerns\MakesEmployees;
use Tests\DatabaseTestCase;

/**
 * Deleting a domain, a mail account or an employee keeps the row, its name, address or number
 * included: the lists show the deleted ones on request and bring them back.
 */
class RestoreDeletedRecordsTest extends DatabaseTestCase
{
    use MakesEmployees;

    public function test_domain_with_accounts_cannot_be_deleted(): void
    {
        $company = $this->makeCompany('Mazaya');
        $other = $this->makeCompany('Other');
        $domain = $this->makeDomain($company, 'mazayaco.ps');
        $account = $this->makeAccount($domain, 'info');

        // Working in another company the domain is a 404; in its own, or in all, its accounts count.
        foreach ([null, $company->id] as $current) {
            $this->actingAs($this->superAdmin())
                ->withSession([CurrentCompany::SESSION_KEY => $current])
                ->delete($this->siteUrl("/ar/admin/domains/{$domain->id}"))
                ->assertSessionHas('error', __('This domain still has mail accounts. Delete their records first.'));
        }
        $this->assertNotSoftDeleted($domain);

        // Deleted records do not count.
        $account->delete();
        $this->actingAs($this->superAdmin())
            ->delete($this->siteUrl("/ar/admin/domains/{$domain->id}"))
            ->assertSessionHas('success');
        $this->assertSoftDeleted($domain);
    }

    public function test_lists_show_deleted_records_on_request_and_restore_them(): void
    {
        $company = $this->makeCompany('Mazaya');
        $domain = $this->makeDomain($company, 'mazayaco.ps');
        $account = $this->makeAccount($this->makeDomain($company, 'live.ps'), 'info');
        $employee = $this->makeEmployee($company, 'Shadi');

        foreach (['domains' => $domain, 'accounts' => $account, 'employees' => $employee] as $path => $record) {
            $record->delete();

            $this->actingAs($this->superAdmin())
                ->get($this->siteUrl("/ar/admin/{$path}"))
                ->assertInertia(fn (Assert $page) => $page->where('table.data', fn ($rows) => ! collect($rows)->contains('id', $record->id)
                    && collect($rows)->every(fn ($row) => $row['deleted_at'] === null && $row['can_restore'] === false)));

            $this->actingAs($this->superAdmin())
                ->get($this->siteUrl("/ar/admin/{$path}?filter[deleted]=1"))
                ->assertInertia(fn (Assert $page) => $page
                    ->where('table.meta.total', 1)
                    ->where('table.data.0.id', $record->id)
                    ->where('table.data.0.can_restore', true)
                    ->where('table.data.0.can_update', false)
                    ->where('table.data.0.can_delete', false));

            $this->actingAs($this->superAdmin())
                ->put($this->siteUrl("/ar/admin/{$path}/{$record->id}/restore"))
                ->assertSessionHas('success');
            $this->assertNotSoftDeleted($record);

            $this->assertTrue(Activity::query()
                ->where('event', 'restored')
                ->where('subject_type', $record->getMorphClass())
                ->where('subject_id', $record->id)
                ->where('causer_id', $this->superAdmin()->id)
                ->exists(), "Restoring from {$path} must be audited.");
        }
    }

    public function test_restoring_needs_the_delete_permission(): void
    {
        $company = $this->makeCompany('Mazaya');
        $employee = $this->makeEmployee($company, 'Shadi');
        $employee->delete();
        $account = $this->makeAccount($this->makeDomain($company, 'mazayaco.ps'), 'info');
        $account->delete();
        $admin = $this->companyAdmin($company);

        // A Company Admin deletes employees, so they restore them; mail accounts they do neither.
        $this->actingAs($admin)->put($this->siteUrl("/ar/admin/employees/{$employee->id}/restore"))->assertSessionHas('success');
        $this->assertNotSoftDeleted($employee);

        $this->actingAs($admin)->put($this->siteUrl("/ar/admin/accounts/{$account->id}/restore"))->assertForbidden();
        $this->assertSoftDeleted($account);
        $this->actingAs($admin)
            ->get($this->siteUrl('/ar/admin/accounts?filter[deleted]=1'))
            ->assertInertia(fn (Assert $page) => $page->where('table.data.0.can_restore', false));
    }

    public function test_account_of_a_deleted_domain_is_not_restored(): void
    {
        $company = $this->makeCompany('Mazaya');
        $domain = $this->makeDomain($company, 'mazayaco.ps');
        $account = $this->makeAccount($domain, 'info');
        $account->delete();
        $domain->delete();

        $restore = fn (string $path, int $id) => $this->actingAs($this->superAdmin())->put($this->siteUrl("/ar/admin/{$path}/{$id}/restore"));

        $restore('accounts', $account->id)->assertSessionHas('error', __('The domain of this account is deleted. Restore the domain first.'));
        $this->assertSoftDeleted($account);

        $restore('domains', $domain->id)->assertSessionHas('success');
        $restore('accounts', $account->id)->assertSessionHas('success');
        $this->assertNotSoftDeleted($account);

        // The domain went to another company meanwhile: the record stays deleted, with no error page.
        $account->delete();
        $domain->update(['company_id' => $this->makeCompany('Other')->id]);
        $restore('accounts', $account->id)->assertSessionHas('error', __('The domain of this account now belongs to another company.'));
        $this->assertSoftDeleted($account);
    }

    public function test_records_of_a_deleted_company_are_not_restored(): void
    {
        $company = $this->makeCompany('Mazaya');
        $domain = $this->makeDomain($company, 'mazayaco.ps');
        $employee = $this->makeEmployee($company, 'Shadi');
        $domain->delete();
        $employee->delete();
        $company->delete();

        foreach (['domains' => $domain, 'employees' => $employee] as $path => $record) {
            $this->actingAs($this->superAdmin())
                ->put($this->siteUrl("/ar/admin/{$path}/{$record->id}/restore"))
                ->assertSessionHas('error', __('The company of this record is deleted.'));
            $this->assertSoftDeleted($record);
        }
    }

    public function test_restored_employee_leaves_a_department_deleted_meanwhile(): void
    {
        $company = $this->makeCompany('Mazaya');
        $department = $this->makeDepartment($company, 'Sales');
        $employee = $this->makeEmployee($company, 'Shadi', 'Test', ['department_id' => $department->id]);
        $employee->delete();
        $department->delete();

        $this->actingAs($this->companyAdmin($company))
            ->put($this->siteUrl("/ar/admin/employees/{$employee->id}/restore"))
            ->assertSessionHas('success');

        $this->assertNotSoftDeleted($employee);
        $this->assertNull($employee->fresh()->department_id);
    }

    /**
     * A name that looks free in the list but is taken by a deleted record says so.
     */
    public function test_a_name_taken_by_a_deleted_record_says_it_can_be_restored(): void
    {
        $company = $this->makeCompany('Mazaya');
        $domain = $this->makeDomain($company, 'mazayaco.ps');
        $live = $this->makeDomain($company, 'live.ps');
        $this->makeAccount($live, 'info')->delete();
        $this->makeEmployee($company, 'Shadi', 'Test', ['employee_number' => 'E-001'])->delete();
        $admin = $this->companyAdmin($company);

        $this->actingAs($this->superAdmin())
            ->post($this->siteUrl('/ar/admin/domains'), ['name' => 'mazayaco.ps', 'company_id' => $company->id, 'active' => true])
            ->assertSessionHasErrors(['name' => __('This domain is already recorded.')]);

        $domain->delete();
        $this->actingAs($this->superAdmin())
            ->post($this->siteUrl('/ar/admin/domains'), ['name' => 'mazayaco.ps', 'company_id' => $company->id, 'active' => true])
            ->assertSessionHasErrors(['name' => __('This domain is among the deleted domains. Show the deleted ones in the list to restore it.')]);

        $this->actingAs($admin)
            ->post($this->siteUrl('/ar/admin/accounts'), $this->accountForm($live))
            ->assertSessionHasErrors(['local_part' => __('This address is among the deleted account records. Show the deleted ones in the list to restore it.')]);

        $this->actingAs($admin)
            ->post($this->siteUrl('/ar/admin/employees'), $this->employeeForm($company->id))
            ->assertSessionHasErrors(['employee_number' => __('This employee number belongs to a deleted employee. Show the deleted ones in the list to restore them.')]);

        $csv = UploadedFile::fake()->createWithContent('employees.csv', implode(',', EmployeeCsvService::COLUMNS)."\nE-001,أ,ب,A,B,,,,,,,\n");
        $this->actingAs($admin)
            ->post($this->siteUrl('/ar/admin/employees/import'), ['file' => $csv, 'company_id' => $company->id])
            ->assertSessionHas('import_result', fn (array $result) => $result['errors'][0]['message'] === __('This employee number belongs to a deleted employee. Show the deleted ones in the list to restore them.'));
    }

    /**
     * The deleted record belongs to a company the actor does not reach: they only learn the
     * address is taken.
     */
    public function test_a_deleted_record_of_another_company_is_not_revealed(): void
    {
        $own = $this->makeCompany('Own');
        $foreign = $this->makeCompany('Foreign');
        $domain = $this->makeDomain($foreign, 'moved.ps');
        $this->makeAccount($domain, 'info')->delete();
        $domain->update(['company_id' => $own->id]);

        $this->actingAs($this->companyAdmin($own))
            ->post($this->siteUrl('/ar/admin/accounts'), $this->accountForm($domain))
            ->assertSessionHasErrors(['local_part' => __('This address is already recorded.')]);

        // The domain was renamed since: its old record still holds `info`, whatever its address says.
        $domain->update(['name' => 'renamed.ps']);
        $this->actingAs($this->companyAdmin($own))
            ->post($this->siteUrl('/ar/admin/accounts'), $this->accountForm($domain))
            ->assertSessionHasErrors('local_part');
    }

    private function makeAccount(Domain $domain, string $localPart): Account
    {
        $account = new Account(['domain_id' => $domain->id, 'local_part' => $localPart]);
        $account->save();

        return $account;
    }

    /**
     * @return array<string, mixed>
     */
    private function accountForm(Domain $domain): array
    {
        return [
            'company_id' => $domain->company_id,
            'local_part' => 'info',
            'domain_id' => $domain->id,
            'type' => AccountType::SHARED->value,
            'status' => AccountStatus::ACTIVE->value,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function employeeForm(int $companyId): array
    {
        return [
            'company_id' => $companyId,
            'employee_number' => 'E-001',
            'translations' => ['ar' => ['first_name' => 'أ', 'last_name' => 'ب'], 'en' => ['first_name' => 'A', 'last_name' => 'B']],
            'status' => EmployeeStatus::ACTIVE->value,
        ];
    }
}
