<?php

namespace Tests\Concerns;

use Illuminate\Support\Facades\DB;
use Modules\Company\Entities\Company;
use Modules\Core\Entities\User;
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

    /**
     * How many queries opening this page takes, for a user read again as each request reads them.
     */
    protected function countQueries(User $user, string $path): int
    {
        $user = User::query()->findOrFail($user->id);
        DB::flushQueryLog();
        DB::enableQueryLog();

        try {
            $this->actingAs($user)->get($this->siteUrl($path))->assertOk();

            return count(DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
        }
    }
}
