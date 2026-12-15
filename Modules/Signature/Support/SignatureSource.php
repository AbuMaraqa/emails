<?php

namespace Modules\Signature\Support;

use Illuminate\Support\Collection;
use Modules\Company\Entities\Company;
use Modules\Employee\Entities\Department;
use Modules\Employee\Entities\Employee;
use Modules\Mail\Entities\Account;
use Modules\Mail\Entities\Domain;
use Modules\Mail\Enums\AccountStatus;
use Modules\Mail\Enums\AccountType;
use Modules\Signature\Entities\Template;

/**
 * A mail account with the records its signature comes from, read once and whoever is signed in: a
 * job has nobody, and an admin may be working in another company. The company scope is lifted on
 * purpose, and every record counts only when it belongs to the account's own company.
 */
final class SignatureSource
{
    /**
     * @param  Company|null  $company  null when it is deleted
     * @param  Employee|null  $employee  Who the mailbox speaks for. Null when it has no employee or a
     *                                   deleted one, and for a shared mailbox (info@): that one speaks
     *                                   for the company, whoever is responsible for it.
     * @param  Collection<int, Template>  $templates  by id: those the records may name
     */
    private function __construct(
        public readonly Account $account,
        public readonly ?Company $company,
        public readonly ?Employee $employee,
        public readonly ?Domain $domain,
        private readonly Collection $templates,
    ) {}

    public static function of(Account $account): self
    {
        return self::many(collect([$account]))->first();
    }

    /**
     * The sources of many accounts, with as many queries as for one.
     *
     * @param  Collection<int, Account>  $accounts
     * @return Collection<int, self> by the account's id
     */
    public static function many(Collection $accounts): Collection
    {
        $ids = fn (callable $id): array => $accounts->map($id)->filter()->unique()->values()->all();

        $companies = Company::withoutGlobalScope('allowed')->with(['translations', 'media'])
            ->findMany($ids(fn (Account $account) => $account->company_id))->keyBy('id');
        $employees = Employee::withoutCompanyScope()
            ->with(['translations', 'socialLinks', 'media', 'department' => fn ($query) => $query->withoutCompanyScope()->with('translations')])
            ->findMany($ids(self::employeeId(...)))->keyBy('id');
        $domains = Domain::withoutCompanyScope()->findMany($ids(fn (Account $account) => $account->domain_id))->keyBy('id');

        $employees->each(function (Employee $employee): void {
            if ($employee->department?->company_id !== $employee->company_id) {
                $employee->setRelation('department', null);
            }
        });

        $templates = Template::withoutCompanyScope()->with('currentVersion')->findMany(
            $companies->concat($employees->values())->concat($employees->pluck('department')->filter())->concat($domains->values())
                ->pluck('signature_template_id')->filter()->unique()->values()->all(),
        )->keyBy('id');

        $own = fn (Collection $records, ?int $id, Account $account) => ($record = $records->get((int) $id))?->company_id === $account->company_id ? $record : null;

        return $accounts->mapWithKeys(fn (Account $account) => [(int) $account->id => new self(
            $account,
            $companies->get($account->company_id),
            $own($employees, self::employeeId($account), $account),
            $own($domains, $account->domain_id, $account),
            $templates,
        )]);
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
            && (self::employeeId($this->account) === null || $this->employee?->isActive() === true);
    }

    /**
     * The most specific published template: the employee's, their department's, the domain's, the
     * company's. One that is not published (yet, or any more) gives way to the next.
     */
    public function template(): ?Template
    {
        return collect([$this->employee, $this->employee?->department, $this->domain, $this->company])
            ->map(fn (Employee|Department|Domain|Company|null $record) => $this->find($record?->signature_template_id))
            ->first(fn (?Template $template) => $template?->isLive() === true);
    }

    /**
     * The template given to the whole company, published or not.
     */
    public function companyTemplate(): ?Template
    {
        return $this->find($this->company?->signature_template_id);
    }

    /**
     * Only the company's own and the shared ones are used, whatever the rows say.
     */
    private function find(?int $id): ?Template
    {
        $template = $this->templates->get((int) $id);

        return $template?->isShared() || $template?->company_id === $this->account->company_id ? $template : null;
    }

    private static function employeeId(Account $account): ?int
    {
        return $account->type === AccountType::SHARED ? null : $account->employee_id;
    }
}
