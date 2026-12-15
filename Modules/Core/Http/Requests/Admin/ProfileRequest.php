<?php

namespace Modules\Core\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileRequest extends FormRequest
{
    /** The form checks a chosen file with the same limits (UploadLimits). */
    public const AVATAR_RULES = ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp', 'max:2048'];

    public function authorize(): bool
    {
        return true; // a signed-in staff user edits their own profile
    }

    /**
     * The e-mail is the sign-in name: it is changed from the users page, not here.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'locale' => ['required', Rule::in(array_keys(config('app.locales')))],
            'avatar' => self::AVATAR_RULES,
            'remove_avatar' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => __('Name'),
            'locale' => __('Language'),
            'avatar' => __('Avatar'),
        ];
    }
}
