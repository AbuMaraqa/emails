<?php

namespace Modules\Company\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Modules\Company\Entities\Company;
use Modules\Company\Enums\CompanyStatus;

class CompanyRequest extends FormRequest
{
    /** The logo and the favicon. The form checks a chosen file with the same limits (UploadLimits). */
    public const IMAGE_RULES = ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp', 'max:2048', 'dimensions:max_width=4000,max_height=4000'];

    /**
     * The route's `can` middleware checked the permission; the policy decides on this company
     * (a new one: Super Admin only).
     */
    public function authorize(): bool
    {
        $company = $this->route('company');

        return $company instanceof Company
            ? $this->user()->can('update', $company)
            : $this->user()->can('create', Company::class);
    }

    /**
     * The slug and colours are saved trimmed, the slug in lower case and the colours in upper case.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('slug'))) {
            $this->merge(['slug' => Str::lower(trim($this->input('slug')))]);
        }

        foreach (['primary_color', 'secondary_color'] as $key) {
            if (is_string($this->input($key))) {
                $this->merge([$key => Str::upper(trim($this->input($key)))]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $company = $this->route('company');

        $rules = [
            // The slug column is unique among deleted companies too.
            'slug' => ['nullable', 'string', 'max:100', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique(config('company.table_prefix') . 'companies', 'slug')->ignore($company instanceof Company ? $company->id : null)],
            'website' => ['nullable', 'url:http,https', 'max:255'],
            'phone' => ['nullable', 'string', 'regex:/^[0-9+\-\s()]{6,20}$/'],
            'primary_color' => ['required', 'regex:/^#[0-9A-F]{6}$/'],
            'secondary_color' => ['required', 'regex:/^#[0-9A-F]{6}$/'],
            'profile_approval_required' => ['required', 'boolean'],
            'logo' => self::IMAGE_RULES,
            'favicon' => self::IMAGE_RULES,
            'remove_logo' => ['boolean'],
            'remove_favicon' => ['boolean'],
        ];

        // A new company's status is chosen here; afterwards only through activate/deactivate/archive.
        if (! $company instanceof Company) {
            $rules['status'] = ['required', new Enum(CompanyStatus::class)];
        }

        foreach (array_keys(config('app.locales')) as $locale) {
            $rules["translations.{$locale}.name"] = ['required', 'string', 'max:255'];
            $rules["translations.{$locale}.legal_name"] = ['nullable', 'string', 'max:255'];
            $rules["translations.{$locale}.address"] = ['nullable', 'string', 'max:255'];
            $rules["translations.{$locale}.description"] = ['nullable', 'string', 'max:5000'];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $attributes = [
            'slug' => __('Slug'),
            'website' => __('Website'),
            'phone' => __('Phone'),
            'primary_color' => __('Primary color'),
            'secondary_color' => __('Secondary color'),
            'profile_approval_required' => __('Profile changes need approval'),
            'logo' => __('Logo'),
            'favicon' => __('Favicon'),
            'status' => __('Status'),
        ];

        foreach (config('app.locales') as $locale => $info) {
            $attributes["translations.{$locale}.name"] = __('Name').' ('.$info['native'].')';
            $attributes["translations.{$locale}.legal_name"] = __('Legal name').' ('.$info['native'].')';
            $attributes["translations.{$locale}.address"] = __('Address').' ('.$info['native'].')';
            $attributes["translations.{$locale}.description"] = __('Description').' ('.$info['native'].')';
        }

        return $attributes;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'primary_color.regex' => __('Use a colour like #1B2A5E.'),
            'secondary_color.regex' => __('Use a colour like #1B2A5E.'),
            'slug.regex' => __('Use small English letters, numbers and dashes only.'),
        ];
    }
}
