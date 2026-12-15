<?php

namespace Modules\Employee\Policies;

use Modules\Core\Entities\User;
use Modules\Employee\Entities\Employee;

/**
 * Who may touch which employee. The route's `can` middleware already checked the permission; the
 * company scope already made another company's employee a 404. This is the last word on the
 * company: an employee is only ever handled by someone who reaches their company.
 */
class EmployeePolicy
{
    public function view(User $actor, Employee $employee): bool
    {
        return $actor->isSuperAdmin() || in_array($employee->company_id, $actor->activeCompanyIds(), true);
    }

    public function create(User $actor): bool
    {
        return true;
    }

    public function update(User $actor, Employee $employee): bool
    {
        return $this->view($actor, $employee);
    }

    public function delete(User $actor, Employee $employee): bool
    {
        return $this->view($actor, $employee);
    }
}
