<?php

namespace Modules\Mail\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Modules\Mail\Entities\Domain;

class DomainRequest extends FormRequest
{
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
        $domain = $this->route('domain');

        return [
            // The name column is unique among deleted domains too.
            'name' => [
                'required',
                'string',
                'max:253',
                'regex:/^(?!-)([a-z0-9-]{1,63}\.)+[a-z]{2,63}$/',
                'not_regex:/(^|\.)-|-\./',
                Rule::unique(config('mail.table_prefix') . 'domains', 'name')->ignore($domain instanceof Domain ? $domain->id : null),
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
