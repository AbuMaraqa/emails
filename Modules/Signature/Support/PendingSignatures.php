<?php

namespace Modules\Signature\Support;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Company\Entities\Company;
use Modules\Employee\Entities\Department;
use Modules\Employee\Entities\Employee;
use Modules\Mail\Entities\Account;
use Modules\Mail\Entities\Domain;
use Modules\Signature\Jobs\RenderSignatures;

/**
 * The signatures to draw again, gathered while a request saves. One save of an employee writes
 * the row, two translations, links and a photo: their accounts are drawn once, after the whole
 * transaction is committed. Nothing is dispatched before that: a job already waiting for an
 * account would make a second one be dropped, and could read the row before this save is in.
 */
class PendingSignatures
{
    /** @var array<string, array<int, int>> kind of record => its ids */
    private array $pending = [];

    /**
     * @param  'account'|'employee'|'department'|'domain'|'company'|'template'  $kind
     */
    public function add(string $kind, int $id): void
    {
        $this->pending[$kind][$id] = $id;

        // بلا معاملة مفتوحة يُنفَّذ فورًا، وفي المعاملة ينفّذ أول استدعاء كل ما جُمع ولا يبقى للبقية شيء
        DB::afterCommit(fn () => $this->flush());
    }

    /**
     * One job for each account that the gathered records touch. A failure is reported and the
     * others go on: what the user saved is saved, and `signatures:render` draws the rest.
     */
    private function flush(): void
    {
        $pending = $this->pending;
        $this->pending = [];

        if ($pending === []) {
            return;
        }

        rescue(function () use ($pending): void {
            foreach ($this->accounts($pending)->pluck('id') as $id) {
                rescue(function () use ($id): void {
                    RenderSignatures::dispatch($id);
                });
            }
        });
    }

    /**
     * Deleted accounts too, while they still have a signature to take away.
     *
     * @param  array<string, array<int, int>>  $pending
     */
    private function accounts(array $pending): Builder
    {
        $employees = fn (Closure $where) => Employee::withoutCompanyScope()->withTrashed()->where($where)->select('id');

        return Account::withoutCompanyScope()
            ->withTrashed()
            ->where(fn (Builder $query) => $query->whereNull('deleted_at')->orWhereHas('signatures'))
            ->where(function (Builder $query) use ($pending, $employees): void {
                foreach ($pending as $kind => $ids) {
                    match ($kind) {
                        'account' => $query->orWhereIn('id', $ids),
                        'employee' => $query->orWhereIn('employee_id', $ids),
                        'domain' => $query->orWhereIn('domain_id', $ids),
                        'company' => $query->orWhereIn('company_id', $ids),
                        'department' => $query->orWhereIn('employee_id', $employees(fn (Builder $query) => $query->whereIn('department_id', $ids))),
                        // Wherever the template was given; another one may still win there.
                        'template' => $query
                            ->orWhereIn('company_id', Company::withoutGlobalScope('allowed')->whereIn('signature_template_id', $ids)->select('id'))
                            ->orWhereIn('domain_id', Domain::withoutCompanyScope()->whereIn('signature_template_id', $ids)->select('id'))
                            ->orWhereIn('employee_id', $employees(fn (Builder $query) => $query
                                ->whereIn('signature_template_id', $ids)
                                ->orWhereIn('department_id', Department::withoutCompanyScope()->whereIn('signature_template_id', $ids)->select('id')))),
                    };
                }
            });
    }
}
