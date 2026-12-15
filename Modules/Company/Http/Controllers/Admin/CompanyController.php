<?php

namespace Modules\Company\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Enum;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Company\Entities\Company;
use Modules\Company\Enums\CompanyStatus;
use Modules\Company\Http\Requests\Admin\CompanyRequest;
use Modules\Core\Entities\User;
use Modules\Core\Support\AdminFilter;
use Modules\Core\Support\AdminTable;
use Modules\Core\Support\UploadLimits;
use Modules\Mail\Entities\Account;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class CompanyController extends Controller
{
    /**
     * The Company scope keeps a Company Admin to their own companies.
     */
    public function index(Request $request): Response
    {
        return Inertia::render('Company/Company/Index', [
            'table' => AdminTable::for(Company::query()->with(['translations', 'media'])->withCount('users'))
                ->search(['slug', 'website'])
                ->filters(
                    AdminFilter::exact('status'),
                    AdminFilter::translated('name'),
                    AdminFilter::text('slug'),
                    AdminFilter::boolean('profile_approval_required'),
                    ...AdminFilter::dateRange('created_at'),
                )
                ->sorts('slug', 'status', 'created_at', 'updated_at', 'id')
                ->rows(fn (Company $company) => [
                    'id' => $company->id,
                    'name' => $company->name,
                    'slug' => $company->slug,
                    'website' => $company->website,
                    'logo_url' => $company->getFirstMediaUrl('logo') ?: null,
                    'primary_color' => $company->primary_color,
                    'status' => $company->status->value,
                    'status_label' => $company->status->getLabel(),
                    'users_count' => $company->users_count,
                    'created_at' => $company->created_at?->format('Y-m-d H:i'),
                    'updated_at' => $company->updated_at?->format('Y-m-d H:i'),
                    'can_update' => $request->user()->can('update', $company),
                    'can_change_status' => $request->user()->can('changeStatus', $company),
                    'can_delete' => $request->user()->can('delete', $company),
                ]),
            'statusOptions' => $this->statusOptions(),
        ]);
    }

    public function add(): Response
    {
        $this->authorize('create', Company::class);

        return Inertia::render('Company/Company/Add', [
            'statusOptions' => $this->statusOptions(),
            'locales' => $this->locales(),
            'imageLimits' => UploadLimits::from(CompanyRequest::IMAGE_RULES),
        ]);
    }

    public function store(CompanyRequest $request): RedirectResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($request, $data): void {
            $company = new Company([
                ...$this->attributes($data),
                'status' => $data['status'],
                'created_by' => $request->user()->id,
            ]);
            $company->slug = $data['slug'] ?? $this->slugFor($data);
            $this->fillTranslations($company, $data);
            $company->save();

            $this->saveImages($company, $request, $data);
        });

        return to_route('companies.index')->with('success', __('Company saved successfully.'));
    }

    public function edit(Request $request, Company $company): Response
    {
        $this->authorize('update', $company);

        $company->load(['translations', 'media']);

        return Inertia::render('Company/Company/Edit', [
            'company' => [
                'id' => $company->id,
                'slug' => $company->slug,
                'website' => $company->website,
                'phone' => $company->phone,
                'primary_color' => $company->primary_color,
                'secondary_color' => $company->secondary_color,
                'profile_approval_required' => $company->profile_approval_required,
                'translations' => collect(array_keys(config('app.locales')))
                    ->mapWithKeys(fn (string $locale) => [$locale => [
                        'name' => $company->translate($locale, false)?->name ?? '',
                        'legal_name' => $company->translate($locale, false)?->legal_name ?? '',
                        'address' => $company->translate($locale, false)?->address ?? '',
                        'description' => $company->translate($locale, false)?->description ?? '',
                    ]])
                    ->all(),
            ],
            'logo' => $this->image($company->getFirstMedia('logo')),
            'favicon' => $this->image($company->getFirstMedia('favicon')),
            'signature' => $request->user()->can('Signature Template View List') ? $this->signature($request->user(), $company) : null,
            'locales' => $this->locales(),
            'imageLimits' => UploadLimits::from(CompanyRequest::IMAGE_RULES),
        ]);
    }

    public function update(CompanyRequest $request, Company $company): RedirectResponse
    {
        $this->authorize('update', $company);

        $data = $request->validated();

        DB::transaction(function () use ($request, $company, $data): void {
            $company->fill($this->attributes($data));
            $company->slug = $data['slug'] ?? $company->slug;
            $this->fillTranslations($company, $data);
            $company->save();

            $this->saveImages($company, $request, $data);
        });

        return to_route('companies.index')->with('success', __('Company updated successfully.'));
    }

    /**
     * Activate, deactivate or archive.
     */
    public function status(Request $request, Company $company): RedirectResponse
    {
        $this->authorize('changeStatus', $company);

        $data = $request->validate(['status' => ['required', new Enum(CompanyStatus::class)]], [], ['status' => __('Status')]);

        $company->update(['status' => $data['status']]);

        return back()->with('success', __('Company status changed.'));
    }

    /**
     * A soft delete: the row stays in the database. Refused while the company has domains, counted
     * in every company whatever the admin is working in.
     */
    public function destroy(Company $company): RedirectResponse
    {
        $this->authorize('delete', $company);

        if ($company->domains()->withoutCompanyScope()->exists()) {
            return back()->with('error', __('This company still has domains.'));
        }

        $company->delete();

        return back()->with('success', __('Company deleted successfully.'));
    }

    /**
     * Where the company's signature stands, whatever company the admin is working in. A template
     * they may not open (a shared one before it is published) is as if there were none.
     *
     * @return array{template_id: ?int, is_published: bool, accounts_count: int}
     */
    private function signature(User $user, Company $company): array
    {
        $template = $company->signatureTemplate()->withoutCompanyScope()->first();
        $template = $template !== null && $user->can('view', $template) ? $template : null;

        return [
            'template_id' => $template?->id,
            'is_published' => $template?->isLive() ?? false,
            'accounts_count' => Account::withoutCompanyScope()->where('company_id', $company->id)->whereHas('signatures')->count(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        return collect($data)->only(['website', 'phone', 'primary_color', 'secondary_color', 'profile_approval_required'])->all();
    }

    /**
     * Each language is filled explicitly from the validated input.
     *
     * @param  array<string, mixed>  $data
     */
    private function fillTranslations(Company $company, array $data): void
    {
        foreach (array_keys(config('app.locales')) as $locale) {
            $company->translateOrNew($locale)->fill([
                'name' => $data['translations'][$locale]['name'],
                'legal_name' => $data['translations'][$locale]['legal_name'] ?? null,
                'address' => $data['translations'][$locale]['address'] ?? null,
                'description' => $data['translations'][$locale]['description'] ?? null,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function saveImages(Company $company, CompanyRequest $request, array $data): void
    {
        if ($request->hasFile('logo')) {
            $company->addLogo($request->file('logo'));
        } elseif ($data['remove_logo'] ?? false) {
            $company->clearMediaCollection('logo');
        }

        if ($request->hasFile('favicon')) {
            $company->addFavicon($request->file('favicon'));
        } elseif ($data['remove_favicon'] ?? false) {
            $company->clearMediaCollection('favicon');
        }
    }

    /**
     * A slug from the English name when none was typed, unique among all companies (deleted too).
     *
     * @param  array<string, mixed>  $data
     */
    private function slugFor(array $data): string
    {
        $base = Str::slug((string) ($data['translations']['en']['name'] ?? '')) ?: 'company';
        $slug = $base;

        for ($i = 2; Company::withoutGlobalScopes()->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }

    /**
     * @return list<array{id: int, url: string}>
     */
    private function image(?Media $media): array
    {
        return $media ? [['id' => $media->id, 'url' => $media->getUrl()]] : [];
    }

    /**
     * @return list<array{value: int, label: string}>
     */
    private function statusOptions(): array
    {
        return collect(CompanyStatus::cases())
            ->map(fn (CompanyStatus $status) => ['value' => $status->value, 'label' => $status->getLabel()])
            ->values()
            ->all();
    }

    /**
     * @return list<array{code: string, native: string, dir: string}>
     */
    private function locales(): array
    {
        return collect(config('app.locales'))
            ->map(fn (array $locale, string $code) => ['code' => $code, 'native' => $locale['native'], 'dir' => $locale['dir']])
            ->values()
            ->all();
    }
}
