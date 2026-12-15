<?php

namespace Modules\Employee\Policies;

use Modules\Core\Entities\User;
use Modules\Employee\Entities\ProfileRequest;

/**
 * Who may review which request. The route's `can` middleware already checked the permission; the
 * company scope already made another company's request a 404.
 */
class ProfileRequestPolicy
{
    public function review(User $actor, ProfileRequest $profileRequest): bool
    {
        return $actor->isSuperAdmin() || in_array($profileRequest->company_id, $actor->activeCompanyIds(), true);
    }
}
