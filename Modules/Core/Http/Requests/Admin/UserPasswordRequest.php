<?php

namespace Modules\Core\Http\Requests\Admin;

use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rules\Password;

class UserPasswordRequest extends FormRequest
{
    /**
     * The route's `can` middleware checked the permission; the policy decides on this account
     * before any validation message is shown (another company's account is a 404, one shared with
     * another company a 403).
     */
    public function authorize(): Response
    {
        return Gate::inspect('manageAccount', $this->route('user'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'password' => ['required', 'string', 'max:255', Password::default()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'password' => __('Password'),
        ];
    }
}
