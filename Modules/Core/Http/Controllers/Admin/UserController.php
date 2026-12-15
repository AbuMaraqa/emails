<?php

namespace Modules\Core\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Company\Entities\Company;
use Modules\Core\Entities\User;
use Modules\Core\Enums\UserStatus;
use Modules\Core\Http\Requests\Admin\UserPasswordRequest;
use Modules\Core\Http\Requests\Admin\UserRequest;
use Modules\Core\Support\AdminFilter;
use Modules\Core\Support\AdminTable;
use Modules\Core\Support\CurrentCompany;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    /**
     * A Super Admin sees everyone; anyone else the people of their own companies (and only those
     * companies on each row).
     */
    public function index(Request $request): Response
    {
        return Inertia::render('Core/Users/Index', [
            'table' => AdminTable::for(User::query()->visibleTo($request->user())->with(['roles', 'companies.translations']))
                ->search(['name', 'email'], null)
                ->filters(
                    AdminFilter::relation('role', 'roles'),
                    AdminFilter::relation('company', 'companies'),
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
                    'companies' => $user->companies->map(fn (Company $company) => [
                        'id' => $company->id,
                        'name' => (string) $company->name,
                    ])->values(),
                    'created_at' => $user->created_at?->format('Y-m-d H:i'),
                    'updated_at' => $user->updated_at?->format('Y-m-d H:i'),
                    'can_manage' => $request->user()->can('manage', $user),
                    'can_manage_account' => $request->user()->can('manageAccount', $user),
                ]),
            'roleOptions' => Role::query()->orderBy('id')->get()
                ->map(fn (Role $role) => ['value' => $role->id, 'label' => __($role->name)])
                ->values(),
            'statusOptions' => $this->statusOptions(),
            'companyOptions' => $this->companyOptions(),
        ]);
    }

    public function add(Request $request): Response
    {
        return Inertia::render('Core/Users/Add', [
            'roleOptions' => $this->assignableRoles($request->user()),
            'statusOptions' => $this->statusOptions(),
            'localeOptions' => $this->localeOptions(),
            'companyOptions' => $this->companyOptions(),
        ]);
    }

    public function store(UserRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $role = $request->assignedRole();
        $companyIds = $request->companyIds();
        $allowed = app(CurrentCompany::class)->allowedIds($request->user());

        DB::transaction(function () use ($data, $role, $companyIds, $allowed): void {
            $user = User::create(collect($data)->except(['role', 'companies'])->all());
            $user->forceFill(['email_verified_at' => now()])->save();
            $user->setRole($role);
            $user->syncCompanies($companyIds, $allowed);
        });

        return to_route('users.index')->with('success', __('User saved successfully.'));
    }

    public function edit(Request $request, User $user): Response
    {
        $this->authorize('update', $user);

        $canManageAccount = $request->user()->can('manageAccount', $user);

        return Inertia::render('Core/Users/Edit', [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'status' => $user->status->value,
                'locale' => $user->locale,
                'role' => $user->roles->first()?->name,
                // Only the companies the actor manages: the account's others are not theirs to see.
                'companies' => $user->companies()->pluck($user->companies()->getRelated()->qualifyColumn('id'))->map(fn ($id) => (int) $id)->values()->all(),
                // False: the account also works elsewhere, the page shows its fields read only.
                'can_manage_account' => $canManageAccount,
            ],
            'roleOptions' => $canManageAccount
                ? $this->assignableRoles($request->user())
                : $user->roles->map(fn (Role $role) => ['value' => $role->name, 'label' => __($role->name)])->values()->all(),
            'statusOptions' => $this->statusOptions(),
            'localeOptions' => $this->localeOptions(),
            'companyOptions' => $this->companyOptions(),
        ]);
    }

    public function update(UserRequest $request, User $user): RedirectResponse
    {
        $this->authorize('update', $user);

        $companyIds = $request->companyIds();
        $allowed = app(CurrentCompany::class)->allowedIds($request->user());

        // The account also works elsewhere: only the actor's own companies on it change.
        if ($request->accountIsLocked()) {
            DB::transaction(fn () => $user->syncCompanies($companyIds, $allowed));

            return to_route('users.index')->with('success', __('User updated successfully.'));
        }

        $data = $request->validated();
        $role = $request->assignedRole();

        DB::transaction(function () use ($user, $data, $role, $companyIds, $allowed): void {
            $user->update(collect($data)->except(['role', 'companies'])->all());
            $user->setRole($role);
            // Companies the actor does not manage stay on the account as they were.
            $user->syncCompanies($companyIds, $allowed);

            // A switched-off account is signed out everywhere, "remember me" included.
            if ($user->wasChanged('status') && ! $user->isActive()) {
                $user->endSessions();
            }
        });

        return to_route('users.index')->with('success', __('User updated successfully.'));
    }

    public function password(UserPasswordRequest $request, User $user): RedirectResponse
    {
        $this->authorize('manageAccount', $user);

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

        // The account also works for a company the actor does not manage: deleting it would take it from there too.
        if ($user->belongsOutsideReachOf($request->user())) {
            return back()->with('error', __('This user also works in other companies. Remove your companies from their account instead.'));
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
     * The companies the actor may give (Company's scope: a Super Admin gets all of them).
     *
     * @return list<array{value: int, label: string}>
     */
    private function companyOptions(): array
    {
        return Company::query()->with('translations')->orderBy('id')->get()
            ->map(fn (Company $company) => ['value' => $company->id, 'label' => (string) $company->name])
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
