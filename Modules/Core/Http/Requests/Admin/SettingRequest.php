<?php

namespace Modules\Core\Http\Requests\Admin;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Core\Support\DashboardTheme;

class SettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the route's `can` middleware decides
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'site_name' => ['required', 'string', 'max:255'],
            'panel_color' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/', function (string $attribute, mixed $value, Closure $fail): void {
                if (is_string($value) && DashboardTheme::isValid($value) && ! DashboardTheme::isReadable($value)) {
                    $fail(__('This color is too light: white text on buttons would be hard to read.'));
                }
            }],
            'default_locale' => ['required', 'string', Rule::in(array_keys(config('app.locales')))],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'site_name' => __('Site Name'),
            'panel_color' => __('Panel color'),
            'default_locale' => __('Default language'),
        ];
    }
}
