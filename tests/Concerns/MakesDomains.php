<?php

namespace Tests\Concerns;

use Modules\Company\Entities\Company;
use Modules\Core\Entities\User;
use Modules\Core\Enums\UserRole;
use Modules\Mail\Entities\Domain;
use Modules\Mail\Enums\DomainStatus;

/**
 * Domains and the people who manage them, for the Mail module's tests.
 */
trait MakesDomains
{
    use MakesCompanies;

    protected function makeDomain(Company $company, string $name, array $attributes = []): Domain
    {
        $domain = new Domain([
            'company_id' => $company->id,
            'name' => $name,
            'status' => DomainStatus::PENDING,
            ...$attributes,
        ]);
        $domain->save();

        return $domain;
    }

    protected function companyAdmin(Company ...$companies): User
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::COMPANY_ADMIN->value);
        $user->companies()->attach(array_map(fn (Company $company) => $company->id, $companies));

        return $user;
    }

    protected function superAdmin(): User
    {
        return User::where('email', config('admin.email'))->firstOrFail();
    }
}
