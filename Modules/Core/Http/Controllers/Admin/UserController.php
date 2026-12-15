<?php

namespace Modules\Core\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Entities\User;
use Modules\Core\Enums\UserStatus;
use Modules\Core\Http\Requests\Admin\UserPasswordRequest;
use Modules\Core\Http\Requests\Admin\UserRequest;
use Modules\Core\Support\AdminFilter;
use Modules\Core\Support\AdminTable;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('Core/Users/Index', [
            'table' => AdminTable::for(User::query()->with('roles'))
                ->search(['name', 'email'], null)
                ->filters(
                    AdminFilter::relation('role', 'roles'),
                    AdminFilter::exact('status'),
                    AdminFilter::text('name'),
                    AdminFilter::text('email'),
                    ...AdminFilter::dateRange('created_at'),
                )
                ->sorts('name', 'email', 'created_at', 'updated_at', 'id')
                ->rows(fn (User $user) => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'status' => $user->status->value,
                    'status_label' => $user->status->getLabel(),
                    'roles' => $user->roles->map(fn (Role $role) => [
                        'name' => $role->name,
                        'label' => __($role->name),
                    ])->values(),
                    'created_at' => $user->created_at?->format('Y-m-d H:i'),
                    'updated_at' => $user->updated_at?->format('Y-m-d H:i'),
                    'can_manage' => $request->user()->can('manage', $user),
                ]),
            'roleOptions' => Role::query()->orderBy('id')->get()
                ->map(fn (Role $role) => ['value' => $role->id, 'label' => __($role->name)])
                ->values(),
            'statusOptions' => $this->statusOptions(),
        ]);
    }

    public function add(Request $request): Response
    {
        return Inertia::render('Core/Users/Add', [
            'roleOptions' => $this->assignableRoles($request->user()),
            'statusOptions' => $this->statusOptions(),
            'localeOptions' => $this->localeOptions(),
        ]);
    }

    public function store(UserRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $role = $request->assignedRole();

        DB::transaction(function () use ($data, $role): void {
            $user = User::create(collect($data)->except('role')->all());
            $user->forceFill(['email_verified_at' => now()])->save();
            $user->syncRoles([$role]);
        });

        return to_route('users.index')->with('success', __('User saved successfully.'));
    }

    public function edit(Request $request, User $user): Response
    {
        $this->authorize('update', $user);

        return Inertia::render('Core/Users/Edit', [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'status' => $user->status->value,
                'locale' => $user->locale,
                'role' => $user->roles->first()?->name,
            ],
            'roleOptions' => $this->assignableRoles($request->user()),
            'statusOptions' => $this->statusOptions(),
            'localeOptions' => $this->localeOptions(),
        ]);
    }

    public function update(UserRequest $request, User $user): RedirectResponse
    {
        $this->authorize('update', $user);

        $data = $request->validated();
        $role = $request->assignedRole();

        DB::transaction(function () use ($user, $data, $role): void {
            $user->update(collect($data)->except('role')->all());
            $user->syncRoles([$role]);

            // A switched-off account is signed out everywhere, "remember me" included.
            if ($user->wasChanged('status') && ! $user->isActive()) {
                $user->endSessions();
            }
        });

        return to_route('users.index')->with('success', __('User updated successfully.'));
    }

    public function password(UserPasswordRequest $request, User $user): RedirectResponse
    {
        $this->authorize('update', $user);

        $user->resetPassword((string) $request->validated('password'));

        return back()->with('success', __('Password changed. Give it to them yourself.'));
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $this->authorize('delete', $user);

        if ($user->is($request->user())) {
            return back()->with('error', __('You cannot delete your own account.'));
        }

        if ($user->isLastActiveSuperAdmin()) {
            return back()->with('error', __('The platform must keep at least one Super Admin.'));
        }

        $user->delete();

        return back()->with('success', __('User deleted successfully.'));
    }

    /**
     * Only the roles the actor may give (UserPolicy::assignRole). Values are role names.
     *
     * @return list<array{value: string, label: string}>
     */
    private function assignableRoles(User $actor): array
    {
        return Role::query()->where('guard_name', 'web')->with('permissions')->orderBy('id')->get()
            ->filter(fn (Role $role) => $actor->can('assignRole', [User::class, $role]))
            ->map(fn (Role $role) => ['value' => $role->name, 'label' => __($role->name)])
            ->values()
            ->all();
    }

    /**
     * @return list<array{value: int, label: string}>
     */
    private function statusOptions(): array
    {
        return collect(UserStatus::cases())
            ->map(fn (UserStatus $status) => ['value' => $status->value, 'label' => $status->getLabel()])
            ->values()
            ->all();
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function localeOptions(): array
    {
        return collect(config('app.locales'))
            ->map(fn (array $locale, string $code) => ['value' => $code, 'label' => $locale['native']])
            ->values()
            ->all();
    }
}
