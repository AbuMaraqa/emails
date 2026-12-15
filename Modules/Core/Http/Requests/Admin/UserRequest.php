<?php

namespace Modules\Core\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Validator;
use Modules\Core\Entities\User;
use Modules\Core\Enums\UserRole;
use Modules\Core\Enums\UserStatus;
use Spatie\Permission\Models\Role;

class UserRequest extends FormRequest
{
    /**
     * The route's `can` middleware checked the permission; editing a Super Admin also needs the
     * policy, before any validation message can say something about that account.
     */
    public function authorize(): bool
    {
        $user = $this->route('user');

        return ! $user instanceof User || $this->user()->can('update', $user);
    }

    /**
     * Login compares the e-mail trimmed and in lower case: it is saved the same way.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower(trim($this->input('email')))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $user = $this->route('user');

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user instanceof User ? $user->id : null)],
            'password' => [$user ? 'prohibited' : 'required', 'string', 'min:8', 'max:255'],
            'status' => ['required', new Enum(UserStatus::class)],
            'locale' => ['required', Rule::in(array_keys(config('app.locales')))],
            // One role per user. Rule::in compares the exact stored name: MySQL's `exists` ignores case ("super admin").
            'role' => ['bail', 'required', 'string', Rule::in(Role::query()->where('guard_name', 'web')->pluck('name')->all())],
        ];
    }

    /**
     * The chosen role as stored, once `role` passed validation.
     */
    public function assignedRole(): Role
    {
        return Role::query()->where('guard_name', 'web')->where('name', $this->input('role'))->with('permissions')->firstOrFail();
    }

    /**
     * A role is given only by someone allowed to (UserPolicy::assignRole), and the last active
     * Super Admin keeps the role and stays active: the platform is never left without one.
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('role')) {
                    return;
                }

                $role = $this->assignedRole();

                if (! $this->user()->can('assignRole', [User::class, $role])) {
                    $validator->errors()->add('role', $role->name === UserRole::SUPER_ADMIN->value
                        ? __('Only a Super Admin can give the Super Admin role.')
                        : __('You can only give a role whose permissions you have yourself.'));
                }
            },
            function (Validator $validator): void {
                $user = $this->route('user');

                if (! $user instanceof User || ! $user->isLastActiveSuperAdmin()) {
                    return;
                }

                if ($this->input('role') !== UserRole::SUPER_ADMIN->value) {
                    $validator->errors()->add('role', __('The platform must keep at least one Super Admin.'));
                }

                if ((int) $this->input('status') !== UserStatus::ACTIVE->value) {
                    $validator->errors()->add('status', __('The platform must keep at least one active Super Admin.'));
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
            'name' => __('Name'),
            'email' => __('Email'),
            'password' => __('Password'),
            'status' => __('Status'),
            'locale' => __('Language'),
            'role' => __('Role'),
        ];
    }
}
