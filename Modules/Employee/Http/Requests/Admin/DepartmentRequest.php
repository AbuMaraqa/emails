<?php

namespace Modules\Employee\Http\Requests\Admin;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;
use Modules\Core\Support\CurrentCompany;
use Modules\Employee\Entities\Department;
use Modules\Employee\Enums\DepartmentStatus;

class DepartmentRequest extends FormRequest
{
    /**
     * The route's `can` middleware checked the permission; the policy decides on this department.
     */
    public function authorize(): bool
    {
        $department = $this->route('department');

        return $department instanceof Department
            ? $this->user()->can('update', $department)
            : $this->user()->can('create', Department::class);
    }

    /**
     * A new department goes into the current company: without one (a Super Admin in "All
     * companies") the admin is asked to pick one first, and a page opened for another company is
     * refused; nothing else is checked then.
     */
    protected function prepareForValidation(): void
    {
        if (! $this->route('department') instanceof Department) {
            app(CurrentCompany::class)->requireConfirmed($this);
        }

        foreach (array_keys(config('app.locales')) as $locale) {
            $name = $this->input("translations.{$locale}.name");

            if (is_string($name)) {
                $this->merge(['translations' => array_replace_recursive((array) $this->input('translations'), [$locale => ['name' => trim($name)]])]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [
            'status' => ['required', new Enum(DepartmentStatus::class)],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
        ];

        foreach (array_keys(config('app.locales')) as $locale) {
            $rules["translations.{$locale}.name"] = ['required', 'string', 'max:255', $this->uniqueName($locale)];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $attributes = [
            'status' => __('Status'),
            'sort_order' => __('Order'),
        ];

        foreach (config('app.locales') as $locale => $info) {
            $attributes["translations.{$locale}.name"] = __('Name').' ('.$info['native'].')';
        }

        return $attributes;
    }

    /**
     * One name per language inside a company: the CSV import finds a department by its name.
     */
    private function uniqueName(string $locale): Closure
    {
        $department = $this->route('department');
        $companyId = $department instanceof Department ? $department->company_id : app(CurrentCompany::class)->id();

        return function (string $attribute, mixed $value, Closure $fail) use ($department, $companyId, $locale): void {
            $taken = Department::withoutCompanyScope()
                ->where('company_id', $companyId)
                ->when($department instanceof Department, fn ($query) => $query->whereKeyNot($department->id))
                ->whereTranslation('name', (string) $value, $locale)
                ->exists();

            if ($taken) {
                $fail(__('This company already has a department with this name.'));
            }
        };
    }
}
