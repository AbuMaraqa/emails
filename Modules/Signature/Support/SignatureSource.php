<?php

namespace Modules\Signature\Support;

use Modules\Company\Entities\Company;
use Modules\Employee\Entities\Employee;
use Modules\Mail\Entities\Account;
use Modules\Mail\Entities\Domain;
use Modules\Mail\Enums\AccountStatus;
use Modules\Mail\Enums\AccountType;
use Modules\Signature\Entities\Template;
use Modules\Signature\Enums\TemplateStatus;

/**
 * A mail account with the records its signature comes from, read once and whoever is signed in: a
 * job has nobody, and an admin may be working in another company. The company scope is lifted on
 * purpose, and every record is asked for by the account's own company.
 */
final class SignatureSource
{
    /** Null when the company is deleted. */
    public readonly ?Company $company;

    /**
     * Who the mailbox speaks for. Null when it has no employee or a deleted one, and for a shared
     * mailbox (info@): that one speaks for the company, whoever is responsible for it.
     */
    public readonly ?Employee $employee;

    public readonly ?Domain $domain;

    private function __construct(public readonly Account $account)
    {
        $this->company = Company::withoutGlobalScope('allowed')->with(['translations', 'media'])->find($account->company_id);

        $this->employee = $this->employeeId() === null ? null : Employee::forCompany($account->company_id)
            ->with(['translations', 'socialLinks', 'media', 'department' => fn ($query) => $query->forCompany($account->company_id)->with('translations')])
            ->find($this->employeeId());

        $this->domain = Domain::forCompany($account->company_id)->find($account->domain_id);
    }

    public static function of(Account $account): self
    {
        return new self($account);
    }

    /**
     * Whether the account may write in the company's name at all: the company is active, the
     * mailbox is neither suspended nor deleted, and the employee it speaks for, if any, still works
     * there.
     */
    public function isAllowed(): bool
    {
        return ! $this->account->trashed()
            && in_array($this->account->status, [AccountStatus::PENDING, AccountStatus::ACTIVE], true)
            && $this->company?->isActive() === true
            && ($this->employeeId() === null || $this->employee?->isActive() === true);
    }

    /**
     * The most specific published template: the employee's, their department's, the domain's, the
     * company's. One that is not published (yet, or any more) gives way to the next. Only the
     * company's own and the shared ones are looked for, whatever the rows say.
     */
    public function template(): ?Template
    {
        $ids = array_values(array_filter([
            $this->employee?->signature_template_id,
            $this->employee?->department?->signature_template_id,
            $this->domain?->signature_template_id,
            $this->company?->signature_template_id,
        ]));

        if ($ids === []) {
            return null;
        }

        $templates = Template::forCompany($this->account->company_id)
            ->with('currentVersion')
            ->whereKey($ids)
            ->where('status', TemplateStatus::PUBLISHED)
            ->whereNotNull('current_version_id')
            ->get()
            ->keyBy('id');

        return collect($ids)->map(fn (int $id) => $templates->get($id))->first(fn (?Template $template) => $template !== null);
    }

    private function employeeId(): ?int
    {
        return $this->account->type === AccountType::SHARED ? null : $this->account->employee_id;
    }
}
