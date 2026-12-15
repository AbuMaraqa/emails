<?php

namespace Tests\Concerns;

use Modules\Company\Entities\Company;
use Modules\Employee\Entities\Department;

/**
 * Departments and employees, for the Employee module's tests. The people who manage them come
 * from MakesDomains (companyAdmin, superAdmin).
 */
trait MakesEmployees
{
    use MakesDomains;

    protected function makeDepartment(Company $company, string $name, array $attributes = []): Department
    {
        $department = new Department([
            'company_id' => $company->id,
            ...$attributes,
        ]);
        $department->translateOrNew('en')->fill(['name' => $name]);
        $department->translateOrNew('ar')->fill(['name' => $name]);
        $department->save();

        return $department;
    }
}
