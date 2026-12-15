<?php

namespace Modules\Signature\Support;

use Modules\Company\Entities\Company;
use Modules\Employee\Entities\Employee;
use Modules\Mail\Entities\Account;

/**
 * A mail account with the records its signature comes from, read once and whoever is signed in: a
 * job has nobody, and an admin may be working in another company. The company scope is lifted on
 * purpose, and every record is asked for by the account's own company.
 */
final class SignatureSource
{
    /** Null when the company is deleted. */
    public readonly ?Company $company;

    /** Null when the account has no employee, or a deleted one. */
    public readonly ?Employee $employee;

    private function __construct(public readonly Account $account)
    {
        $this->company = Company::withoutGlobalScope('allowed')->with(['translations', 'media'])->find($account->company_id);

        $this->employee = $account->employee_id === null ? null : Employee::forCompany($account->company_id)
            ->with(['translations', 'socialLinks', 'media', 'department' => fn ($query) => $query->forCompany($account->company_id)->with('translations')])
            ->find($account->employee_id);
    }

    public static function of(Account $account): self
    {
        return new self($account);
    }
}
