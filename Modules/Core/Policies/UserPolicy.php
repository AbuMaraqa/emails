<?php

namespace Modules\Core\Policies;

use Modules\Core\Entities\User;
use Modules\Core\Enums\UserRole;

/**
 * Who may touch which account. The route's `can` middleware already checked the permission
 * (`User Update`, `User Delete`); this adds the rules a permission cannot express.
 */
class UserPolicy
{
    /**
     * Only a Super Admin manages a Super Admin: `User Update` must not be a way to take over the platform.
     */
    public function manage(User $actor, User $target): bool
    {
        return ! $target->isSuperAdmin() || $actor->isSuperAdmin();
    }

    public function update(User $actor, User $target): bool
    {
        return $this->manage($actor, $target);
    }

    public function delete(User $actor, User $target): bool
    {
        return $this->manage($actor, $target);
    }

    /**
     * The Super Admin role is given by a Super Admin only.
     */
    public function assignRole(User $actor, string $role): bool
    {
        return $role !== UserRole::SUPER_ADMIN->value || $actor->isSuperAdmin();
    }
}
