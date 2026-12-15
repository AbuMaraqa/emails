<?php

namespace Modules\Company\Policies;

use Modules\Company\Entities\Company;
use Modules\Core\Entities\User;

/**
 * Who may touch which company. The route's `can` middleware already checked the permission; the
 * Company scope already made another company a 404. Companies are made, archived and deleted by a
 * Super Admin only; a Company Admin edits their own.
 */
class CompanyPolicy
{
    public function create(User $actor): bool
    {
        return $actor->isSuperAdmin();
    }

    public function update(User $actor, Company $company): bool
    {
        return $actor->isSuperAdmin() || in_array($company->id, $actor->activeCompanyIds(), true);
    }

    /**
     * Activate, deactivate or archive.
     */
    public function changeStatus(User $actor, Company $company): bool
    {
        return $actor->isSuperAdmin();
    }

    public function delete(User $actor, Company $company): bool
    {
        return $actor->isSuperAdmin();
    }
}
