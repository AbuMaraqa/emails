<?php

namespace Modules\Signature\Policies;

use Modules\Core\Entities\User;
use Modules\Signature\Entities\Template;

/**
 * Who may touch which signature template. The route's `can` middleware already checked the
 * permission; the template's scope already made another company's a 404. A shared template
 * (no company) is seen and used by everyone once it was published, and written by a Super Admin only.
 */
class TemplatePolicy
{
    public function view(User $actor, Template $template): bool
    {
        return ($template->isShared() && $template->current_version_id !== null) || $this->update($actor, $template);
    }

    public function create(User $actor): bool
    {
        return true;
    }

    public function createShared(User $actor): bool
    {
        return $actor->isSuperAdmin();
    }

    public function update(User $actor, Template $template): bool
    {
        return $actor->isSuperAdmin() || in_array($template->company_id, $actor->activeCompanyIds(), true);
    }

    public function publish(User $actor, Template $template): bool
    {
        return $this->update($actor, $template);
    }

    public function delete(User $actor, Template $template): bool
    {
        return $this->update($actor, $template);
    }

    /**
     * Give the template to a company of the actor's, its departments, domains or employees.
     */
    public function assign(User $actor, Template $template): bool
    {
        return $this->view($actor, $template);
    }
}
