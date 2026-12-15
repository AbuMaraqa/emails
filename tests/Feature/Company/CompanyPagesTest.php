<?php

namespace Tests\Feature\Company;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Company\Entities\Company;
use Modules\Company\Enums\CompanyStatus;
use Modules\Core\Entities\User;
use Modules\Core\Enums\UserRole;
use Tests\DatabaseTestCase;

class CompanyPagesTest extends DatabaseTestCase
{
    public function test_super_admin_creates_company_with_both_languages_and_logo(): void
    {
        Storage::fake('media');

        $this->actingAs($this->superAdmin())
            ->post($this->siteUrl('/ar/admin/companies'), $this->payload([
                'logo' => UploadedFile::fake()->image('logo.png', 1200, 400),
                'favicon' => UploadedFile::fake()->image('icon.png', 256, 256),
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect('/ar/admin/companies');

        $company = Company::query()->whereTranslation('name', 'Mazaya', 'en')->firstOrFail();

        $this->assertSame('مزايا', $company->translate('ar')->name);
        $this->assertSame('Mazaya', $company->translate('en')->name);
        $this->assertSame('شركة مزايا للتجارة', $company->translate('ar')->legal_name);
        $this->assertSame('mazaya', $company->slug);
        $this->assertSame('#1B2A5E', $company->primary_color);
        $this->assertSame($this->superAdmin()->id, $company->created_by);

        $logo = $company->getFirstMedia('logo');
        $this->assertNotNull($logo);
        $this->assertLessThanOrEqual(600, getimagesize($logo->getPath())[0]);

        $favicon = $company->getFirstMedia('favicon');
        $this->assertNotNull($favicon);
        $this->assertSame([64, 64], array_slice(getimagesize($favicon->getPath()), 0, 2));

        $this->actingAs($this->superAdmin())
            ->get($this->siteUrl('/en/admin/companies'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Company/Company/Index')
                ->where('table.data.0.name', 'Mazaya'));
    }

    public function test_company_admin_sees_and_edits_only_own_company(): void
    {
        $own = $this->company('own');
        $foreign = $this->company('foreign');
        $admin = $this->companyAdmin($own);

        $this->actingAs($admin)
            ->get($this->siteUrl('/ar/admin/companies'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('table.meta.total', 1)->where('table.data.0.id', $own->id));

        $this->actingAs($admin)->get($this->siteUrl("/ar/admin/companies/{$own->id}/edit"))->assertOk();
        $this->actingAs($admin)->get($this->siteUrl("/ar/admin/companies/{$foreign->id}/edit"))->assertNotFound();

        $this->actingAs($admin)
            ->put($this->siteUrl("/ar/admin/companies/{$own->id}"), $this->payload(['slug' => 'own', 'translations' => [
                'ar' => ['name' => 'شركتي'],
                'en' => ['name' => 'Mine'],
            ]]))
            ->assertSessionHasNoErrors();
        $this->assertSame('Mine', $own->fresh()->translate('en')->name);

        $this->actingAs($admin)
            ->put($this->siteUrl("/ar/admin/companies/{$foreign->id}"), $this->payload(['slug' => 'foreign']))
            ->assertNotFound();
        $this->actingAs($admin)
            ->put($this->siteUrl("/ar/admin/companies/{$foreign->id}/status"), ['status' => CompanyStatus::ARCHIVED->value])
            ->assertNotFound();
        $this->assertSame('Foreign', $foreign->fresh()->translate('en')->name);
    }

    public function test_company_admin_cannot_create_or_delete_companies(): void
    {
        $own = $this->company('own');
        $admin = $this->companyAdmin($own);

        $this->actingAs($admin)->get($this->siteUrl('/ar/admin/companies/add'))->assertForbidden();
        $this->actingAs($admin)->post($this->siteUrl('/ar/admin/companies'), $this->payload())->assertForbidden();
        $this->actingAs($admin)->delete($this->siteUrl("/ar/admin/companies/{$own->id}"))->assertForbidden();

        // Holding the permission through a custom role is still not enough: companies are the Super Admin's.
        $admin->givePermissionTo('Company Create', 'Company Delete');
        $this->actingAs($admin)->post($this->siteUrl('/ar/admin/companies'), $this->payload())->assertForbidden();
        $this->actingAs($admin)->delete($this->siteUrl("/ar/admin/companies/{$own->id}"))->assertForbidden();

        // Nor does a Company Admin archive their own company.
        $this->actingAs($admin)
            ->put($this->siteUrl("/ar/admin/companies/{$own->id}/status"), ['status' => CompanyStatus::ARCHIVED->value])
            ->assertForbidden();

        $this->assertModelExists($own);
        $this->assertFalse(Company::withoutGlobalScopes()->whereTranslation('name', 'Mazaya', 'en')->exists());
        $this->assertSame(CompanyStatus::ACTIVE, $own->fresh()->status);

        $this->actingAs($this->superAdmin())->delete($this->siteUrl("/ar/admin/companies/{$own->id}"))->assertSessionHas('success');
        $this->assertSoftDeleted($own);
    }

    public function test_archiving_and_reactivating(): void
    {
        $company = $this->company('mazaya');
        $superAdmin = $this->superAdmin();

        $this->actingAs($superAdmin)
            ->put($this->siteUrl("/ar/admin/companies/{$company->id}/status"), ['status' => CompanyStatus::ARCHIVED->value])
            ->assertSessionHas('success');
        $this->assertSame(CompanyStatus::ARCHIVED, $company->fresh()->status);

        $this->actingAs($superAdmin)
            ->get($this->siteUrl('/ar/admin/companies?filter[status]='.CompanyStatus::ARCHIVED->value))
            ->assertInertia(fn (Assert $page) => $page->where('table.meta.total', 1));

        $this->actingAs($superAdmin)
            ->put($this->siteUrl("/ar/admin/companies/{$company->id}/status"), ['status' => CompanyStatus::ACTIVE->value])
            ->assertSessionHas('success');
        $this->assertTrue($company->fresh()->isActive());

        $this->actingAs($superAdmin)
            ->put($this->siteUrl("/ar/admin/companies/{$company->id}/status"), ['status' => 7])
            ->assertSessionHasErrors('status');
    }

    public function test_colors_must_be_hex(): void
    {
        foreach (['red', '#12345', '#1234567', '1B2A5E', '#GGGGGG', 'url(x)'] as $color) {
            $this->actingAs($this->superAdmin())
                ->post($this->siteUrl('/ar/admin/companies'), $this->payload(['primary_color' => $color, 'secondary_color' => $color]))
                ->assertSessionHasErrors(['primary_color', 'secondary_color']);
        }

        $this->assertFalse(Company::query()->where('slug', 'mazaya')->exists());
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_replace([
            'slug' => 'mazaya',
            'translations' => [
                'ar' => ['name' => 'مزايا', 'legal_name' => 'شركة مزايا للتجارة', 'address' => 'رام الله', 'description' => null],
                'en' => ['name' => 'Mazaya', 'legal_name' => 'Mazaya Trading Co.', 'address' => 'Ramallah', 'description' => null],
            ],
            'website' => 'https://mazayaco.ps',
            'phone' => '+970 2 123 4567',
            'primary_color' => '#1B2A5E',
            'secondary_color' => '#A88433',
            'profile_approval_required' => true,
            'status' => CompanyStatus::ACTIVE->value,
        ], $overrides);
    }

    private function company(string $slug): Company
    {
        $company = new Company(['slug' => $slug]);
        $company->translateOrNew('en')->fill(['name' => ucfirst($slug)]);
        $company->translateOrNew('ar')->fill(['name' => $slug]);
        $company->save();

        return $company;
    }

    private function companyAdmin(Company ...$companies): User
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::COMPANY_ADMIN->value);
        $user->companies()->attach(array_map(fn (Company $company) => $company->id, $companies));

        return $user;
    }

    private function superAdmin(): User
    {
        return User::where('email', config('admin.email'))->firstOrFail();
    }
}
