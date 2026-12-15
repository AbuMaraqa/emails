<?php

namespace Modules\Signature\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Modules\Core\Support\CurrentCompany;
use Modules\Signature\Entities\Template;

class TemplateAssignRequest extends FormRequest
{
    private ?int $companyId = null;

    /**
     * The route's `can` middleware checked the permission; everyone may use a shared template.
     */
    public function authorize(): bool
    {
        return $this->user()->can('assign', $this->route('template'));
    }

    /**
     * The company the template is given inside: its own, or for a shared one the current company,
     * the one the page was opened for.
     */
    public function companyId(): int
    {
        return $this->companyId ??= $this->route('template')->company_id ?? app(CurrentCompany::class)->requireConfirmed($this);
    }

    /**
     * Every list is sent whole: what is left out loses the template.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'company' => ['required', 'boolean'],
            'departments' => ['present', 'array', 'max:500'],
            'departments.*' => ['integer', 'distinct', $this->ownRecord(config('employee.table_prefix') . 'departments')],
            'domains' => ['present', 'array', 'max:500'],
            'domains.*' => ['integer', 'distinct', $this->ownRecord(config('mail.table_prefix') . 'domains')],
            'employees' => ['present', 'array', 'max:2000'],
            'employees.*' => ['integer', 'distinct', $this->ownRecord(config('employee.table_prefix') . 'employees')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'company' => __('Company'),
            'departments' => __('Departments'),
            'departments.*' => __('Department'),
            'domains' => __('Domains'),
            'domains.*' => __('Domain'),
            'employees' => __('Employees'),
            'employees.*' => __('Employee'),
        ];
    }

    private function ownRecord(string $table): Exists
    {
        return Rule::exists($table, 'id')->where('company_id', $this->companyId())->withoutTrashed();
    }
}
