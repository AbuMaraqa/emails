<?php

namespace Tests\Concerns;

use Modules\Company\Entities\Company;
use Modules\Mail\Entities\Account;
use Modules\Mail\Entities\Domain;
use Modules\Signature\Entities\Template;

/**
 * Templates and mail accounts, for the Signature module's tests.
 */
trait MakesSignatures
{
    use MakesEmployees;

    /**
     * A draft template of the company, or one shared by every company (null).
     */
    protected function makeTemplate(?Company $company, string $name = 'Template', array $attributes = []): Template
    {
        $template = new Template([
            'company_id' => $company?->id,
            'name' => $name,
            'layout' => 'photo-side',
            'settings' => [],
            ...$attributes,
        ]);
        $template->save();

        return $template;
    }

    protected function makeAccount(Domain $domain, string $localPart, array $attributes = []): Account
    {
        $account = new Account(['domain_id' => $domain->id, 'local_part' => $localPart, ...$attributes]);
        $account->save();

        return $account;
    }
}
