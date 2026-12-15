<?php

namespace Modules\Mail\Http\Requests\Admin;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Modules\Core\Support\CurrentCompany;
use Modules\Core\Traits\ChecksLiveFields;
use Modules\Mail\Entities\Account;
use Modules\Mail\Entities\Domain;

class DomainRequest extends FormRequest
{
    use ChecksLiveFields;

    /**
     * The route's `can` middleware checked the permission; the policy decides (domains are a
     * Super Admin's only).
     */
    public function authorize(): bool
    {
        $domain = $this->route('domain');

        return $domain instanceof Domain
            ? $this->user()->can('update', $domain)
            : $this->user()->can('create', Domain::class);
    }

    /**
     * The name and the DKIM selector are saved trimmed and in lower case.
     */
    protected function prepareForValidation(): void
    {
        foreach (['name', 'dkim_selector'] as $key) {
            if (is_string($this->input($key))) {
                $this->merge([$key => Str::lower(trim($this->input($key)))]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // The name column is unique among deleted domains too.
            'name' => [
                'required',
                'string',
                'max:253',
                'regex:/^(?!-)([a-z0-9-]{1,63}\.)+[a-z]{2,63}$/',
                'not_regex:/(^|\.)-|-\./',
                $this->uniqueName(),
            ],
            'company_id' => [
                'required',
                'integer',
                Rule::exists(config('company.table_prefix') . 'companies', 'id')->withoutTrashed(),
            ],
            'dkim_selector' => ['nullable', 'string', 'max:63', 'regex:/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)*$/'],
            'active' => ['required', 'boolean'],
        ];
    }

    /**
     * One record per name, deleted domains included; a deleted one the admin reaches can be restored.
     */
    private function uniqueName(): Closure
    {
        $domain = $this->route('domain');

        return function (string $attribute, mixed $value, Closure $fail) use ($domain): void {
            $taken = Domain::withoutCompanyScope()
                ->withTrashed()
                ->where('name', (string) $value)
                ->when($domain instanceof Domain, fn ($query) => $query->whereKeyNot($domain->id))
                ->first();

            if ($taken !== null) {
                $fail($taken->trashed() && app(CurrentCompany::class)->reaches($taken->company_id)
                    ? __('This domain is among the deleted domains. Show the deleted ones in the list to restore it.')
                    : __('This domain is already recorded.'));
            }
        };
    }

    /**
     * A domain with mail accounts keeps its company and its name: each account belongs to the
     * domain's company and its address is made of the domain's name. Deleted records do not count.
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $domain = $this->route('domain');

                if (! $domain instanceof Domain || $validator->errors()->isNotEmpty()) {
                    return;
                }

                $moving = $this->isChecking('company_id') && (int) $this->input('company_id') !== $domain->company_id;
                $renaming = $this->isChecking('name') && $this->input('name') !== $domain->name;

                if ((! $moving && ! $renaming) || Account::withoutCompanyScope()->where('domain_id', $domain->id)->doesntExist()) {
                    return;
                }

                if ($moving) {
                    $validator->errors()->add('company_id', __('This domain has mail accounts, so it cannot move to another company. Delete its account records first.'));
                }

                if ($renaming) {
                    $validator->errors()->add('name', __('This domain has mail accounts, so its name cannot change. Delete its account records first.'));
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => __('Domain name'),
            'company_id' => __('Company'),
            'dkim_selector' => __('DKIM selector'),
            'active' => __('Active'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.regex' => __('Write the domain only, like example.com, without http:// or a slash.'),
            'name.not_regex' => __('Write the domain only, like example.com, without http:// or a slash.'),
            'dkim_selector.regex' => __('Use small English letters, numbers, dots and dashes only.'),
        ];
    }
}
