<?php

namespace Tests\Feature;

use Inertia\Testing\AssertableInertia as Assert;
use Modules\Core\Support\UploadLimits;
use Tests\Concerns\MakesEmployees;
use Tests\DatabaseTestCase;

/**
 * Files are checked in the browser when chosen, with the limits of the server's own rules: every
 * page with an upload gets them.
 */
class UploadLimitsTest extends DatabaseTestCase
{
    use MakesEmployees;

    public function test_limits_are_read_from_the_rules(): void
    {
        $this->assertSame(
            ['max_kb' => 2048, 'types' => ['image/jpeg', 'image/png'], 'extensions' => ['jpg', 'jpeg', 'png']],
            UploadLimits::from(['nullable', 'image', 'mimes:jpg,jpeg,png', 'mimetypes:image/jpeg,image/png', 'max:2048', 'dimensions:max_width=4000']),
        );
        $this->assertSame(['max_kb' => null, 'types' => [], 'extensions' => []], UploadLimits::from(['required', 'file']));
    }

    public function test_every_page_with_an_upload_gets_its_limits(): void
    {
        $company = $this->makeCompany('Company A');
        $employee = $this->makeEmployee($company, 'Shadi');
        $images = ['image/jpeg', 'image/png', 'image/webp'];

        $this->actingAs($this->superAdmin())->withSession(['current_company_id' => $company->id]);

        foreach ([
            '/ar/admin/companies/add' => ['imageLimits', 2048, $images],
            "/ar/admin/companies/{$company->id}/edit" => ['imageLimits', 2048, $images],
            '/ar/admin/employees/add' => ['photoLimits', 5120, $images],
            "/ar/admin/employees/{$employee->id}/edit" => ['photoLimits', 5120, $images],
            '/ar/admin/profile' => ['avatarLimits', 2048, $images],
            '/ar/admin/employees' => ['csvLimits', 2048, []],
        ] as $url => [$prop, $maxKb, $types]) {
            $this->get($this->siteUrl($url))->assertInertia(fn (Assert $page) => $page->where("{$prop}.max_kb", $maxKb)->where("{$prop}.types", $types));
        }

        [, $user] = $this->linkedEmployee($company, 'Ali');
        $this->actingAs($user)->get($this->siteUrl('/ar/me'))->assertInertia(fn (Assert $page) => $page->where('photoLimits.max_kb', 5120)->where('photoLimits.types', $images));
    }
}
