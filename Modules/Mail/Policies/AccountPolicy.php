<?php

namespace Modules\Mail\Policies;

use Modules\Core\Entities\User;
use Modules\Mail\Entities\Account;

/**
 * Who may touch which mail account record. The route's `can` middleware already checked the
 * permission; the company scope already made another company's account a 404. This is the last
 * word on the company: an account is only ever handled by someone who reaches its company.
 */
class AccountPolicy
{
    public function view(User $actor, Account $account): bool
    {
        return $actor->isSuperAdmin() || in_array($account->company_id, $actor->activeCompanyIds(), true);
    }

    public function create(User $actor): bool
    {
        return true;
    }

    public function update(User $actor, Account $account): bool
    {
        return $this->view($actor, $account);
    }

    public function delete(User $actor, Account $account): bool
    {
        return $this->view($actor, $account);
    }

    /**
     * Ask the mail server to do something with this mailbox (the route checked which permission).
     */
    public function serverAction(User $actor, Account $account): bool
    {
        return $this->view($actor, $account);
    }
}
