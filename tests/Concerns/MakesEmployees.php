<?php

namespace Tests\Concerns;

use Modules\Company\Entities\Company;
use Modules\Core\Entities\User;
use Modules\Core\Enums\UserRole;
use Modules\Employee\Entities\Department;
use Modules\Employee\Entities\Employee;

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

    protected function makeEmployee(Company $company, string $firstName, string $lastName = 'Test', array $attributes = []): Employee
    {
        $employee = new Employee([
            'company_id' => $company->id,
            ...$attributes,
        ]);
        $employee->translateOrNew('en')->fill(['first_name' => $firstName, 'last_name' => $lastName]);
        $employee->translateOrNew('ar')->fill(['first_name' => $firstName, 'last_name' => $lastName]);
        $employee->save();

        return $employee;
    }

    /**
     * An employee with a sign-in of their own (password "password").
     *
     * @return array{0: Employee, 1: User}
     */
    protected function linkedEmployee(Company $company, string $firstName, array $attributes = []): array
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::EMPLOYEE->value);
        $user->companies()->attach($company->id);

        $employee = $this->makeEmployee($company, $firstName, 'Test', ['user_id' => $user->id, ...$attributes]);

        return [$employee, $user];
    }
}
