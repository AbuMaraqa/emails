<?php

namespace Modules\Employee\Http\Requests\Admin;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Enum;
use Modules\Core\Support\CurrentCompany;
use Modules\Employee\Entities\Employee;
use Modules\Employee\Enums\EmployeeStatus;
use Modules\Employee\Enums\SocialPlatform;

class EmployeeRequest extends FormRequest
{
    /** The form checks a chosen file with the same limits (UploadLimits). */
    public const PHOTO_RULES = ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp', 'max:5120', 'dimensions:min_width=200,min_height=200,max_width=6000,max_height=6000'];

    /** The most links one employee keeps. */
    public const MAX_LINKS = 10;

    /**
     * The route's `can` middleware checked the permission; the policy decides on this employee.
     */
    public function authorize(): bool
    {
        $employee = $this->route('employee');

        return $employee instanceof Employee
            ? $this->user()->can('update', $employee)
            : $this->user()->can('create', Employee::class);
    }

    /**
     * A new employee goes into the current company: without one (a Super Admin in "All
     * companies") the admin is asked to pick one first, and a page opened for another company is
     * refused; nothing else is checked then.
     * Texts are saved trimmed; the employee number in capitals.
     */
    protected function prepareForValidation(): void
    {
        if (! $this->route('employee') instanceof Employee) {
            app(CurrentCompany::class)->requireConfirmed($this);
        }

        $this->trimTexts();
    }

    protected function trimTexts(): void
    {
        foreach (['employee_number', 'work_phone', 'mobile_phone', 'extension', 'website'] as $key) {
            if (is_string($this->input($key))) {
                $value = trim($this->input($key));
                $this->merge([$key => $key === 'employee_number' ? Str::upper($value) : $value]);
            }
        }

        if (is_array($this->input('social_links'))) {
            $this->merge(['social_links' => array_map(
                fn ($link) => is_array($link) && is_string($link['url'] ?? null) ? [...$link, 'url' => trim($link['url'])] : $link,
                $this->input('social_links'),
            )]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $companyId = $this->companyId();

        $rules = [
            // Only a department of the employee's own company (the current one for a new employee).
            'department_id' => ['nullable', 'integer', CurrentCompany::exists(config('employee.table_prefix') . 'departments')->where('company_id', $companyId)->withoutTrashed()],
            // Unique inside the company, deleted employees included (the column is unique).
            'employee_number' => [
                'nullable',
                'string',
                'max:50',
                'regex:/^[A-Za-z0-9._\/-]+$/',
                $this->uniqueNumber($companyId),
            ],
            'work_phone' => ['nullable', 'string', 'regex:/^[0-9+\-\s()]{6,20}$/'],
            'mobile_phone' => ['nullable', 'string', 'regex:/^[0-9+\-\s()]{6,20}$/'],
            'extension' => ['nullable', 'string', 'regex:/^[0-9]{1,10}$/'],
            'website' => ['nullable', 'url:http,https', 'max:255'],
            'status' => ['required', new Enum(EmployeeStatus::class)],
            'social_links' => ['nullable', 'array', 'max:'.self::MAX_LINKS],
            'social_links.*.platform' => ['required', new Enum(SocialPlatform::class)],
            'social_links.*.url' => ['required', 'string', 'max:2048', 'url:https', 'starts_with:https://'],
            'photo' => self::PHOTO_RULES,
            'remove_photo' => ['boolean'],
        ];

        foreach (array_keys(config('app.locales')) as $locale) {
            $rules["translations.{$locale}.first_name"] = ['required', 'string', 'max:255'];
            $rules["translations.{$locale}.last_name"] = ['required', 'string', 'max:255'];
            $rules["translations.{$locale}.job_title"] = ['nullable', 'string', 'max:255'];
            $rules["translations.{$locale}.work_location"] = ['nullable', 'string', 'max:255'];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $attributes = [
            'department_id' => __('Department'),
            'employee_number' => __('Employee number'),
            'work_phone' => __('Work phone'),
            'mobile_phone' => __('Mobile phone'),
            'extension' => __('Extension'),
            'website' => __('Website'),
            'status' => __('Status'),
            'social_links' => __('Links'),
            'social_links.*.platform' => __('Platform'),
            'social_links.*.url' => __('Link'),
            'photo' => __('Photo'),
        ];

        foreach (config('app.locales') as $locale => $info) {
            $attributes["translations.{$locale}.first_name"] = __('First name').' ('.$info['native'].')';
            $attributes["translations.{$locale}.last_name"] = __('Last name').' ('.$info['native'].')';
            $attributes["translations.{$locale}.job_title"] = __('Job title').' ('.$info['native'].')';
            $attributes["translations.{$locale}.work_location"] = __('Work location').' ('.$info['native'].')';
        }

        return $attributes;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'work_phone.regex' => __('Use numbers, spaces and + - ( ) only, 6 to 20 characters.'),
            'mobile_phone.regex' => __('Use numbers, spaces and + - ( ) only, 6 to 20 characters.'),
            'extension.regex' => __('Use numbers only, up to 10 digits.'),
            'employee_number.regex' => __('Use English letters, numbers, dots, dashes and slashes only.'),
            'social_links.*.url.url' => __('Write a full link that starts with https://.'),
            'social_links.*.url.starts_with' => __('Write a full link that starts with https://.'),
            'photo.dimensions' => __('The photo must be at least 200 × 200 pixels and at most 6000 × 6000.'),
        ];
    }

    /**
     * One employee per number in a company; a deleted one is named as such, they can be restored.
     */
    private function uniqueNumber(?int $companyId): Closure
    {
        $employee = $this->route('employee');

        return function (string $attribute, mixed $value, Closure $fail) use ($employee, $companyId): void {
            $taken = Employee::withoutCompanyScope()
                ->withTrashed()
                ->where('company_id', $companyId)
                ->where('employee_number', (string) $value)
                ->when($employee instanceof Employee, fn ($query) => $query->whereKeyNot($employee->id))
                ->first();

            if ($taken !== null) {
                $fail($taken->trashed()
                    ? __('This employee number belongs to a deleted employee. Show the deleted ones in the list to restore them.')
                    : __('This employee number is already used in this company.'));
            }
        };
    }

    /**
     * The employee's company: theirs when editing, the current one for a new employee.
     */
    private function companyId(): ?int
    {
        $employee = $this->route('employee');

        return $employee instanceof Employee ? $employee->company_id : app(CurrentCompany::class)->id();
    }
}
