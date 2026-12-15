<?php

namespace Modules\Signature\Http\Requests\Admin;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Modules\Company\Entities\Company;
use Modules\Core\Support\CurrentCompany;
use Modules\Signature\Entities\Template;
use Modules\Signature\Services\SignatureRenderer;
use Modules\Signature\Support\SignatureSettings;

class TemplateRequest extends FormRequest
{
    /** Template::revision() as the page was opened with it; the controller compares it. */
    protected const REVISION_RULES = ['required', 'string'];

    /**
     * The route's `can` middleware checked the permission; the policy decides on this template
     * (a shared one: Super Admin only).
     */
    public function authorize(): bool
    {
        $template = $this->route('template');

        return $template instanceof Template
            ? $this->user()->can('update', $template)
            : $this->user()->can('create', Template::class);
    }

    /**
     * The colours are saved trimmed and in upper case.
     */
    protected function prepareForValidation(): void
    {
        $settings = $this->input('settings');

        if (! is_array($settings)) {
            return;
        }

        foreach (['primary_color', 'secondary_color', 'text_color'] as $key) {
            if (is_string($settings[$key] ?? null)) {
                $settings[$key] = Str::upper(trim($settings[$key]));
            }
        }

        $this->merge(['settings' => $settings]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $color = 'regex:/^#[0-9A-F]{6}$/D';

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'layout' => ['required', 'string', Rule::in(SignatureRenderer::LAYOUTS)],
            'is_locked' => ['boolean'],
            'settings' => ['required', 'array'],
            // Empty: the company's own colour.
            'settings.primary_color' => ['nullable', 'string', $color],
            'settings.secondary_color' => ['nullable', 'string', $color],
            'settings.text_color' => ['nullable', 'string', $color],
            'settings.show' => ['array'],
            'settings.photo_shape' => ['nullable', Rule::in(SignatureSettings::PHOTO_SHAPES)],
            'settings.name_size' => ['nullable', Rule::in(array_keys(SignatureSettings::NAME_SIZES))],
            'settings.slogan' => ['array'],
            'settings.disclaimer' => ['array'],
            'settings.secondary_name' => ['boolean'],
        ];

        foreach (SignatureSettings::FIELDS as $field) {
            $rules["settings.show.{$field}"] = ['boolean'];
        }

        foreach (array_keys(config('app.locales')) as $locale) {
            $rules["settings.slogan.{$locale}"] = ['nullable', 'string', 'max:'.SignatureSettings::MAX_SLOGAN];
            $rules["settings.disclaimer.{$locale}"] = ['nullable', 'string', 'max:'.SignatureSettings::MAX_DISCLAIMER];
        }

        // Where a template belongs is decided once, when it is made.
        if (! $this->route('template') instanceof Template) {
            $rules['shared'] = ['boolean', $this->mayShare()];
            $rules['company_id'] = ['exclude_if:shared,true', 'required', 'integer', $this->reachedCompany()];
            $rules['assign_to_company'] = ['boolean'];
        } else {
            $rules['revision'] = self::REVISION_RULES;
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $attributes = [
            'name' => __('Name'),
            'layout' => __('Layout'),
            'is_locked' => __('Employees cannot change the signature'),
            'shared' => __('For every company'),
            'company_id' => __('Company'),
            'assign_to_company' => __('Use it for the whole company'),
            'settings' => __('Settings'),
            'settings.primary_color' => __('Primary color'),
            'settings.secondary_color' => __('Secondary color'),
            'settings.text_color' => __('Text color'),
            'settings.photo_shape' => __('Photo shape'),
            'settings.name_size' => __('Name size'),
            'settings.secondary_name' => __('The name in the other language too'),
        ];

        foreach (config('app.locales') as $locale => $info) {
            $attributes["settings.slogan.{$locale}"] = __('Slogan').' ('.$info['native'].')';
            $attributes["settings.disclaimer.{$locale}"] = __('Legal note').' ('.$info['native'].')';
        }

        return $attributes;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'settings.primary_color.regex' => __('Use a colour like #1B2A5E.'),
            'settings.secondary_color.regex' => __('Use a colour like #1B2A5E.'),
            'settings.text_color.regex' => __('Use a colour like #1B2A5E.'),
            'company_id.required' => __('Choose a company first.'),
            'revision.required' => __('Reload the page and try again.'),
        ];
    }

    private function mayShare(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (filter_var($value, FILTER_VALIDATE_BOOLEAN) && ! $this->user()->can('createShared', Template::class)) {
                $fail(__('Only a Super Admin adds a template for every company.'));
            }
        };
    }

    /**
     * A company the user reaches (Company's own scope), and the current one when there is one: the
     * page may have been opened before another tab switched company.
     */
    private function reachedCompany(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! Company::query()->whereKey($value)->exists()) {
                $fail(__('You cannot add records to this company.'));

                return;
            }

            $current = app(CurrentCompany::class)->id();

            if ($current !== null && $current !== (int) $value) {
                $fail(__('The current company changed since you opened this page. Reload the page and try again.'));
            }
        };
    }
}
