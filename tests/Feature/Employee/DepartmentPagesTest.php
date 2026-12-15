<?php

namespace Tests\Feature\Employee;

use Inertia\Testing\AssertableInertia as Assert;
use Modules\Company\Entities\Company;
use Modules\Core\Support\CurrentCompany;
use Modules\Employee\Entities\Department;
use Modules\Employee\Enums\DepartmentStatus;
use Tests\Concerns\MakesEmployees;
use Tests\DatabaseTestCase;

/**
 * Departments live inside the current company: a Company Admin adds them there and never sees
 * another company's (404); a Super Admin in "All companies" must pick a company first.
 */
class DepartmentPagesTest extends DatabaseTestCase
{
    use MakesEmployees;

    public function test_company_admin_creates_department_in_current_company(): void
    {
        $company = $this->makeCompany('Mazaya');
        $admin = $this->companyAdmin($company);

        $this->actingAs($admin)->get($this->siteUrl('/ar/admin/departments/add'))->assertOk();

        $this->actingAs($admin)
            ->post($this->siteUrl('/ar/admin/departments'), $this->payload())
            ->assertSessionHasNoErrors()
            ->assertRedirect('/ar/admin/departments');

        $department = Department::withoutCompanyScope()->whereTranslation('name', 'Sales', 'en')->firstOrFail();

        $this->assertSame($company->id, $department->company_id);
        $this->assertSame(DepartmentStatus::ACTIVE, $department->status);
        $this->assertSame(3, $department->sort_order);
        $this->assertSame($admin->id, $department->created_by);

        $this->actingAs($admin)
            ->get($this->siteUrl('/en/admin/departments'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Employee/Department/Index')
                ->where('table.meta.total', 1)
                ->where('table.data.0.name', 'Sales'));

        // Another company's id is refused: the department goes into the current company or nowhere.
        $other = $this->makeCompany('Other');
        $this->actingAs($admin)
            ->post($this->siteUrl('/ar/admin/departments'), $this->payload(['company_id' => $other->id, 'translations' => [
                'ar' => ['name' => 'الدعم'],
                'en' => ['name' => 'Support'],
            ]]))
            ->assertSessionHasErrors('company');
        $this->assertFalse(Department::withoutCompanyScope()->whereTranslation('name', 'Support', 'en')->exists());

        // The same name twice in one company is refused.
        $this->actingAs($admin)
            ->post($this->siteUrl('/ar/admin/departments'), $this->payload())
            ->assertSessionHasErrors('translations.en.name');
    }

    public function test_super_admin_in_all_companies_must_choose_a_company(): void
    {
        $company = $this->makeCompany('Mazaya');

        $this->actingAs($this->superAdmin())
            ->withSession([CurrentCompany::SESSION_KEY => null])
            ->post($this->siteUrl('/ar/admin/departments'), $this->payload())
            ->assertSessionHasErrors(['company' => __('Choose a company first.')]);

        $this->assertSame(0, Department::withoutCompanyScope()->count());

        $this->actingAs($this->superAdmin())
            ->withSession([CurrentCompany::SESSION_KEY => $company->id])
            ->post($this->siteUrl('/ar/admin/departments'), $this->payload())
            ->assertSessionHasNoErrors();

        $this->assertSame($company->id, Department::withoutCompanyScope()->value('company_id'));
    }

    public function test_department_of_other_company_is_404(): void
    {
        $own = $this->makeCompany('Own');
        $foreign = $this->makeCompany('Foreign');
        $ownDepartment = $this->makeDepartment($own, 'Own sales');
        $foreignDepartment = $this->makeDepartment($foreign, 'Foreign sales');
        $admin = $this->companyAdmin($own);

        $this->actingAs($admin)
            ->get($this->siteUrl('/ar/admin/departments'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('table.meta.total', 1)
                ->where('table.data.0.id', $ownDepartment->id));

        $this->actingAs($admin)->get($this->siteUrl("/ar/admin/departments/{$ownDepartment->id}/edit"))->assertOk();
        $this->actingAs($admin)->get($this->siteUrl("/ar/admin/departments/{$foreignDepartment->id}/edit"))->assertNotFound();
        $this->actingAs($admin)
            ->put($this->siteUrl("/ar/admin/departments/{$foreignDepartment->id}"), $this->payload())
            ->assertNotFound();
        $this->actingAs($admin)->delete($this->siteUrl("/ar/admin/departments/{$foreignDepartment->id}"))->assertNotFound();

        $this->assertSame('Foreign sales', $foreignDepartment->fresh()->translate('en')->name);
        $this->assertNotSoftDeleted($foreignDepartment);

        // A Company Admin of both reaches the second one only after switching to it.
        $both = $this->companyAdmin($own, $foreign);
        $this->actingAs($both)
            ->withSession([CurrentCompany::SESSION_KEY => $own->id])
            ->get($this->siteUrl("/ar/admin/departments/{$foreignDepartment->id}/edit"))
            ->assertNotFound();
    }

    public function test_names_in_both_languages(): void
    {
        $company = $this->makeCompany('Mazaya');
        $admin = $this->companyAdmin($company);

        $this->actingAs($admin)
            ->post($this->siteUrl('/ar/admin/departments'), $this->payload(['translations' => ['ar' => ['name' => 'المبيعات'], 'en' => ['name' => '']]]))
            ->assertSessionHasErrors('translations.en.name');

        $this->actingAs($admin)->post($this->siteUrl('/ar/admin/departments'), $this->payload())->assertSessionHasNoErrors();

        $department = Department::query()->whereTranslation('name', 'Sales', 'en')->firstOrFail();
        $this->assertSame('المبيعات', $department->translate('ar')->name);
        $this->assertSame('Sales', $department->translate('en')->name);

        $this->actingAs($admin)
            ->put($this->siteUrl("/ar/admin/departments/{$department->id}"), $this->payload([
                'translations' => ['ar' => ['name' => 'المبيعات والتسويق'], 'en' => ['name' => 'Sales and Marketing']],
                'status' => DepartmentStatus::INACTIVE->value,
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect('/ar/admin/departments');

        $department = $department->fresh();
        $this->assertSame('المبيعات والتسويق', $department->translate('ar')->name);
        $this->assertSame('Sales and Marketing', $department->translate('en')->name);
        $this->assertSame(DepartmentStatus::INACTIVE, $department->status);

        $this->actingAs($admin)->delete($this->siteUrl("/ar/admin/departments/{$department->id}"))->assertSessionHas('success');
        $this->assertSoftDeleted($department);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_replace([
            'company_id' => $this->firstCompanyId(),
            'translations' => [
                'ar' => ['name' => 'المبيعات'],
                'en' => ['name' => 'Sales'],
            ],
            'status' => DepartmentStatus::ACTIVE->value,
            'sort_order' => 3,
        ], $overrides);
    }
}
