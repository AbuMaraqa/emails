<?php

namespace Modules\Signature\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Company\Entities\Company;
use Modules\Core\Entities\User;
use Modules\Core\Support\AdminFilter;
use Modules\Core\Support\AdminTable;
use Modules\Core\Support\CurrentCompany;
use Modules\Employee\Entities\Department;
use Modules\Employee\Entities\Employee;
use Modules\Mail\Entities\Account;
use Modules\Mail\Entities\Domain;
use Modules\Mail\Enums\AccountType;
use Modules\Signature\Entities\Template;
use Modules\Signature\Entities\TemplateVersion;
use Modules\Signature\Enums\TemplateStatus;
use Modules\Signature\Http\Requests\Admin\TemplateAssignRequest;
use Modules\Signature\Http\Requests\Admin\TemplatePreviewRequest;
use Modules\Signature\Http\Requests\Admin\TemplatePublishRequest;
use Modules\Signature\Http\Requests\Admin\TemplateRequest;
use Modules\Signature\Services\SignatureRenderer;
use Modules\Signature\Support\SignatureData;
use Modules\Signature\Support\SignatureSettings;
use Spatie\QueryBuilder\AllowedFilter;

class TemplateController extends Controller
{
    /**
     * The template's scope keeps everyone to the templates of the companies they reach (and of the
     * current one when one is chosen), with the shared ones.
     */
    public function index(Request $request): Response
    {
        // Of the viewer's own companies: how many others use a shared one is not said.
        $counts = Template::signedCounts(Account::query());

        return Inertia::render('Signature/Template/Index', [
            'table' => AdminTable::for(Template::query()->with(['company.translations', 'currentVersion']))
                ->search(['name'], null)
                ->filters(
                    AdminFilter::exact('status'),
                    AdminFilter::exact('layout'),
                    AdminFilter::text('name'),
                    AllowedFilter::callback('shared', fn (Builder $query, mixed $value) => filter_var($value, FILTER_VALIDATE_BOOLEAN)
                        ? $query->whereNull('company_id')
                        : $query->whereNotNull('company_id')),
                    AdminFilter::deleted(),
                    ...AdminFilter::dateRange('created_at'),
                )
                ->sorts('name', 'status', 'created_at', 'updated_at', 'id')
                ->rows(fn (Template $template) => [
                    ...$this->row($request->user(), $template),
                    'accounts_count' => $template->isLive() ? (int) $counts->get($template->id, 0) : 0,
                    'created_at' => $template->created_at?->format('Y-m-d H:i'),
                    'updated_at' => $template->updated_at?->format('Y-m-d H:i'),
                    'deleted_at' => $template->deleted_at?->format('Y-m-d H:i'),
                    'can_update' => ! $template->trashed() && $request->user()->can('update', $template),
                    'can_publish' => ! $template->trashed() && $request->user()->can('publish', $template),
                    'can_delete' => ! $template->trashed() && $request->user()->can('delete', $template),
                    'can_restore' => $template->trashed() && $request->user()->can('delete', $template),
                ]),
            'statusOptions' => collect(TemplateStatus::cases())
                ->map(fn (TemplateStatus $status) => ['value' => $status->value, 'label' => $status->getLabel()])
                ->all(),
            'layouts' => $this->layouts(),
            'allCompanies' => app(CurrentCompany::class)->id() === null,
        ]);
    }

    /**
     * `?company=5` opens it for that company (from the company's page).
     */
    public function add(Request $request): Response
    {
        $this->authorize('create', Template::class);

        $companies = Company::query()->with(['translations', 'signatureTemplate'])->orderBy('id')->get();
        $wanted = app(CurrentCompany::class)->id() ?? $request->integer('company');

        return Inertia::render('Signature/Template/Add', [
            ...$this->formOptions(),
            'defaults' => SignatureSettings::normalize([]),
            'companyOptions' => $companies
                ->map(fn (Company $company) => [
                    'value' => $company->id,
                    'label' => (string) $company->name,
                    'has_template' => (bool) $company->signatureTemplate?->isLive(),
                ])
                ->all(),
            'companyId' => $companies->firstWhere('id', $wanted)?->id,
            'canShare' => $request->user()->can('createShared', Template::class),
            'canAssign' => $request->user()->can('Signature Template Update'),
        ]);
    }

    public function store(TemplateRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $template = DB::transaction(function () use ($request, $data): Template {
            $template = Template::create([
                ...$this->attributes($data),
                'company_id' => $data['company_id'] ?? null,
                'created_by' => $request->user()->id,
            ]);

            $assign = ($data['assign_to_company'] ?? false) && $request->user()->can('Signature Template Update');
            $company = $template->isShared() || ! $assign
                ? null
                : Company::query()->with('signatureTemplate')->findOrFail($template->company_id);

            // A company keeps the published template it has; this one can take its place once it is published.
            if ($company !== null && ! $company->signatureTemplate?->isLive()) {
                $company->update(['signature_template_id' => $template->id]);
            }

            return $template;
        });

        return to_route('templates.edit', $template)->with('success', __('Template saved. Publish it when it is ready.'));
    }

    /**
     * The designer. Someone who may only use the template (a shared one) sees it without changing it.
     */
    public function edit(Request $request, Template $template): Response
    {
        $this->authorize('view', $template);

        $template->load(['company.translations', 'currentVersion', 'versions.publishedBy']);

        $user = $request->user();
        $company = $template->isShared() ? app(CurrentCompany::class)->company() : $template->company;
        $canPublish = $user->can('Signature Template Publish') && $user->can('publish', $template);
        // Who publishes a shared template is not the companies' business.
        $showsPublisher = ! $template->isShared() || $user->isSuperAdmin();

        return Inertia::render('Signature/Template/Edit', [
            ...$this->formOptions(),
            'template' => [
                ...$this->row($user, $template),
                'company_id' => $template->company_id,
                // Sent back on save and publish: an old page never overwrites newer work.
                'revision' => $template->revision(),
                'settings' => SignatureSettings::normalize($this->contentFor($user, $template)['settings']),
                // Said to who may delete it: then it is archived instead.
                'is_in_use' => $user->can('delete', $template) && $template->isInUse(),
            ],
            'versions' => $template->versions
                ->map(fn (TemplateVersion $version) => [
                    'id' => $version->id,
                    'version' => $version->version,
                    'layout' => $version->layout,
                    'is_current' => $version->id === $template->current_version_id,
                    'published_at' => $version->published_at?->format('Y-m-d H:i'),
                    'published_by' => $showsPublisher ? $version->publishedBy?->name : null,
                ])
                ->all(),
            'can' => [
                'update' => $user->can('Signature Template Update') && $user->can('update', $template),
                'publish' => $canPublish,
                'assign' => $user->can('Signature Template Update') && $user->can('assign', $template),
                'duplicate' => $user->can('Signature Template Create'),
                'delete' => $user->can('Signature Template Delete') && $user->can('delete', $template),
            ],
            // Who publishes is told of every account it changes, anyone else of their own.
            'affectedAccounts' => $template->signedAccounts($canPublish ? Account::withoutCompanyScope() : Account::query())->count(),
            // The company it is shown and given in; none for a shared one in "All companies".
            'company' => $company === null ? null : [
                'id' => $company->id,
                'name' => (string) $company->name,
                'primary_color' => $company->primary_color,
                'secondary_color' => $company->secondary_color,
            ],
            'assignments' => $company === null ? null : $template->assignments($company->id),
            'departmentOptions' => $company === null ? [] : $this->options(Department::forCompany($company->id)->with('translations')->orderBy('sort_order'), fn (Department $department) => (string) $department->name),
            'domainOptions' => $company === null ? [] : $this->options(Domain::forCompany($company->id)->orderBy('name'), fn (Domain $domain) => $domain->name),
            'employeeOptions' => $company === null ? [] : $this->options(Employee::forCompany($company->id)->with('translations'), fn (Employee $employee) => $employee->fullName()),
        ]);
    }

    /**
     * Saves the draft only: no signature changes until it is published.
     */
    public function update(TemplateRequest $request, Template $template): RedirectResponse
    {
        $this->authorize('update', $template);

        DB::transaction(fn () => $this->seen($template, $request->validated('revision'))->update($this->attributes($request->validated())));

        return back()->with('success', __('Draft saved. Signatures change when you publish it.'));
    }

    /**
     * A draft copy: in the same company, or of a shared template into the current company (shared
     * again for a Super Admin in "All companies"): how a company makes one of its own from it.
     */
    public function duplicate(Request $request, Template $template): RedirectResponse
    {
        $this->authorize('view', $template);

        $companyId = $template->company_id ?? app(CurrentCompany::class)->confirm($request);

        if ($companyId === null) {
            $this->authorize('createShared', Template::class);
        }

        $copy = Template::create([
            'company_id' => $companyId,
            'name' => __(':name (copy)', ['name' => Str::limit($template->name, 235, '')]),
            ...$this->contentFor($request->user(), $template),
            'is_locked' => $template->is_locked,
            'created_by' => $request->user()->id,
        ]);

        return to_route('templates.edit', $copy)->with('success', __('This is a copy. Change it, then publish it.'));
    }

    /**
     * What the designer shows is saved and published in one step. Someone who may publish but not
     * change it publishes the draft they were shown.
     */
    public function publish(TemplatePublishRequest $request, Template $template): RedirectResponse
    {
        $data = $request->validated();
        $user = $request->user();

        $version = DB::transaction(function () use ($data, $user, $template): TemplateVersion {
            $template = $this->seen($template, $data['revision']);

            if (isset($data['settings']) && $user->can('Signature Template Update') && $user->can('update', $template)) {
                $template->update($this->attributes($data));
            }

            return $template->publish($user);
        });

        return back()->with('success', __('Version :version published.', ['version' => $version->version]));
    }

    public function rollback(Request $request, Template $template): RedirectResponse
    {
        $this->authorize('publish', $template);

        $data = $request->validate([
            'version_id' => ['required', 'integer', Rule::exists(config('signature.table_prefix') . 'template_versions', 'id')->where('template_id', $template->id)],
        ], [], ['version_id' => __('Version')]);

        $old = $template->versions()->findOrFail($data['version_id']);
        $version = $template->rollback($old, $request->user());

        return back()->with('success', __('Version :old is back, published as version :version.', ['old' => $old->version, 'version' => $version->version]));
    }

    public function archive(Template $template): RedirectResponse
    {
        $this->authorize('publish', $template);

        $template->archive();

        return back()->with('success', __('Template archived. Its signatures were taken away.'));
    }

    public function assign(TemplateAssignRequest $request, Template $template): RedirectResponse
    {
        $template->assignTo($request->companyId(), $request->validated());

        return back()->with('success', __('Saved who uses this template.'));
    }

    /**
     * The signature as it would be, as HTML for a sandboxed frame. Nothing is saved.
     */
    public function preview(TemplatePreviewRequest $request, SignatureRenderer $renderer, ?Template $template = null): JsonResponse
    {
        $company = $request->company();
        $employee = $request->employee($company);
        $company ??= new Company;
        $content = $template === null ? ['layout' => null, 'settings' => []] : $this->contentFor($request->user(), $template);

        $data = $employee === null
            ? SignatureData::sample($company)
            : SignatureData::fromEmployee($employee, $company, $employee->accounts()->withoutCompanyScope()->whereNot('type', AccountType::SHARED)->value('email'));

        return response()->json([
            'html' => $renderer->render(
                $request->validated('layout') ?? $content['layout'],
                SignatureSettings::fromArray($request->validated('settings') ?? $content['settings'], $company),
                $data,
                $request->validated('locale'),
            ),
            'example' => $employee === null,
        ]);
    }

    /**
     * A soft delete, of a template nobody has; one in use is archived instead.
     */
    public function destroy(Template $template): RedirectResponse
    {
        $this->authorize('delete', $template);

        if ($template->isInUse()) {
            return back()->with('error', __('This template is in use. Take it off first, or archive it.'));
        }

        $template->delete();

        return to_route('templates.index')->with('success', __('Template deleted.'));
    }

    public function restore(Template $template): RedirectResponse
    {
        $this->authorize('delete', $template);

        if (! $template->isShared() && $template->company === null) {
            return back()->with('error', __('The company of this record is deleted.'));
        }

        $template->restore();

        return back()->with('success', __('Template restored.'));
    }

    /**
     * The template as it is now, its row locked, once the page was opened with exactly that: what
     * someone else did meanwhile is never overwritten unseen. Inside a transaction.
     */
    private function seen(Template $template, string $revision): Template
    {
        $template = Template::query()->lockForUpdate()->findOrFail($template->id);

        if ($template->revision() !== $revision) {
            throw ValidationException::withMessages(['revision' => __('This signature changed since you opened the page, so nothing was saved. See the newer one first.')]);
        }

        return $template;
    }

    /**
     * What someone is shown of a template: the draft when they work on it, and what signatures are
     * made of when they only use it.
     *
     * @return array{layout: string, settings: array<string, mixed>}
     */
    private function contentFor(User $user, Template $template): array
    {
        $works = ($user->can('Signature Template Update') && $user->can('update', $template))
            || ($user->can('Signature Template Publish') && $user->can('publish', $template));
        $source = $works ? $template : ($template->currentVersion ?? $template);

        return ['layout' => $source->layout, 'settings' => $source->settings];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        return [
            'name' => $data['name'],
            'layout' => $data['layout'],
            'is_locked' => $data['is_locked'] ?? false,
            'settings' => SignatureSettings::normalize($data['settings']),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function row(User $user, Template $template): array
    {
        $content = $this->contentFor($user, $template);

        return [
            'id' => $template->id,
            'name' => $template->name,
            'layout' => $content['layout'],
            'layout_label' => collect($this->layouts())->firstWhere('value', $content['layout'])['label'] ?? $content['layout'],
            'company' => $template->company?->name,
            'is_shared' => $template->isShared(),
            'is_locked' => $template->is_locked,
            'status' => $template->status->value,
            'status_label' => $template->status->getLabel(),
            'version' => $template->currentVersion?->version,
            'published_at' => $template->currentVersion?->published_at?->format('Y-m-d H:i'),
            // Whoever is shown the published version is not told of a draft.
            'has_unpublished_changes' => $template->draftIs($content['layout'], $content['settings']) && $template->hasUnpublishedChanges(),
        ];
    }

    /**
     * What both forms offer.
     *
     * @return array<string, mixed>
     */
    private function formOptions(): array
    {
        return [
            'layouts' => $this->layouts(),
            'fieldOptions' => [
                ['value' => 'photo', 'label' => __('Photo')],
                ['value' => 'logo', 'label' => __('Company logo')],
                ['value' => 'job_title', 'label' => __('Job title')],
                ['value' => 'department', 'label' => __('Department')],
                ['value' => 'work_phone', 'label' => __('Work phone')],
                ['value' => 'extension', 'label' => __('Extension')],
                ['value' => 'mobile_phone', 'label' => __('Mobile phone')],
                ['value' => 'whatsapp', 'label' => __('WhatsApp')],
                ['value' => 'email', 'label' => __('Email')],
                ['value' => 'website', 'label' => __('Website')],
                ['value' => 'address', 'label' => __('Address')],
                ['value' => 'social', 'label' => __('Social links')],
            ],
            'shapeOptions' => [
                ['value' => 'round', 'label' => __('Round')],
                ['value' => 'square', 'label' => __('Square')],
            ],
            'sizeOptions' => [
                ['value' => 'small', 'label' => __('Small')],
                ['value' => 'normal', 'label' => __('Normal')],
                ['value' => 'large', 'label' => __('Large')],
            ],
            'limits' => ['slogan' => SignatureSettings::MAX_SLOGAN, 'disclaimer' => SignatureSettings::MAX_DISCLAIMER],
            'locales' => collect(config('app.locales'))
                ->map(fn (array $locale, string $code) => ['code' => $code, 'native' => $locale['native'], 'dir' => $locale['dir']])
                ->values()
                ->all(),
        ];
    }

    /**
     * @return list<array{value: string, label: string, description: string}>
     */
    private function layouts(): array
    {
        return [
            ['value' => 'photo-side', 'label' => __('Photo at the side'), 'description' => __('The employee\'s photo beside their details, the company logo below.')],
            ['value' => 'logo-side', 'label' => __('Logo at the side'), 'description' => __('The company logo beside the details, without a photo.')],
            ['value' => 'compact', 'label' => __('Short, text only'), 'description' => __('Two lines without images.')],
        ];
    }

    /**
     * @param  callable(mixed): string  $label
     * @return list<array{value: int, label: string}>
     */
    private function options(Builder $query, callable $label): array
    {
        return $query->get()
            ->map(fn ($record) => ['value' => $record->id, 'label' => $label($record)])
            ->values()
            ->all();
    }
}
