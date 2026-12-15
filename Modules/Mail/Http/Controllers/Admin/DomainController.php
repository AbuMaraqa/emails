<?php

namespace Modules\Mail\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Company\Entities\Company;
use Modules\Core\Support\AdminFilter;
use Modules\Core\Support\AdminTable;
use Modules\Core\Support\CurrentCompany;
use Modules\Mail\Entities\Account;
use Modules\Mail\Entities\DnsCheck;
use Modules\Mail\Entities\Domain;
use Modules\Mail\Enums\DomainStatus;
use Modules\Mail\Http\Requests\Admin\DomainRequest;
use Modules\Mail\Services\DnsCheckService;

class DomainController extends Controller
{
    /**
     * The company scope keeps everyone to the domains of the companies they reach (and of the
     * current company when one is chosen).
     */
    public function index(Request $request): Response
    {
        return Inertia::render('Mail/Domain/Index', [
            'table' => AdminTable::for(Domain::query()->with(['company.translations', 'latestDnsCheck']))
                ->search(['name', 'dkim_selector'], null)
                ->filters(
                    AdminFilter::exact('status'),
                    AdminFilter::exact('company', 'company_id'),
                    AdminFilter::text('name'),
                    AdminFilter::deleted(),
                    ...AdminFilter::dateRange('last_checked_at'),
                    ...AdminFilter::dateRange('created_at'),
                )
                ->sorts('name', 'status', 'last_checked_at', 'created_at', 'updated_at', 'id')
                ->rows(fn (Domain $domain) => [
                    ...$this->row($domain),
                    'health' => $this->health($domain->latestDnsCheck),
                    'deleted_at' => $domain->deleted_at?->format('Y-m-d H:i'),
                    'can_update' => ! $domain->trashed() && $request->user()->can('update', $domain),
                    'can_check' => ! $domain->trashed() && $request->user()->can('checkDns', $domain),
                    'can_delete' => ! $domain->trashed() && $request->user()->can('delete', $domain),
                    'can_restore' => $domain->trashed() && $request->user()->can('delete', $domain),
                ]),
            'statusOptions' => $this->statusOptions(),
            'companyOptions' => $this->companyOptions(),
        ]);
    }

    public function add(): Response
    {
        $this->authorize('create', Domain::class);

        return Inertia::render('Mail/Domain/Add', [
            'companyOptions' => $this->companyOptions(),
            'currentCompanyId' => app(CurrentCompany::class)->id(),
        ]);
    }

    public function store(DomainRequest $request): RedirectResponse
    {
        $data = $request->validated();

        Domain::create([
            'company_id' => $data['company_id'],
            'name' => $data['name'],
            'dkim_selector' => $data['dkim_selector'] ?? null,
            'status' => $data['active'] ? DomainStatus::PENDING : DomainStatus::INACTIVE,
            'created_by' => $request->user()->id,
        ]);

        return to_route('domains.index')->with('success', __('Domain saved successfully.'));
    }

    public function show(Domain $domain): Response
    {
        $this->authorize('view', $domain);

        $domain->load(['company.translations', 'latestDnsCheck']);

        return Inertia::render('Mail/Domain/Show', [
            'domain' => [
                ...$this->row($domain),
                'can_update' => request()->user()->can('update', $domain),
                'can_check' => request()->user()->can('checkDns', $domain),
            ],
            'lastCheck' => $this->checkDetails($domain->latestDnsCheck),
            'history' => $domain->dnsChecks()->latest('checked_at')->latest('id')->limit(10)->get()
                ->map(fn (DnsCheck $check) => [
                    'id' => $check->id,
                    'checked_at' => $check->checked_at?->format('Y-m-d H:i'),
                    ...$this->health($check),
                ])
                ->all(),
        ]);
    }

    public function edit(Domain $domain): Response
    {
        $this->authorize('update', $domain);

        $domain->load(['company.translations', 'latestDnsCheck']);

        return Inertia::render('Mail/Domain/Edit', [
            'domain' => [
                ...$this->row($domain),
                'active' => $domain->isActive(),
                'can_check' => request()->user()->can('checkDns', $domain),
            ],
            'lastCheck' => $this->checkDetails($domain->latestDnsCheck),
            'companyOptions' => $this->companyOptions(),
        ]);
    }

    /**
     * Renaming sends the domain back to "waiting for a check"; switching it off makes it inactive
     * and switching it on again does the same.
     */
    public function update(DomainRequest $request, Domain $domain): RedirectResponse
    {
        $this->authorize('update', $domain);

        $data = $request->validated();

        $domain->fill([
            'company_id' => $data['company_id'],
            'name' => $data['name'],
            'dkim_selector' => $data['dkim_selector'] ?? null,
        ]);

        if (! $data['active']) {
            $domain->status = DomainStatus::INACTIVE;
        } elseif (! $domain->isActive() || $domain->isDirty('name')) {
            $domain->status = DomainStatus::PENDING;
            $domain->verified_at = null;
        }

        $domain->save();

        return to_route('domains.index')->with('success', __('Domain updated successfully.'));
    }

    /**
     * A soft delete: the row stays in the database. Nothing changes on the mail server or in DNS.
     * Refused while the domain has account records, deleted ones aside.
     */
    public function destroy(Domain $domain): RedirectResponse
    {
        $this->authorize('delete', $domain);

        if (Account::withoutCompanyScope()->where('domain_id', $domain->id)->exists()) {
            return back()->with('error', __('This domain still has mail accounts. Delete their records first.'));
        }

        $domain->delete();

        return back()->with('success', __('Domain deleted successfully.'));
    }

    /**
     * Brings a deleted domain back as it was (the route binds deleted ones too).
     */
    public function restore(Domain $domain): RedirectResponse
    {
        $this->authorize('delete', $domain);

        if ($domain->company === null) {
            return back()->with('error', __('The company of this record is deleted.'));
        }

        $domain->restore();

        return back()->with('success', __('Domain restored.'));
    }

    /**
     * "Check now": reads the domain's public DNS records at once (read only; throttled).
     */
    public function check(Domain $domain, DnsCheckService $service): RedirectResponse
    {
        $this->authorize('checkDns', $domain);

        if ($service->check($domain)->hasFailedLookups()) {
            return back()->with('error', __('Some records could not be checked. Try again later.'));
        }

        return match ($domain->status) {
            DomainStatus::VERIFIED => back()->with('success', __('DNS check finished. The domain is set up correctly.')),
            DomainStatus::PROBLEM => back()->with('error', __('DNS check finished. Some records need attention.')),
            default => back()->with('success', __('DNS check finished.')),
        };
    }

    /**
     * Which records were right in a check, for the badges (null: could not be looked up).
     *
     * @return array{mx: ?bool, spf: ?bool, dkim: ?bool, dmarc: ?bool}|null
     */
    private function health(?DnsCheck $check): ?array
    {
        return $check === null ? null : [
            'mx' => $check->recordOk('mx'),
            'spf' => $check->recordOk('spf'),
            'dkim' => $check->recordOk('dkim'),
            'dmarc' => $check->recordOk('dmarc'),
        ];
    }

    /**
     * A check with what was found for each record and its message in the user's language.
     *
     * @return array<string, mixed>|null
     */
    private function checkDetails(?DnsCheck $check): ?array
    {
        if ($check === null) {
            return null;
        }

        return [
            'mx_ok' => $check->mx_ok,
            'spf_ok' => $check->spf_ok,
            'dkim_ok' => $check->dkim_ok,
            'dmarc_ok' => $check->dmarc_ok,
            'connect_ok' => $check->connect_ok,
            'checked_at' => $check->checked_at?->format('Y-m-d H:i'),
            'records' => collect(['mx', 'spf', 'dkim', 'dmarc'])
                ->mapWithKeys(fn (string $key) => [$key => [
                    'ok' => $check->recordOk($key),
                    'host' => $check->result[$key]['host'] ?? null,
                    'records' => array_values((array) ($check->result[$key]['records'] ?? [])),
                    'message' => __((string) ($check->result[$key]['message'] ?? '')),
                ]])
                ->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function row(Domain $domain): array
    {
        return [
            'id' => $domain->id,
            'name' => $domain->name,
            'company_id' => $domain->company_id,
            'company' => $domain->company?->name,
            'dkim_selector' => $domain->dkim_selector,
            'status' => $domain->status->value,
            'status_label' => $domain->status->getLabel(),
            'verified_at' => $domain->verified_at?->format('Y-m-d H:i'),
            'last_checked_at' => $domain->last_checked_at?->format('Y-m-d H:i'),
            'created_at' => $domain->created_at?->format('Y-m-d H:i'),
            'updated_at' => $domain->updated_at?->format('Y-m-d H:i'),
        ];
    }

    /**
     * The companies the user reaches (Company's own scope), by name.
     *
     * @return list<array{value: int, label: string}>
     */
    private function companyOptions(): array
    {
        return Company::query()->with('translations')->orderBy('id')->get()
            ->map(fn (Company $company) => ['value' => $company->id, 'label' => (string) $company->name])
            ->values()
            ->all();
    }

    /**
     * @return list<array{value: int, label: string}>
     */
    private function statusOptions(): array
    {
        return collect(DomainStatus::cases())
            ->map(fn (DomainStatus $status) => ['value' => $status->value, 'label' => $status->getLabel()])
            ->values()
            ->all();
    }
}
