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
use Modules\Mail\Entities\Domain;
use Modules\Mail\Enums\DomainStatus;
use Modules\Mail\Http\Requests\Admin\DomainRequest;

class DomainController extends Controller
{
    /**
     * The company scope keeps everyone to the domains of the companies they reach (and of the
     * current company when one is chosen).
     */
    public function index(Request $request): Response
    {
        return Inertia::render('Mail/Domain/Index', [
            'table' => AdminTable::for(Domain::query()->with('company.translations'))
                ->search(['name', 'dkim_selector'], null)
                ->filters(
                    AdminFilter::exact('status'),
                    AdminFilter::exact('company', 'company_id'),
                    AdminFilter::text('name'),
                    ...AdminFilter::dateRange('last_checked_at'),
                    ...AdminFilter::dateRange('created_at'),
                )
                ->sorts('name', 'status', 'last_checked_at', 'created_at', 'updated_at', 'id')
                ->rows(fn (Domain $domain) => [
                    ...$this->row($domain),
                    'can_update' => $request->user()->can('update', $domain),
                    'can_delete' => $request->user()->can('delete', $domain),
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

        $domain->load('company.translations');

        return Inertia::render('Mail/Domain/Show', [
            'domain' => [
                ...$this->row($domain),
                'can_update' => request()->user()->can('update', $domain),
            ],
        ]);
    }

    public function edit(Domain $domain): Response
    {
        $this->authorize('update', $domain);

        $domain->load('company.translations');

        return Inertia::render('Mail/Domain/Edit', [
            'domain' => [
                ...$this->row($domain),
                'active' => $domain->isActive(),
            ],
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
     */
    public function destroy(Domain $domain): RedirectResponse
    {
        $this->authorize('delete', $domain);

        $domain->delete();

        return back()->with('success', __('Domain deleted successfully.'));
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
