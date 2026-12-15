<?php

namespace Modules\Signature\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Company\Entities\Company;
use Modules\Core\Support\CurrentCompany;
use Modules\Employee\Entities\Employee;
use Modules\Signature\Entities\Template;
use Modules\Signature\Services\SignatureRenderer;

/**
 * What to draw while the designer is open. The settings are not judged here: the form does that, and
 * a value half typed falls back to its default (SignatureSettings).
 */
class TemplatePreviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        $template = $this->route('template');

        return $template instanceof Template
            ? $this->user()->can('view', $template)
            : $this->user()->can('create', Template::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'locale' => ['required', Rule::in(array_keys(config('app.locales')))],
            'layout' => [$this->route('template') instanceof Template ? 'nullable' : 'required', Rule::in(SignatureRenderer::LAYOUTS)],
            'settings' => ['nullable', 'array'],
            'company_id' => ['nullable', 'integer'],
            'employee_id' => ['nullable', 'integer'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'locale' => __('Language'),
            'layout' => __('Layout'),
            'settings' => __('Settings'),
            'company_id' => __('Company'),
            'employee_id' => __('Employee'),
        ];
    }

    /**
     * Whose signature is shown: the template's company, or for a shared or a new one the company
     * sent, else the current one. Null (a Super Admin in "All companies"): an example company.
     */
    public function company(): ?Company
    {
        $template = $this->route('template');
        $id = $template instanceof Template && ! $template->isShared()
            ? $template->company_id
            : ($this->validated('company_id') ?? app(CurrentCompany::class)->id());

        if ($id === null) {
            return null;
        }

        // Company's own scope: another company's id is answered as one that does not exist.
        return Company::query()->with(['translations', 'media'])->find($id)
            ?? throw ValidationException::withMessages(['company_id' => __('validation.exists', ['attribute' => __('Company')])]);
    }

    /**
     * The chosen employee of that company, or null for the example.
     */
    public function employee(?Company $company): ?Employee
    {
        $id = $this->validated('employee_id');

        if ($id === null) {
            return null;
        }

        return ($company === null ? null : Employee::forCompany($company->id)->find($id))
            ?? throw ValidationException::withMessages(['employee_id' => __('validation.exists', ['attribute' => __('Employee')])]);
    }
}
