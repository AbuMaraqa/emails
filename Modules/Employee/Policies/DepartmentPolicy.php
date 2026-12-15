<?php

namespace Modules\Employee\Policies;

use Modules\Core\Entities\User;
use Modules\Employee\Entities\Department;

/**
 * Who may touch which department. The route's `can` middleware already checked the permission;
 * the company scope already made another company's department a 404. This is the last word on the
 * company: a department is only ever handled by someone who reaches its company.
 */
class DepartmentPolicy
{
    public function view(User $actor, Department $department): bool
    {
        return $actor->isSuperAdmin() || in_array($department->company_id, $actor->activeCompanyIds(), true);
    }

    public function create(User $actor): bool
    {
        return true;
    }

    public function update(User $actor, Department $department): bool
    {
        return $this->view($actor, $department);
    }

    public function delete(User $actor, Department $department): bool
    {
        return $this->view($actor, $department);
    }
}
