<?php

namespace Modules\Core\Http\Requests\Admin;

use Closure;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\In;
use Modules\Core\Support\CurrentCompany;
use Illuminate\Validation\Validator;
use Modules\Core\Entities\User;
use Modules\Core\Enums\UserRole;
use Modules\Core\Enums\UserStatus;
use Modules\Core\Traits\ChecksLiveFields;
use Spatie\Permission\Models\Role;

class UserRequest extends FormRequest
{
    use ChecksLiveFields;

    /**
     * The route's `can` middleware checked the permission; editing a Super Admin also needs the
     * policy, before any validation message can say something about that account (and another
     * company's account is a 404).
     */
    public function authorize(): Response|bool
    {
        $user = $this->route('user');

        return $user instanceof User ? Gate::inspect('update', $user) : true;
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

        if ($this->accountIsLocked()) {
            return [
                ...$this->lockedRules($user),
                // قد تكون فارغة هنا فقط: يغادر شركات المدير ويبقى في شركاته الأخرى
                'companies' => ['present', 'array'],
                'companies.*' => ['integer', 'distinct', $this->companyRule()],
            ];
        }

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user instanceof User ? $user->id : null)],
            'password' => [$user ? 'prohibited' : 'required', 'string', 'min:8', 'max:255'],
            'status' => ['required', new Enum(UserStatus::class)],
            'locale' => ['required', Rule::in(array_keys(config('app.locales')))],
            // One role per user. Rule::in compares the exact stored name: MySQL's `exists` ignores case ("super admin").
            'role' => ['bail', 'required', 'string', Rule::in(Role::query()->where('guard_name', 'web')->pluck('name')->all())],
            // Every role but Super Admin works in at least one company; the actor gives only their own.
            'companies' => [Rule::requiredIf(fn () => $this->input('role') !== UserRole::SUPER_ADMIN->value), 'array'],
            'companies.*' => ['integer', 'distinct', $this->companyRule()],
        ];
    }

    /**
     * The account also works in a company the actor does not reach (UserPolicy::manageAccount):
     * only the actor's own companies on it may change here.
     */
    public function accountIsLocked(): bool
    {
        $user = $this->route('user');

        return $user instanceof User && ! $this->user()->can('manageAccount', $user);
    }

    /**
     * A locked field may be sent as it is; another value is refused, not ignored.
     *
     * @return array<string, mixed>
     */
    private function lockedRules(User $user): array
    {
        $locked = [
            'name' => $user->name,
            'email' => $user->email,
            'status' => $user->status->value,
            'locale' => $user->locale,
            'role' => $user->roles->first()?->name,
        ];

        return [
            ...array_map(fn (string|int|null $current) => [
                function (string $attribute, mixed $value, Closure $fail) use ($current): void {
                    if (! is_scalar($value) || (string) $value !== (string) $current) {
                        $fail(__('This person also works in other companies, so only a Super Admin can change this.'));
                    }
                },
            ], $locked),
            'password' => ['prohibited'],
        ];
    }

    /**
     * A Super Admin gives any company that exists; anyone else only one of their own.
     */
    private function companyRule(): Exists|In
    {
        $allowed = app(CurrentCompany::class)->allowedIds($this->user());

        return $allowed === null
            ? Rule::exists(config('company.table_prefix') . 'companies', 'id')->withoutTrashed()
            : Rule::in($allowed);
    }

    /**
     * The chosen company ids, once `companies` passed validation.
     *
     * @return list<int>
     */
    public function companyIds(): array
    {
        return array_map('intval', (array) $this->validated('companies', []));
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
        if ($this->accountIsLocked()) {
            return [];
        }

        return [
            function (Validator $validator): void {
                if (! $this->isChecking('role') || $validator->errors()->has('role')) {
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

                if ($this->isChecking('role') && $this->input('role') !== UserRole::SUPER_ADMIN->value) {
                    $validator->errors()->add('role', __('The platform must keep at least one Super Admin.'));
                }

                if ($this->isChecking('status') && (int) $this->input('status') !== UserStatus::ACTIVE->value) {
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
            'companies' => __('Companies'),
            'companies.*' => __('Company'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'companies.required' => __('Choose at least one company.'),
            'companies.*.in' => __('You can only give access to your own companies.'),
            'companies.*.exists' => __('This company does not exist.'),
        ];
    }
}
