<?php

namespace Modules\Core\Policies;

use Modules\Core\Entities\User;
use Modules\Core\Enums\UserRole;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Which role may be changed, and by whom. The route's `can` middleware already checked the
 * permission (`Roles And Permissions Update`, `... Delete`); this adds the rules a permission
 * cannot express.
 */
class RolePolicy
{
    /**
     * The Super Admin role always has every permission: nobody edits it. The other system roles
     * are changed by a Super Admin only; custom roles by anyone with the permission.
     */
    public function update(User $actor, Role $role): bool
    {
        if ($role->name === UserRole::SUPER_ADMIN->value) {
            return false;
        }

        return ! UserRole::isSystem($role->name) || $actor->isSuperAdmin();
    }

    /**
     * The code looks the system roles up by name: they are never deleted.
     */
    public function delete(User $actor, Role $role): bool
    {
        return ! UserRole::isSystem($role->name);
    }

    /**
     * A role is given only permissions its author holds: `Roles And Permissions Create` must not
     * be a way to take more than one has.
     */
    public function grant(User $actor, Permission $permission): bool
    {
        return $actor->isSuperAdmin() || $actor->hasPermissionTo($permission);
    }
}
