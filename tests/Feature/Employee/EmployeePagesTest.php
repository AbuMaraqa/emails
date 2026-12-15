<?php

namespace Tests\Feature\Employee;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Company\Entities\Company;
use Modules\Core\Entities\User;
use Modules\Core\Enums\UserRole;
use Modules\Core\Support\CurrentCompany;
use Modules\Employee\Entities\Employee;
use Modules\Employee\Enums\EmployeeStatus;
use Modules\Employee\Enums\SocialPlatform;
use Tests\Concerns\MakesEmployees;
use Tests\DatabaseTestCase;

/**
 * Employees live inside the current company: a Company Admin adds them with their photo and links,
 * only with departments of that company, and never reaches another company's employees (404).
 */
class EmployeePagesTest extends DatabaseTestCase
{
    use MakesEmployees;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('media-private');
    }

    public function test_company_admin_creates_employee_with_photo_and_links(): void
    {
        $company = $this->makeCompany('Mazaya');
        $department = $this->makeDepartment($company, 'Sales');
        $admin = $this->companyAdmin($company);

        $this->actingAs($admin)->get($this->siteUrl('/ar/admin/employees/add'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Employee/Employee/Add')
                ->where('departmentOptions.0.value', $department->id));

        $this->actingAs($admin)
            ->post($this->siteUrl('/ar/admin/employees'), $this->payload($department->id, [
                'photo' => UploadedFile::fake()->image('me.jpg', 800, 800),
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect('/ar/admin/employees');

        $employee = Employee::query()->where('employee_number', 'E-001')->firstOrFail();

        $this->assertSame($company->id, $employee->company_id);
        $this->assertSame($department->id, $employee->department_id);
        $this->assertSame('شادي مرقة', $employee->fullName('ar'));
        $this->assertSame('Shadi Maraqa', $employee->fullName('en'));
        $this->assertSame('Sales Manager', $employee->translate('en')->job_title);
        $this->assertSame('+970 599 123 456', $employee->mobile_phone);
        $this->assertSame(EmployeeStatus::ACTIVE, $employee->status);
        $this->assertSame($admin->id, $employee->created_by);
        $this->assertSame(
            [[SocialPlatform::LINKEDIN, 'https://www.linkedin.com/in/shadi'], [SocialPlatform::WHATSAPP, 'https://wa.me/970599123456']],
            $employee->socialLinks->map(fn ($link) => [$link->platform, $link->url])->all(),
        );
        $this->assertNotNull($employee->getFirstMedia('photo'));

        $this->actingAs($admin)
            ->get($this->siteUrl('/en/admin/employees'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Employee/Employee/Index')
                ->where('table.meta.total', 1)
                ->where('table.data.0.name', 'Shadi Maraqa')
                ->where('table.data.0.department', 'Sales')
                ->where('table.data.0.photo_url', fn ($url) => is_string($url) && str_contains($url, 'signature=')));

        $this->actingAs($admin)
            ->get($this->siteUrl("/en/admin/employees/{$employee->id}/edit"))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Employee/Employee/Edit')
                ->where('employee.translations.ar.first_name', 'شادي')
                ->where('employee.social_links.1.platform', SocialPlatform::WHATSAPP->value)
                ->has('photo', 1));

        // Saving again replaces the links and keeps the photo.
        $this->actingAs($admin)
            ->put($this->siteUrl("/ar/admin/employees/{$employee->id}"), $this->payload($department->id, [
                'social_links' => [['platform' => SocialPlatform::X->value, 'url' => 'https://x.com/shadi']],
            ]))
            ->assertSessionHasNoErrors();

        $employee = $employee->fresh();
        $this->assertSame(['https://x.com/shadi'], $employee->socialLinks->pluck('url')->all());
        $this->assertNotNull($employee->getFirstMedia('photo'));

        // An IT Admin of the company sees the list but adds nobody.
        $itAdmin = User::factory()->create();
        $itAdmin->assignRole(UserRole::IT_ADMIN->value);
        $itAdmin->companies()->attach($company->id);

        $this->actingAs($itAdmin)->get($this->siteUrl('/ar/admin/employees'))->assertOk();
        $this->actingAs($itAdmin)->get($this->siteUrl('/ar/admin/employees/add'))->assertForbidden();
        $this->actingAs($itAdmin)->post($this->siteUrl('/ar/admin/employees'), $this->payload(null, ['employee_number' => 'E-9']))->assertForbidden();
    }

    public function test_department_of_other_company_is_rejected(): void
    {
        $own = $this->makeCompany('Own');
        $foreign = $this->makeCompany('Foreign');
        $foreignDepartment = $this->makeDepartment($foreign, 'Foreign sales');
        $admin = $this->companyAdmin($own);

        $this->actingAs($admin)
            ->post($this->siteUrl('/ar/admin/employees'), $this->payload($foreignDepartment->id))
            ->assertSessionHasErrors('department_id');
        $this->assertSame(0, Employee::withoutCompanyScope()->count());

        // Working in the first of two companies, the second one's departments are refused too.
        $both = $this->companyAdmin($own, $foreign);
        $this->actingAs($both)
            ->withSession([CurrentCompany::SESSION_KEY => $own->id])
            ->post($this->siteUrl('/ar/admin/employees'), $this->payload($foreignDepartment->id))
            ->assertSessionHasErrors('department_id');

        // A Super Admin in "All companies" cannot move an employee into another company's department.
        $employee = $this->makeEmployee($own, 'Shadi');
        $this->actingAs($this->superAdmin())
            ->withSession([CurrentCompany::SESSION_KEY => null])
            ->put($this->siteUrl("/ar/admin/employees/{$employee->id}"), $this->payload($foreignDepartment->id))
            ->assertSessionHasErrors('department_id');
        $this->assertNull($employee->fresh()->department_id);

        // Nor can the model be saved that way from code.
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $employee->update(['department_id' => $foreignDepartment->id]);
    }

    public function test_employee_of_other_company_is_404(): void
    {
        $own = $this->makeCompany('Own');
        $foreign = $this->makeCompany('Foreign');
        $ownEmployee = $this->makeEmployee($own, 'Own');
        $foreignEmployee = $this->makeEmployee($foreign, 'Foreign');
        $admin = $this->companyAdmin($own);

        $this->actingAs($admin)
            ->get($this->siteUrl('/ar/admin/employees'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('table.meta.total', 1)
                ->where('table.data.0.id', $ownEmployee->id));

        $this->actingAs($admin)->get($this->siteUrl("/ar/admin/employees/{$foreignEmployee->id}/edit"))->assertNotFound();
        $this->actingAs($admin)->put($this->siteUrl("/ar/admin/employees/{$foreignEmployee->id}"), $this->payload(null))->assertNotFound();
        $this->actingAs($admin)->delete($this->siteUrl("/ar/admin/employees/{$foreignEmployee->id}"))->assertNotFound();

        $this->assertSame('Foreign', $foreignEmployee->fresh()->translate('en')->first_name);
        $this->assertNotSoftDeleted($foreignEmployee);

        $this->actingAs($admin)->delete($this->siteUrl("/ar/admin/employees/{$ownEmployee->id}"))->assertSessionHas('success');
        $this->assertSoftDeleted($ownEmployee);
    }

    public function test_employee_number_unique_per_company_only(): void
    {
        $first = $this->makeCompany('First');
        $second = $this->makeCompany('Second');
        $this->makeEmployee($first, 'Existing', 'One', ['employee_number' => 'E-001']);

        $this->actingAs($this->companyAdmin($first))
            ->post($this->siteUrl('/ar/admin/employees'), $this->payload(null))
            ->assertSessionHasErrors('employee_number');

        $this->actingAs($this->companyAdmin($second))
            ->post($this->siteUrl('/ar/admin/employees'), $this->payload(null, ['company_id' => $second->id]))
            ->assertSessionHasNoErrors();

        $this->assertSame(1, Employee::withoutCompanyScope()->where('company_id', $second->id)->where('employee_number', 'E-001')->count());

        // Saving an employee keeps their own number.
        $employee = Employee::withoutCompanyScope()->where('company_id', $second->id)->firstOrFail();
        $this->actingAs($this->companyAdmin($second))
            ->put($this->siteUrl("/ar/admin/employees/{$employee->id}"), $this->payload(null))
            ->assertSessionHasNoErrors();
    }

    public function test_photo_conversions_exist(): void
    {
        $company = $this->makeCompany('Mazaya');
        $admin = $this->companyAdmin($company);

        $this->actingAs($admin)
            ->post($this->siteUrl('/ar/admin/employees'), $this->payload(null, ['photo' => UploadedFile::fake()->image('small.png', 120, 120)]))
            ->assertSessionHasErrors('photo');

        $this->actingAs($admin)
            ->post($this->siteUrl('/ar/admin/employees'), $this->payload(null, ['photo' => UploadedFile::fake()->image('me.png', 900, 600)]))
            ->assertSessionHasNoErrors();

        $employee = Employee::query()->firstOrFail();
        $media = $employee->getFirstMedia('photo');

        $this->assertSame('media-private', $media->disk);
        foreach (['avatar' => 96, 'signature' => 176, 'thumb' => 48] as $conversion => $size) {
            $this->assertTrue($media->hasGeneratedConversion($conversion), $conversion);
            $this->assertSame([$size, $size], array_slice(getimagesize($media->getPath($conversion)), 0, 2), $conversion);
        }

        // The photo is served only through a signed link…
        $this->actingAs($admin)->get($employee->photoUrl('avatar'))->assertOk();
        $this->get($employee->photoUrl('original'))->assertOk();
        $this->get(route('employee-photos.show', ['uuid' => $media->uuid, 'conversion' => 'avatar']))->assertForbidden();

        // …the signature size too: signatures use an address of their own (SignatureImageTest).
        $this->get(route('employee-photos.show', ['uuid' => $media->uuid, 'conversion' => 'signature']))->assertForbidden();
        $this->get($employee->photoUrl('signature'))->assertOk();

        // Removing the photo deletes it.
        $this->actingAs($admin)
            ->put($this->siteUrl("/ar/admin/employees/{$employee->id}"), $this->payload(null, ['remove_photo' => true]))
            ->assertSessionHasNoErrors();
        $this->assertNull($employee->fresh()->getFirstMedia('photo'));
        $this->assertNull($employee->fresh()->photoUrl());
    }

    public function test_department_with_employees_cannot_be_deleted(): void
    {
        $company = $this->makeCompany('Mazaya');
        $department = $this->makeDepartment($company, 'Sales');
        $employee = $this->makeEmployee($company, 'Shadi', 'Maraqa', ['department_id' => $department->id]);
        $admin = $this->companyAdmin($company);

        $this->actingAs($admin)
            ->delete($this->siteUrl("/ar/admin/departments/{$department->id}"))
            ->assertSessionHas('error', __('This department still has employees.'));
        $this->assertNotSoftDeleted($department);

        $employee->delete();

        $this->actingAs($admin)
            ->delete($this->siteUrl("/ar/admin/departments/{$department->id}"))
            ->assertSessionHas('success');
        $this->assertSoftDeleted($department);
    }

    public function test_non_https_social_link_rejected(): void
    {
        $company = $this->makeCompany('Mazaya');
        $admin = $this->companyAdmin($company);

        foreach (['http://www.linkedin.com/in/shadi', 'javascript:alert(1)', 'ftp://x.com/a', 'www.linkedin.com/in/shadi', 'https://'] as $url) {
            $this->actingAs($admin)
                ->post($this->siteUrl('/ar/admin/employees'), $this->payload(null, ['social_links' => [['platform' => SocialPlatform::LINKEDIN->value, 'url' => $url]]]))
                ->assertSessionHasErrors('social_links.0.url');
        }

        $this->actingAs($admin)
            ->post($this->siteUrl('/ar/admin/employees'), $this->payload(null, ['social_links' => [['platform' => 99, 'url' => 'https://x.com/a']]]))
            ->assertSessionHasErrors('social_links.0.platform');

        $this->assertSame(0, Employee::query()->count());
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(?int $departmentId, array $overrides = []): array
    {
        return array_replace([
            'company_id' => $this->firstCompanyId(),
            'translations' => [
                'ar' => ['first_name' => 'شادي', 'last_name' => 'مرقة', 'job_title' => 'مدير المبيعات', 'work_location' => 'رام الله'],
                'en' => ['first_name' => 'Shadi', 'last_name' => 'Maraqa', 'job_title' => 'Sales Manager', 'work_location' => 'Ramallah'],
            ],
            'department_id' => $departmentId,
            'employee_number' => 'E-001',
            'work_phone' => '+970 2 123 4567',
            'mobile_phone' => '+970 599 123 456',
            'extension' => '204',
            'website' => 'https://mazayaco.ps',
            'status' => EmployeeStatus::ACTIVE->value,
            'social_links' => [
                ['platform' => SocialPlatform::LINKEDIN->value, 'url' => 'https://www.linkedin.com/in/shadi'],
                ['platform' => SocialPlatform::WHATSAPP->value, 'url' => 'https://wa.me/970599123456'],
            ],
        ], $overrides);
    }
}
