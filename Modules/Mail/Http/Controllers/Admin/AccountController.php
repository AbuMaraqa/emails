<?php

namespace Modules\Mail\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Support\AdminFilter;
use Modules\Core\Support\AdminTable;
use Modules\Core\Support\CurrentCompany;
use Modules\Employee\Entities\Employee;
use Modules\Mail\Entities\Account;
use Modules\Mail\Entities\Domain;
use Modules\Mail\Entities\SyncLog;
use Modules\Mail\Enums\AccountStatus;
use Modules\Mail\Enums\AccountType;
use Modules\Mail\Http\Requests\Admin\AccountRequest;
use Modules\Mail\Interfaces\MailServerProviderInterface;
use Modules\Mail\Services\Providers\ManualProvider;
use Modules\Mail\Support\ProviderResult;
use Modules\Signature\Support\AccountSignatures;
use Spatie\QueryBuilder\AllowedFilter;

class AccountController extends Controller
{
    /**
     * The company scope keeps everyone to the current company's accounts (a Super Admin in
     * "All companies" sees every company's, with the company column).
     */
    public function index(Request $request): Response
    {
        return Inertia::render('Mail/Account/Index', [
            'table' => AdminTable::for(Account::query()->with(['employee.translations', 'company.translations']))
                ->filters(
                    AllowedFilter::callback('search', fn (Builder $query, mixed $value) => $query->search(AdminFilter::likeTerm($value))),
                    AdminFilter::exact('status'),
                    AdminFilter::exact('type'),
                    AdminFilter::exact('domain', 'domain_id'),
                    AdminFilter::text('email'),
                    AdminFilter::deleted(),
                    ...AdminFilter::dateRange('created_at'),
                )
                ->sorts('email', 'type', 'status', 'quota_mb', 'created_at', 'updated_at', 'id')
                ->defaultSort('email')
                ->rows(fn (Account $account) => [
                    ...$this->row($account),
                    'deleted_at' => $account->deleted_at?->format('Y-m-d H:i'),
                    'can_update' => ! $account->trashed() && $request->user()->can('update', $account),
                    'can_delete' => ! $account->trashed() && $request->user()->can('delete', $account),
                    'can_restore' => $account->trashed() && $request->user()->can('delete', $account)
                        && $request->user()->can('Mail Account Delete'),
                ]),
            'statusOptions' => $this->options(AccountStatus::cases()),
            'typeOptions' => $this->options(AccountType::cases()),
            'domainOptions' => $this->domainOptions(),
            'allCompanies' => app(CurrentCompany::class)->id() === null,
        ]);
    }

    public function add(): Response
    {
        $this->authorize('create', Account::class);

        return Inertia::render('Mail/Account/Add', [
            ...$this->formOptions(app(CurrentCompany::class)->id()),
        ]);
    }

    public function store(AccountRequest $request): RedirectResponse
    {
        $data = $request->validated();

        Account::create([
            ...$this->attributes($data),
            'company_id' => app(CurrentCompany::class)->require(),
            'created_by' => $request->user()->id,
        ]);

        return to_route('accounts.index')->with('success', __('Mail account saved successfully.'));
    }

    public function edit(Request $request, Account $account): Response
    {
        $this->authorize('update', $account);

        $account->load(['employee.translations', 'company.translations']);

        return Inertia::render('Mail/Account/Edit', [
            'account' => [
                ...$this->row($account),
                'domain_id' => $account->domain_id,
                'employee_id' => $account->employee_id,
                'signature_locales' => $account->signatureLocales(),
                'default_signature_locale' => $account->default_signature_locale,
            ],
            'signatures' => $request->user()->can('Signature View List') ? [AccountSignatures::of($account, $request->user())] : null,
            'serverActions' => [
                // ManualProvider: no server API, every action answers "not supported"
                'supported' => ! app(MailServerProviderInterface::class) instanceof ManualProvider,
                'log' => $account->syncLogs()->limit(10)->get()
                    ->map(fn (SyncLog $log) => [
                        'id' => $log->id,
                        'operation' => $log->operation,
                        'status' => $log->status->value,
                        'status_label' => $log->status->getLabel(),
                        'message' => $log->message === null ? null : __($log->message),
                        'created_at' => $log->created_at?->format('Y-m-d H:i'),
                    ])
                    ->all(),
            ],
            ...$this->formOptions($account->company_id),
        ]);
    }

    public function update(AccountRequest $request, Account $account): RedirectResponse
    {
        $this->authorize('update', $account);

        $account->update($this->attributes($request->validated()));

        return to_route('accounts.index')->with('success', __('Mail account updated successfully.'));
    }

    /**
     * A soft delete of the record only: the mailbox on the mail server stays as it is.
     */
    public function destroy(Account $account): RedirectResponse
    {
        $this->authorize('delete', $account);

        $account->delete();

        return back()->with('success', __('The account record was deleted. The mailbox on the server was not touched.'));
    }

    /**
     * Brings a deleted record back (the route binds deleted ones too). The mailbox on the mail
     * server was never touched. Its domain must be there, in the same company.
     */
    public function restore(Account $account): RedirectResponse
    {
        $this->authorize('delete', $account);

        $domain = Domain::withoutCompanyScope()->withTrashed()->find($account->domain_id);

        if ($domain === null || $domain->trashed()) {
            return back()->with('error', __('The domain of this account is deleted. Restore the domain first.'));
        }

        if ($domain->company_id !== $account->company_id) {
            return back()->with('error', __('The domain of this account now belongs to another company.'));
        }

        $account->restore();

        return back()->with('success', __('Account record restored.'));
    }

    public function createOnServer(Account $account, MailServerProviderInterface $provider): RedirectResponse
    {
        return $this->onServer($account, 'createMailbox', fn () => $provider->createMailbox($account->email, ['quota_mb' => $account->quota_mb]));
    }

    public function suspendOnServer(Account $account, MailServerProviderInterface $provider): RedirectResponse
    {
        return $this->onServer($account, 'suspendMailbox', fn () => $provider->suspendMailbox($account->email));
    }

    public function activateOnServer(Account $account, MailServerProviderInterface $provider): RedirectResponse
    {
        return $this->onServer($account, 'activateMailbox', fn () => $provider->activateMailbox($account->email));
    }

    /**
     * A strong random password, made here and passed to the server only: never saved, logged or
     * sent to the browser. (The spec's "type or generate, shown once" screen comes with the
     * first server that supports this; ManualProvider answers "not supported".)
     */
    public function resetPasswordOnServer(Account $account, MailServerProviderInterface $provider): RedirectResponse
    {
        return $this->onServer($account, 'resetMailboxPassword', fn () => $provider->resetMailboxPassword($account->email, Str::password(24)));
    }

    /**
     * Deleting the mailbox on the server asks to type its address first.
     */
    public function deleteOnServer(Request $request, Account $account, MailServerProviderInterface $provider): RedirectResponse
    {
        $this->authorize('serverAction', $account);

        $request->validate([
            'confirm_email' => ['required', 'string', function (string $attribute, mixed $value, Closure $fail) use ($account): void {
                if (Str::lower(trim((string) $value)) !== $account->email) {
                    $fail(__('Type the address exactly as it is written to confirm.'));
                }
            }],
        ], [], ['confirm_email' => __('Mail address')]);

        return $this->onServer($account, 'deleteMailbox', fn () => $provider->deleteMailbox($account->email));
    }

    /**
     * Asks the mail server, writes what it answered to the sync log, and says it plainly. Nothing
     * else changes here: the record stays as it was whatever the answer.
     *
     * @param  Closure(): ProviderResult  $call
     */
    private function onServer(Account $account, string $operation, Closure $call): RedirectResponse
    {
        $this->authorize('serverAction', $account);

        $result = $call();

        SyncLog::record($account, $operation, $result, request()->user());

        return match (true) {
            $result->isSuccess() => back()->with('success', __('The mail server did it.')),
            $result->isUnsupported() => back()->with('error', __('This mail server does not support this action yet. Nothing was changed.')),
            default => back()->with('error', __('The mail server refused: :message', ['message' => (string) $result->message])),
        };
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        return [
            'domain_id' => $data['domain_id'],
            'local_part' => $data['local_part'],
            'employee_id' => $data['employee_id'] ?? null,
            'type' => $data['type'],
            'status' => $data['status'],
            'quota_mb' => $data['quota_mb'] ?? null,
            // Both or neither: a request that says nothing about them leaves them as they are.
            ...Arr::only($data, ['signature_locales', 'default_signature_locale']),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function row(Account $account): array
    {
        return [
            'id' => $account->id,
            'email' => $account->email,
            'local_part' => $account->local_part,
            'employee' => $account->employee?->fullName(),
            'company' => $account->company?->name,
            'type' => $account->type->value,
            'type_label' => $account->type->getLabel(),
            'status' => $account->status->value,
            'status_label' => $account->status->getLabel(),
            'quota_mb' => $account->quota_mb,
            'created_at' => $account->created_at?->format('Y-m-d H:i'),
            'updated_at' => $account->updated_at?->format('Y-m-d H:i'),
        ];
    }

    /**
     * What the form offers: the domains and employees of the account's company (the current one
     * for a new account), the types and the statuses.
     *
     * @return array<string, mixed>
     */
    private function formOptions(?int $companyId): array
    {
        return [
            'domainOptions' => $companyId === null ? [] : $this->domainOptions($companyId),
            'employeeOptions' => $companyId === null ? [] : Employee::query()
                ->with('translations')
                ->where('company_id', $companyId)
                ->orderBy('id')
                ->get()
                ->map(fn (Employee $employee) => ['value' => $employee->id, 'label' => $employee->fullName()])
                ->sortBy('label', SORT_NATURAL | SORT_FLAG_CASE)
                ->values()
                ->all(),
            'typeOptions' => $this->options(AccountType::cases()),
            'statusOptions' => $this->options(AccountStatus::cases()),
            'maxQuotaMb' => AccountRequest::MAX_QUOTA_MB,
            'locales' => collect(config('app.locales'))->map(fn (array $locale, string $code) => ['code' => $code, 'native' => $locale['native']])->values()->all(),
        ];
    }

    /**
     * The domains the user reaches (the company scope), or those of one company, by name.
     *
     * @return list<array{value: int, label: string}>
     */
    private function domainOptions(?int $companyId = null): array
    {
        return Domain::query()
            ->when($companyId !== null, fn ($query) => $query->where('company_id', $companyId))
            ->orderBy('name')
            ->get()
            ->map(fn (Domain $domain) => ['value' => $domain->id, 'label' => $domain->name])
            ->values()
            ->all();
    }

    /**
     * @param  list<AccountStatus|AccountType>  $cases
     * @return list<array{value: int, label: string}>
     */
    private function options(array $cases): array
    {
        return collect($cases)
            ->map(fn (AccountStatus|AccountType $case) => ['value' => $case->value, 'label' => $case->getLabel()])
            ->values()
            ->all();
    }
}
