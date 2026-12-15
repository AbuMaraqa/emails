<?php

namespace Modules\Employee\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Support\AdminFilter;
use Modules\Core\Support\AdminTable;
use Modules\Core\Support\CurrentCompany;
use Modules\Employee\Entities\Department;
use Modules\Employee\Enums\DepartmentStatus;
use Modules\Employee\Http\Requests\Admin\DepartmentRequest;

class DepartmentController extends Controller
{
    /**
     * The company scope keeps everyone to the current company's departments (a Super Admin in
     * "All companies" sees every company's, with the company column).
     */
    public function index(Request $request): Response
    {
        return Inertia::render('Employee/Department/Index', [
            'table' => AdminTable::for(Department::query()->with(['translations', 'company.translations'])->withCount('employees'))
                ->search()
                ->filters(
                    AdminFilter::exact('status'),
                    AdminFilter::translated('name'),
                    ...AdminFilter::dateRange('created_at'),
                )
                ->sorts('sort_order', 'status', 'created_at', 'updated_at', 'id')
                ->defaultSort('sort_order')
                ->tieBreaker('id')
                ->rows(fn (Department $department) => [
                    'id' => $department->id,
                    'name' => $department->name,
                    'company' => $department->company?->name,
                    'status' => $department->status->value,
                    'status_label' => $department->status->getLabel(),
                    'sort_order' => $department->sort_order,
                    'employees_count' => $department->employees_count,
                    'created_at' => $department->created_at?->format('Y-m-d H:i'),
                    'updated_at' => $department->updated_at?->format('Y-m-d H:i'),
                    'can_update' => $request->user()->can('update', $department),
                    'can_delete' => $request->user()->can('delete', $department),
                ]),
            'statusOptions' => $this->statusOptions(),
            'allCompanies' => app(CurrentCompany::class)->id() === null,
        ]);
    }

    public function add(): Response
    {
        $this->authorize('create', Department::class);

        return Inertia::render('Employee/Department/Add', [
            'statusOptions' => $this->statusOptions(),
            'locales' => $this->locales(),
        ]);
    }

    public function store(DepartmentRequest $request): RedirectResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($request, $data): void {
            $department = new Department([
                'company_id' => app(CurrentCompany::class)->require(),
                'status' => $data['status'],
                'sort_order' => $data['sort_order'] ?? 0,
                'created_by' => $request->user()->id,
            ]);
            $this->fillTranslations($department, $data);
            $department->save();
        });

        return to_route('departments.index')->with('success', __('Department saved successfully.'));
    }

    public function edit(Department $department): Response
    {
        $this->authorize('update', $department);

        $department->load('translations');

        return Inertia::render('Employee/Department/Edit', [
            'department' => [
                'id' => $department->id,
                'status' => $department->status->value,
                'sort_order' => $department->sort_order,
                'translations' => collect(array_keys(config('app.locales')))
                    ->mapWithKeys(fn (string $locale) => [$locale => [
                        'name' => $department->translate($locale, false)?->name ?? '',
                    ]])
                    ->all(),
            ],
            'statusOptions' => $this->statusOptions(),
            'locales' => $this->locales(),
        ]);
    }

    public function update(DepartmentRequest $request, Department $department): RedirectResponse
    {
        $this->authorize('update', $department);

        $data = $request->validated();

        DB::transaction(function () use ($department, $data): void {
            $department->fill([
                'status' => $data['status'],
                'sort_order' => $data['sort_order'] ?? 0,
            ]);
            $this->fillTranslations($department, $data);
            $department->save();
        });

        return to_route('departments.index')->with('success', __('Department updated successfully.'));
    }

    /**
     * A soft delete: the row stays in the database. Refused while employees are in it.
     */
    public function destroy(Department $department): RedirectResponse
    {
        $this->authorize('delete', $department);

        if ($department->employees()->withoutCompanyScope()->exists()) {
            return back()->with('error', __('This department still has employees.'));
        }

        $department->delete();

        return back()->with('success', __('Department deleted successfully.'));
    }

    /**
     * Each language is filled explicitly from the validated input.
     *
     * @param  array<string, mixed>  $data
     */
    private function fillTranslations(Department $department, array $data): void
    {
        foreach (array_keys(config('app.locales')) as $locale) {
            $department->translateOrNew($locale)->fill([
                'name' => $data['translations'][$locale]['name'],
            ]);
        }
    }

    /**
     * @return list<array{value: int, label: string}>
     */
    private function statusOptions(): array
    {
        return collect(DepartmentStatus::cases())
            ->map(fn (DepartmentStatus $status) => ['value' => $status->value, 'label' => $status->getLabel()])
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
