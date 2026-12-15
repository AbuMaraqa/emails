<?php

namespace Modules\Core\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Modules\Core\Enums\UserRole;
use Modules\Core\Traits\ChecksLiveFields;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleRequest extends FormRequest
{
    use ChecksLiveFields;

    /**
     * The route's `can` middleware checked the permission; changing a system role also needs the
     * policy, before any validation message can say something about it.
     */
    public function authorize(): bool
    {
        $role = $this->route('role');

        return ! $role instanceof Role || $this->user()->can('update', $role);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => [
                'required', 'string', 'max:50',
                Rule::unique((new Role)->getTable(), 'name')->where('guard_name', 'web')->ignore($this->route('role')),
            ],
            'permissions' => ['array'],
            'permissions.*' => ['bail', 'integer', 'distinct', Rule::exists((new Permission)->getTable(), 'id')->where('guard_name', 'web')],
        ];
    }

    /**
     * A system role keeps its name, and a role gets only permissions its author holds.
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $role = $this->route('role');

                if ($this->isChecking('name') && $role instanceof Role && UserRole::isSystem($role->name) && $this->input('name') !== $role->name) {
                    $validator->errors()->add('name', __('This role is used by the system and cannot be renamed.'));
                }
            },
            function (Validator $validator): void {
                if (! $this->isChecking('permissions') || $validator->errors()->has('permissions.*')) {
                    return;
                }

                $role = $this->route('role');
                $current = $role instanceof Role ? $role->permissions->pluck('id')->all() : [];
                $added = array_diff(array_map('intval', (array) $this->input('permissions')), $current);

                foreach (Permission::query()->whereKey($added)->get() as $permission) {
                    if (! $this->user()->can('grant', [Role::class, $permission])) {
                        $validator->errors()->add('permissions', __('You can only give permissions you have yourself.'));

                        return;
                    }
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
            'name' => __('Role Name'),
            'permissions' => __('Permissions'),
            'permissions.*' => __('Permissions'),
        ];
    }
}
