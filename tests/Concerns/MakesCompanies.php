<?php

namespace Tests\Concerns;

use Illuminate\Support\Str;
use Modules\Company\Entities\Company;

/**
 * Every account but a Super Admin works in a company: tests that save one need a company to give.
 */
trait MakesCompanies
{
    protected function makeCompany(?string $name = null): Company
    {
        $name ??= 'Company '.Str::random(6);

        $company = new Company(['slug' => Str::slug($name).'-'.Str::lower(Str::random(4))]);
        $company->translateOrNew('en')->fill(['name' => $name]);
        $company->translateOrNew('ar')->fill(['name' => $name]);
        $company->save();

        return $company;
    }

    /**
     * What an add page sends as `company_id` unless the test says otherwise: the test's first
     * company, the one its people work in.
     */
    protected function firstCompanyId(): ?int
    {
        return Company::withoutGlobalScopes()->min('id');
    }
}
