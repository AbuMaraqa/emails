<?php

namespace Tests\Feature\Company;

use Modules\Company\Entities\Company;
use Modules\Company\Enums\CompanyStatus;
use Modules\Core\Entities\User;
use Spatie\Permission\Models\Role;
use Tests\DatabaseTestCase;

class CompanyModelTest extends DatabaseTestCase
{
    public function test_company_has_translated_name_per_locale(): void
    {
        $company = new Company(['slug' => 'mazaya', 'status' => CompanyStatus::ACTIVE]);
        $company->translateOrNew('ar')->fill(['name' => 'مزايا', 'legal_name' => 'شركة مزايا']);
        $company->translateOrNew('en')->fill(['name' => 'Mazaya']);
        $company->save();

        $company = Company::query()->findOrFail($company->id);

        app()->setLocale('ar');
        $this->assertSame('مزايا', $company->name);
        $this->assertSame('شركة مزايا', $company->legal_name);

        app()->setLocale('en');
        $this->assertSame('Mazaya', $company->name);

        $this->assertSame('#1B2A5E', $company->primary_color);
        $this->assertSame('#A88433', $company->secondary_color);
        $this->assertTrue($company->profile_approval_required);
        $this->assertTrue($company->isActive());
    }

    public function test_company_users_relation(): void
    {
        $company = $this->company('mazaya');
        $user = User::factory()->create();

        $company->users()->attach($user);

        $this->assertTrue($company->users()->whereKey($user->id)->exists());
        $this->assertSame([$company->id], $user->companies()->pluck($company->qualifyColumn('id'))->all());
    }

    public function test_user_company_ids(): void
    {
        $first = $this->company('first');
        $second = $this->company('second');
        $this->company('other');
        $user = User::factory()->create();
        $user->companies()->attach([$first->id, $second->id]);

        $this->assertEqualsCanonicalizing([$first->id, $second->id], User::query()->findOrFail($user->id)->companyIds());
    }

    public function test_permissions_are_seeded_and_given_to_super_admin(): void
    {
        $names = ['Company View List', 'Company Create', 'Company Update', 'Company Delete', 'Company View', 'Company Manage Admins'];
        $superAdmin = Role::findByName('Super Admin');
        $companyAdmin = Role::findByName('Company Admin');

        foreach ($names as $name) {
            $this->assertTrue($superAdmin->hasPermissionTo($name), "Super Admin lacks {$name}");
        }

        $this->assertSame(
            ['Company Update', 'Company View', 'Company View List'],
            $companyAdmin->permissions()->where('name', 'like', 'Company %')->orderBy('name')->pluck('name')->all(),
        );
        $this->assertFalse(Role::findByName('IT Admin')->permissions()->where('name', 'like', 'Company %')->exists());
    }

    private function company(string $slug): Company
    {
        $company = new Company(['slug' => $slug]);
        $company->translateOrNew('en')->fill(['name' => ucfirst($slug)]);
        $company->save();

        return $company;
    }
}
