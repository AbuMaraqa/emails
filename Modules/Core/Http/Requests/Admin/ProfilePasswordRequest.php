<?php

namespace Modules\Core\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class ProfilePasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // a signed-in staff user changes their own password
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Never answered by a live check: that would be guessing the password without saving.
            'current_password' => ['required', 'string', ...($this->isPrecognitive() ? [] : ['current_password:web'])],
            'password' => ['required', 'string', Password::default(), 'max:255', 'confirmed'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'current_password' => __('Current Password'),
            'password' => __('New Password'),
        ];
    }
}
