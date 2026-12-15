<?php

namespace Modules\Core\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Enums\UserRole;
use Modules\Core\Http\Requests\Admin\RoleRequest;
use Modules\Core\Support\AdminFilter;
use Modules\Core\Support\AdminTable;
use Modules\Core\Support\PermissionLabels;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\QueryBuilder\AllowedFilter;

class RoleController extends Controller
{
    public function index(Request $request): Response
    {
        $permissions = Permission::query()->where('guard_name', 'web')->get();

        return Inertia::render('Core/Roles/Index', [
            'table' => AdminTable::for(Role::query()->with('permissions')->withCount('users'))
                ->search(['name'], null)
                ->filters(
                    AdminFilter::relation('permission', 'permissions'),
                    AllowedFilter::callback('has_users', function (Builder $query, mixed $value): void {
                        filter_var($value, FILTER_VALIDATE_BOOLEAN) ? $query->whereHas('users') : $query->whereDoesntHave('users');
                    }),
                    ...AdminFilter::dateRange('created_at'),
                )
                ->sorts('name', 'users_count', 'created_at', 'id')
                ->defaultSort('id')
                ->rows(fn (Role $role) => [
                    'id' => $role->id,
                    'name' => $role->name,
                    'label' => __($role->name),
                    'users_count' => $role->users_count,
                    'summary' => PermissionLabels::summary($role->permissions->toBase()),
                    'permissions' => $role->permissions->pluck('id')->values(),
                    'protected' => UserRole::isSystem($role->name),
                    'editable' => $request->user()->can('update', $role),
                    'deletable' => $request->user()->can('delete', $role),
                ]),
            'permissionGroups' => PermissionLabels::groups($permissions->toBase()),
            'permissionOptions' => $permissions
                ->map(fn (Permission $permission) => ['value' => $permission->id, 'label' => PermissionLabels::label($permission)])
                ->sortBy('label', SORT_NATURAL | SORT_FLAG_CASE)
                ->values(),
        ]);
    }

    public function store(RoleRequest $request): RedirectResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($data): void {
            $role = Role::create(['name' => $data['name'], 'guard_name' => 'web']);
            $role->syncPermissions($data['permissions'] ?? []);
        });

        return back()->with('success', __('Role saved successfully.'));
    }

    public function update(RoleRequest $request, Role $role): RedirectResponse
    {
        $this->authorize('update', $role);

        $data = $request->validated();

        DB::transaction(function () use ($role, $data): void {
            $role->update(['name' => $data['name']]);
            $role->syncPermissions($data['permissions'] ?? []);
        });

        return back()->with('success', __('Role updated successfully.'));
    }

    public function destroy(Role $role): RedirectResponse
    {
        $this->authorize('delete', $role);

        if ($role->users()->exists()) {
            return back()->with('error', __('This role is given to users. Move them to another role first.'));
        }

        $role->delete();

        return back()->with('success', __('Role deleted successfully.'));
    }
}
