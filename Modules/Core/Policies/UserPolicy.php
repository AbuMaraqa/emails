<?php

namespace Modules\Core\Policies;

use Illuminate\Auth\Access\Response;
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
     * Only a Super Admin manages a Super Admin: `User Update` must not be a way to take over the
     * platform. Anyone else manages only the people of their own companies: another company's
     * account is a 404, as if it did not exist.
     */
    public function manage(User $actor, User $target): Response
    {
        if ($target->isSuperAdmin() && ! $actor->isSuperAdmin()) {
            return Response::deny();
        }

        return $target->isVisibleTo($actor) ? Response::allow() : Response::denyAsNotFound();
    }

    public function update(User $actor, User $target): Response
    {
        return $this->manage($actor, $target);
    }

    /**
     * The account itself: name, e-mail, role, status, language and password. An account that also
     * belongs to a company outside the actor's reach needs a Super Admin: with its password one
     * would enter that company. There the actor only adds or removes their own companies.
     */
    public function manageAccount(User $actor, User $target): Response
    {
        $manage = $this->manage($actor, $target);

        return $manage->allowed() && $target->belongsOutsideReachOf($actor) ? Response::deny() : $manage;
    }

    public function delete(User $actor, User $target): Response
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
