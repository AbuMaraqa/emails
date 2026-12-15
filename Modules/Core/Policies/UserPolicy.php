<?php

namespace Modules\Core\Policies;

use Modules\Core\Entities\User;
use Modules\Core\Enums\UserRole;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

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
     * A Super Admin gives any role. Anyone else gives a role only when it is not Super Admin and
     * they hold every permission in it: `User Update` must not be a way to take more than one has.
     */
    public function assignRole(User $actor, Role $role): bool
    {
        if ($actor->isSuperAdmin()) {
            return true;
        }

        if ($role->name === UserRole::SUPER_ADMIN->value) {
            return false;
        }

        return $role->permissions->every(fn (Permission $permission) => $actor->hasPermissionTo($permission));
    }
}
