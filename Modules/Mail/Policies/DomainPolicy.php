<?php

namespace Modules\Mail\Policies;

use Modules\Core\Entities\User;
use Modules\Mail\Entities\Domain;

/**
 * Who may touch which domain. The route's `can` middleware already checked the permission; the
 * company scope already made another company's domain a 404. Domains are added, moved and deleted
 * by a Super Admin only; a company's admins see theirs and run its DNS checks.
 */
class DomainPolicy
{
    public function view(User $actor, Domain $domain): bool
    {
        return $actor->isSuperAdmin() || in_array($domain->company_id, $actor->activeCompanyIds(), true);
    }

    public function create(User $actor): bool
    {
        return $actor->isSuperAdmin();
    }

    public function update(User $actor, Domain $domain): bool
    {
        return $actor->isSuperAdmin();
    }

    public function delete(User $actor, Domain $domain): bool
    {
        return $actor->isSuperAdmin();
    }

    /**
     * Run a read-only DNS check now.
     */
    public function checkDns(User $actor, Domain $domain): bool
    {
        return $this->view($actor, $domain);
    }
}
