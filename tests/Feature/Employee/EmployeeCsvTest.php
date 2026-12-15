<?php

namespace Tests\Feature\Employee;

use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Modules\Core\Support\CurrentCompany;
use Modules\Employee\Entities\Employee;
use Modules\Employee\Enums\EmployeeStatus;
use Modules\Employee\Services\EmployeeCsvService;
use Tests\Concerns\MakesEmployees;
use Tests\DatabaseTestCase;

/**
 * Employees go out and come in as CSV (UTF-8 with BOM) inside the current company only, and are
 * activated, deactivated or deleted in bulk. A formula never leaves the platform as a formula.
 */
class EmployeeCsvTest extends DatabaseTestCase
{
    use MakesEmployees;

    private const HEADER = 'employee_number,first_name_ar,last_name_ar,first_name_en,last_name_en,job_title_ar,job_title_en,department_ar,work_phone,mobile_phone,extension,status';

    public function test_export_contains_only_current_company(): void
    {
        $own = $this->makeCompany('Own');
        $other = $this->makeCompany('Other');
        $sales = $this->makeDepartment($own, 'Sales');
        $sales->translateOrNew('ar')->fill(['name' => 'المبيعات'])->save();
        $employee = $this->makeEmployee($own, 'Shadi', 'Maraqa', ['employee_number' => 'E-001', 'department_id' => $sales->id, 'extension' => '204']);
        $employee->translateOrNew('ar')->fill(['first_name' => 'شادي', 'last_name' => 'مرقة'])->save();
        $this->makeEmployee($other, 'Foreign', 'Person', ['employee_number' => 'X-999']);
        $admin = $this->companyAdmin($own, $other);

        $response = $this->actingAs($admin)
            ->withSession([CurrentCompany::SESSION_KEY => $own->id])
            ->get($this->siteUrl('/ar/admin/employees/export'))
            ->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

        $content = $response->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF".self::HEADER."\n", $content);
        $this->assertStringContainsString('E-001,شادي,مرقة,Shadi,Maraqa,,,المبيعات,,,204,active', $content);
        $this->assertStringNotContainsString('X-999', $content);
        $this->assertStringNotContainsString('Foreign', $content);

        // A Super Admin in "All companies" picks a company first.
        $this->actingAs($this->superAdmin())
            ->withSession([CurrentCompany::SESSION_KEY => null])
            ->get($this->siteUrl('/ar/admin/employees/export'))
            ->assertRedirect()
            ->assertSessionHas('error', __('Choose a company first.'));

        // The empty template carries the header only.
        $template = $this->actingAs($admin)->get($this->siteUrl('/ar/admin/employees/import/template'))->assertOk()->streamedContent();
        $this->assertSame("\xEF\xBB\xBF".self::HEADER."\n", $template);
    }

    public function test_export_neutralises_formulas(): void
    {
        $company = $this->makeCompany('Mazaya');
        $this->makeEmployee($company, '=HYPERLINK("https://evil.example","click")', '@SUM(A1)', [
            'employee_number' => 'E-001',
            'mobile_phone' => '+970 599 123 456',
        ]);

        $rows = $this->csvRows($this->actingAs($this->companyAdmin($company))->get($this->siteUrl('/ar/admin/employees/export')));

        $this->assertSame("'=HYPERLINK(\"https://evil.example\",\"click\")", $rows[1][1]);
        $this->assertSame("'@SUM(A1)", $rows[1][2]);
        $this->assertSame("'+970 599 123 456", $rows[1][9]);

        foreach (["=1+1", "+1", "-1", "@x", "\tx", "\rx"] as $value) {
            $this->assertSame("'".$value, EmployeeCsvService::neutralise($value));
        }
        $this->assertSame('Shadi', EmployeeCsvService::neutralise('Shadi'));
    }

    public function test_import_creates_and_updates_by_number(): void
    {
        $company = $this->makeCompany('Mazaya');
        $sales = $this->makeDepartment($company, 'Sales');
        $sales->translateOrNew('ar')->fill(['name' => 'المبيعات'])->save();
        $existing = $this->makeEmployee($company, 'Old', 'Name', ['employee_number' => 'E-001']);
        $existing->translateOrNew('en')->fill(['work_location' => 'Ramallah'])->save();
        $other = $this->makeCompany('Other');
        $sameNumberElsewhere = $this->makeEmployee($other, 'Other', 'Company', ['employee_number' => 'E-002']);
        $admin = $this->companyAdmin($company);

        $csv = "\xEF\xBB\xBF".self::HEADER."\n"
            ."e-001,شادي,مرقة,Shadi,Maraqa,مدير,Manager,المبيعات,'+970 2 123 4567,0599123456,204,inactive\n"
            ."E-002,سارة,أحمد,Sara,Ahmad,,,,,,,\n";

        $this->actingAs($admin)
            ->post($this->siteUrl('/ar/admin/employees/import'), ['company_id' => $this->firstCompanyId(), 'file' => $this->csvFile($csv)])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('import_result', fn (array $result) => $result['created'] === 1 && $result['updated'] === 1 && $result['errors'] === []);

        $existing = $existing->fresh();
        $this->assertSame('Shadi Maraqa', $existing->fullName('en'));
        $this->assertSame('شادي مرقة', $existing->fullName('ar'));
        $this->assertSame('Manager', $existing->translate('en')->job_title);
        $this->assertSame('Ramallah', $existing->translate('en')->work_location);
        $this->assertSame($sales->id, $existing->department_id);
        $this->assertSame('+970 2 123 4567', $existing->work_phone);
        $this->assertSame(EmployeeStatus::INACTIVE, $existing->status);

        $new = Employee::withoutCompanyScope()->where('company_id', $company->id)->where('employee_number', 'E-002')->firstOrFail();
        $this->assertSame('Sara Ahmad', $new->fullName('en'));
        $this->assertSame(EmployeeStatus::ACTIVE, $new->status);
        $this->assertSame($admin->id, $new->created_by);

        // The other company's E-002 is not touched.
        $this->assertSame('Other Company', $sameNumberElsewhere->fresh()->fullName('en'));

        // A Super Admin in "All companies" picks a company first.
        $this->actingAs($this->superAdmin())
            ->withSession([CurrentCompany::SESSION_KEY => null])
            ->post($this->siteUrl('/ar/admin/employees/import'), ['company_id' => $this->firstCompanyId(), 'file' => $this->csvFile($csv)])
            ->assertSessionHasErrors(['company' => __('Choose a company first.')]);
    }

    public function test_import_reports_line_errors_without_partial_garbage(): void
    {
        $company = $this->makeCompany('Mazaya');
        $foreign = $this->makeCompany('Foreign');
        $this->makeDepartment($foreign, 'Foreign sales')->translateOrNew('ar')->fill(['name' => 'مبيعات أجنبية'])->save();
        $admin = $this->companyAdmin($company);

        $csv = self::HEADER."\n"
            ."E-001,شادي,مرقة,Shadi,Maraqa,,,,,,,active\n"
            ."E-002,سارة,أحمد,Sara,Ahmad,,,قسم غير موجود,,,,\n"
            ."E-003,علي,,Ali,Hasan,,,,,,,\n"
            ."E-004,منى,خالد,Mona,Khaled,,,مبيعات أجنبية,,,,\n"
            ."E-005,ليلى,سعيد,Laila,Saeed,,,,not-a-phone,,,\n"
            ."E-001,مكرر,مكرر,Twice,Again,,,,,,,\n"
            ."\n"
            ."E-006,هدى,يوسف,Huda,Yousef,,,,,,,left\n";

        $this->actingAs($admin)
            ->post($this->siteUrl('/ar/admin/employees/import'), ['company_id' => $this->firstCompanyId(), 'file' => $this->csvFile($csv)])
            ->assertSessionHas('import_result', function (array $result): bool {
                $this->assertSame(2, $result['created']);
                $this->assertSame(0, $result['updated']);
                $this->assertSame([3, 4, 5, 6, 7], array_column($result['errors'], 'line'));

                return true;
            });

        $this->assertEqualsCanonicalizing(
            ['E-001', 'E-006'],
            Employee::withoutCompanyScope()->pluck('employee_number')->all(),
        );
        $this->assertSame('Shadi', Employee::withoutCompanyScope()->where('employee_number', 'E-001')->first()->translate('en')->first_name);

        // A header that is not the template's is refused whole.
        $this->actingAs($admin)
            ->post($this->siteUrl('/ar/admin/employees/import'), ['company_id' => $this->firstCompanyId(), 'file' => $this->csvFile("name,email\nShadi,s@x.ps\n")])
            ->assertSessionHasErrors('file');
    }

    public function test_import_refuses_more_than_2000_rows(): void
    {
        $company = $this->makeCompany('Mazaya');
        $admin = $this->companyAdmin($company);

        $csv = self::HEADER."\n";
        for ($i = 1; $i <= 2001; $i++) {
            $csv .= "E-{$i},أ,ب,A,B,,,,,,,\n";
        }

        $this->actingAs($admin)
            ->post($this->siteUrl('/ar/admin/employees/import'), ['company_id' => $this->firstCompanyId(), 'file' => $this->csvFile($csv)])
            ->assertSessionHasErrors(['file' => __('The file has more than :max rows. Split it into smaller files.', ['max' => '2,000'])]);

        $this->assertSame(0, Employee::withoutCompanyScope()->count());

        // Nor is a file over 2 MB read.
        $this->actingAs($admin)
            ->post($this->siteUrl('/ar/admin/employees/import'), ['company_id' => $this->firstCompanyId(), 'file' => UploadedFile::fake()->create('big.csv', 2049, 'text/csv')])
            ->assertSessionHasErrors('file');
    }

    public function test_bulk_deactivate_ignores_foreign_ids(): void
    {
        $own = $this->makeCompany('Own');
        $foreign = $this->makeCompany('Foreign');
        $first = $this->makeEmployee($own, 'First');
        $second = $this->makeEmployee($own, 'Second');
        $stranger = $this->makeEmployee($foreign, 'Stranger');
        $admin = $this->companyAdmin($own);

        $this->actingAs($admin)
            ->post($this->siteUrl('/ar/admin/employees/bulk'), ['company_id' => $this->firstCompanyId(), 'action' => 'deactivate', 'ids' => [$first->id, $stranger->id]])
            ->assertSessionHasErrors('ids.1');

        $this->assertSame(EmployeeStatus::ACTIVE, $first->fresh()->status);
        $this->assertSame(EmployeeStatus::ACTIVE, Employee::withoutCompanyScope()->find($stranger->id)->status);

        $this->actingAs($admin)
            ->post($this->siteUrl('/ar/admin/employees/bulk'), ['company_id' => $this->firstCompanyId(), 'action' => 'deactivate', 'ids' => [$first->id, $second->id]])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');
        $this->assertSame(EmployeeStatus::INACTIVE, $first->fresh()->status);
        $this->assertSame(EmployeeStatus::INACTIVE, $second->fresh()->status);

        $this->actingAs($admin)
            ->post($this->siteUrl('/ar/admin/employees/bulk'), ['company_id' => $this->firstCompanyId(), 'action' => 'activate', 'ids' => [$first->id]])
            ->assertSessionHasNoErrors();
        $this->assertSame(EmployeeStatus::ACTIVE, $first->fresh()->status);

        $this->actingAs($admin)
            ->post($this->siteUrl('/ar/admin/employees/bulk'), ['company_id' => $this->firstCompanyId(), 'action' => 'archive', 'ids' => [$first->id]])
            ->assertSessionHasErrors('action');

        $this->actingAs($admin)
            ->post($this->siteUrl('/ar/admin/employees/bulk'), ['company_id' => $this->firstCompanyId(), 'action' => 'delete', 'ids' => [$second->id]])
            ->assertSessionHasNoErrors();
        $this->assertSoftDeleted($second);
        $this->assertNotSoftDeleted($first);

        // Deleting needs the delete permission, changing the status the update one.
        $admin->roles->first()->revokePermissionTo('Employee Delete');
        $this->actingAs($admin->fresh())
            ->post($this->siteUrl('/ar/admin/employees/bulk'), ['company_id' => $this->firstCompanyId(), 'action' => 'delete', 'ids' => [$first->id]])
            ->assertForbidden();
        $this->assertNotSoftDeleted($first);
    }

    private function csvFile(string $content): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('employees.csv', $content);
    }

    /**
     * @return list<list<string|null>>
     */
    private function csvRows(TestResponse $response): array
    {
        $content = substr($response->streamedContent(), 3);

        return array_map(fn (string $line) => str_getcsv($line, escape: ''), array_values(array_filter(explode("\n", $content))));
    }
}
