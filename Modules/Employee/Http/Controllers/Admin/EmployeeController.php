<?php

namespace Modules\Employee\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Support\AdminFilter;
use Modules\Core\Support\AdminTable;
use Modules\Core\Support\CurrentCompany;
use Modules\Employee\Entities\Department;
use Modules\Employee\Entities\Employee;
use Modules\Employee\Entities\SocialLink;
use Modules\Employee\Enums\EmployeeStatus;
use Modules\Employee\Enums\SocialPlatform;
use Modules\Employee\Http\Requests\Admin\EmployeeRequest;
use Spatie\QueryBuilder\AllowedFilter;

class EmployeeController extends Controller
{
    /**
     * The company scope keeps everyone to the current company's employees (a Super Admin in
     * "All companies" sees every company's, with the company column).
     */
    public function index(Request $request): Response
    {
        return Inertia::render('Employee/Employee/Index', [
            'table' => AdminTable::for(Employee::query()->with(['translations', 'department.translations', 'company.translations', 'media']))
                ->filters(
                    $this->nameFilter('search', ['employee_number', 'work_phone', 'mobile_phone', 'extension']),
                    $this->nameFilter('name'),
                    AdminFilter::exact('status'),
                    AdminFilter::exact('department', 'department_id'),
                    AdminFilter::text('employee_number'),
                    ...AdminFilter::dateRange('created_at'),
                )
                ->sorts('employee_number', 'status', 'created_at', 'updated_at', 'id')
                ->rows(fn (Employee $employee) => [
                    'id' => $employee->id,
                    'name' => $employee->fullName(),
                    'photo_url' => $employee->photoUrl('thumb'),
                    'employee_number' => $employee->employee_number,
                    'job_title' => $employee->job_title,
                    'department' => $employee->department?->name,
                    'company' => $employee->company?->name,
                    'work_phone' => $employee->work_phone,
                    'mobile_phone' => $employee->mobile_phone,
                    'extension' => $employee->extension,
                    'status' => $employee->status->value,
                    'status_label' => $employee->status->getLabel(),
                    'created_at' => $employee->created_at?->format('Y-m-d H:i'),
                    'updated_at' => $employee->updated_at?->format('Y-m-d H:i'),
                    'can_update' => $request->user()->can('update', $employee),
                    'can_delete' => $request->user()->can('delete', $employee),
                ]),
            'statusOptions' => $this->statusOptions(),
            'departmentOptions' => $this->departmentOptions(),
            'allCompanies' => app(CurrentCompany::class)->id() === null,
        ]);
    }

    public function add(): Response
    {
        $this->authorize('create', Employee::class);

        return Inertia::render('Employee/Employee/Add', [
            ...$this->formOptions(app(CurrentCompany::class)->id()),
        ]);
    }

    public function store(EmployeeRequest $request): RedirectResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($request, $data): void {
            $employee = new Employee([
                ...$this->attributes($data),
                'company_id' => app(CurrentCompany::class)->require(),
                'status' => $data['status'],
                'created_by' => $request->user()->id,
            ]);
            $this->fillTranslations($employee, $data);
            $employee->save();

            $this->saveLinks($employee, $data);
            $this->savePhoto($employee, $request, $data);
        });

        return to_route('employees.index')->with('success', __('Employee saved successfully.'));
    }

    public function edit(Employee $employee): Response
    {
        $this->authorize('update', $employee);

        $employee->load(['translations', 'socialLinks', 'media']);

        return Inertia::render('Employee/Employee/Edit', [
            'employee' => [
                'id' => $employee->id,
                'name' => $employee->fullName(),
                'department_id' => $employee->department_id,
                'employee_number' => $employee->employee_number,
                'work_phone' => $employee->work_phone,
                'mobile_phone' => $employee->mobile_phone,
                'extension' => $employee->extension,
                'website' => $employee->website,
                'status' => $employee->status->value,
                'translations' => collect(array_keys(config('app.locales')))
                    ->mapWithKeys(fn (string $locale) => [$locale => [
                        'first_name' => $employee->translate($locale, false)?->first_name ?? '',
                        'last_name' => $employee->translate($locale, false)?->last_name ?? '',
                        'job_title' => $employee->translate($locale, false)?->job_title ?? '',
                        'work_location' => $employee->translate($locale, false)?->work_location ?? '',
                    ]])
                    ->all(),
                'social_links' => $employee->socialLinks
                    ->map(fn (SocialLink $link) => ['platform' => $link->platform->value, 'url' => $link->url])
                    ->values()
                    ->all(),
            ],
            'photo' => ($url = $employee->photoUrl('original')) ? [['id' => $employee->getFirstMedia('photo')->id, 'url' => $url]] : [],
            ...$this->formOptions($employee->company_id),
        ]);
    }

    public function update(EmployeeRequest $request, Employee $employee): RedirectResponse
    {
        $this->authorize('update', $employee);

        $data = $request->validated();

        DB::transaction(function () use ($request, $employee, $data): void {
            $employee->fill([
                ...$this->attributes($data),
                'status' => $data['status'],
            ]);
            $this->fillTranslations($employee, $data);
            $employee->save();

            $this->saveLinks($employee, $data);
            $this->savePhoto($employee, $request, $data);
        });

        return to_route('employees.index')->with('success', __('Employee updated successfully.'));
    }

    /**
     * A soft delete: the row and the photo stay.
     */
    public function destroy(Employee $employee): RedirectResponse
    {
        $this->authorize('delete', $employee);

        $employee->delete();

        return back()->with('success', __('Employee deleted successfully.'));
    }

    /**
     * Matches the first or last name in any language, and the given plain columns.
     *
     * @param  list<string>  $columns
     */
    private function nameFilter(string $name, array $columns = []): AllowedFilter
    {
        return AllowedFilter::callback($name, function (Builder $query, mixed $value) use ($columns): void {
            $term = AdminFilter::likeTerm($value);

            $query->where(function (Builder $query) use ($columns, $term): void {
                foreach ($columns as $column) {
                    $query->orWhereLike($column, $term);
                }

                $query->orWhereHas('translations', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                    ->whereLike('first_name', $term)
                    ->orWhereLike('last_name', $term)
                    ->orWhereRaw("CONCAT(first_name, ' ', last_name) LIKE ?", [$term])));
            });
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        return [
            'department_id' => $data['department_id'] ?? null,
            'employee_number' => ($data['employee_number'] ?? null) ?: null,
            'work_phone' => ($data['work_phone'] ?? null) ?: null,
            'mobile_phone' => ($data['mobile_phone'] ?? null) ?: null,
            'extension' => ($data['extension'] ?? null) ?: null,
            'website' => ($data['website'] ?? null) ?: null,
        ];
    }

    /**
     * Each language is filled explicitly from the validated input.
     *
     * @param  array<string, mixed>  $data
     */
    private function fillTranslations(Employee $employee, array $data): void
    {
        foreach (array_keys(config('app.locales')) as $locale) {
            $employee->translateOrNew($locale)->fill([
                'first_name' => $data['translations'][$locale]['first_name'],
                'last_name' => $data['translations'][$locale]['last_name'],
                'job_title' => ($data['translations'][$locale]['job_title'] ?? null) ?: null,
                'work_location' => ($data['translations'][$locale]['work_location'] ?? null) ?: null,
            ]);
        }
    }

    /**
     * The links in the order they were given; the form always sends the whole list.
     *
     * @param  array<string, mixed>  $data
     */
    private function saveLinks(Employee $employee, array $data): void
    {
        $employee->socialLinks()->delete();

        foreach (array_values($data['social_links'] ?? []) as $index => $link) {
            $employee->socialLinks()->create([
                'platform' => $link['platform'],
                'url' => $link['url'],
                'sort_order' => $index,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function savePhoto(Employee $employee, EmployeeRequest $request, array $data): void
    {
        if ($request->hasFile('photo')) {
            $employee->addPhoto($request->file('photo'));
        } elseif ($data['remove_photo'] ?? false) {
            $employee->clearMediaCollection('photo');
        }
    }

    /**
     * What the form offers: the departments of the employee's company (the current one for a new
     * employee), the statuses and the link platforms.
     *
     * @return array<string, mixed>
     */
    private function formOptions(?int $companyId): array
    {
        return [
            'departmentOptions' => $companyId === null ? [] : $this->departmentOptions($companyId),
            'statusOptions' => $this->statusOptions(),
            'platformOptions' => collect(SocialPlatform::cases())
                ->map(fn (SocialPlatform $platform) => ['value' => $platform->value, 'label' => $platform->getLabel()])
                ->values()
                ->all(),
            'locales' => collect(config('app.locales'))
                ->map(fn (array $locale, string $code) => ['code' => $code, 'native' => $locale['native'], 'dir' => $locale['dir']])
                ->values()
                ->all(),
        ];
    }

    /**
     * The departments the user reaches (the company scope), or those of one company, by order.
     *
     * @return list<array{value: int, label: string}>
     */
    private function departmentOptions(?int $companyId = null): array
    {
        return Department::query()
            ->with('translations')
            ->when($companyId !== null, fn ($query) => $query->where('company_id', $companyId))
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (Department $department) => ['value' => $department->id, 'label' => (string) $department->name])
            ->values()
            ->all();
    }

    /**
     * @return list<array{value: int, label: string}>
     */
    private function statusOptions(): array
    {
        return collect(EmployeeStatus::cases())
            ->map(fn (EmployeeStatus $status) => ['value' => $status->value, 'label' => $status->getLabel()])
            ->values()
            ->all();
    }
}
