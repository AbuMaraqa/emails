<?php

namespace Tests\Feature\Core;

use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Core\Entities\User;
use Modules\Core\Enums\UserRole;
use Modules\Core\Enums\UserStatus;
use Tests\Concerns\MakesCompanies;
use Tests\DatabaseTestCase;

class ActivityLogPagesTest extends DatabaseTestCase
{
    use MakesCompanies;

    public function test_activity_log_lists_user_changes(): void
    {
        $superAdmin = $this->superAdmin();

        $this->actingAs($superAdmin)->post($this->siteUrl('/ar/admin/users'), [
            'name' => 'Logged',
            'email' => 'logged@example.com',
            'password' => 'Secret-first-2026',
            'status' => UserStatus::ACTIVE->value,
            'locale' => 'ar',
            'role' => UserRole::IT_ADMIN->value,
            'companies' => [$this->makeCompany()->id],
        ])->assertSessionHasNoErrors();

        $user = User::where('email', 'logged@example.com')->firstOrFail();

        $this->actingAs($superAdmin)
            ->get($this->siteUrl('/ar/admin/activity-log?filter[log_name]=User&filter[causer]='.$superAdmin->id.'&filter[date_from]='.now()->toDateString()))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Core/ActivityLog/Index')
                ->where('table.data', function ($rows) use ($user, $superAdmin): bool {
                    $row = collect($rows)->first(fn ($row) => $row['subject_id'] === $user->id && $row['event'] === 'created');

                    return $row !== null
                        && $row['log_name'] === 'User'
                        && $row['causer'] === $superAdmin->name
                        && collect($row['changes'])->contains(fn ($change) => $change['key'] === 'email' && $change['new'] === 'logged@example.com')
                        && ! str_contains(json_encode($rows), 'Secret-')
                        && ! array_key_exists('properties', $row);
                })
                ->has('logNames')
                ->has('causers'));

        // A date range that excludes today leaves nothing.
        $this->actingAs($superAdmin)
            ->get($this->siteUrl('/ar/admin/activity-log?filter[date_to]='.now()->subDay()->toDateString()))
            ->assertInertia(fn (Assert $page) => $page->where('table.meta.total', 0));
    }

    public function test_entries_are_shown_only_to_who_may_list_their_records(): void
    {
        $this->actingAs($this->superAdmin())->post($this->siteUrl('/ar/admin/users'), [
            'name' => 'Logged',
            'email' => 'logged@example.com',
            'password' => 'Secret-first-2026',
            'status' => UserStatus::ACTIVE->value,
            'locale' => 'ar',
            'role' => UserRole::IT_ADMIN->value,
            'companies' => [$this->makeCompany()->id],
        ]);

        // IT Admin opens the log but has no `User View List`: user entries are not theirs to read.
        $itAdmin = User::factory()->create();
        $itAdmin->assignRole(UserRole::IT_ADMIN->value);

        $this->actingAs($itAdmin)
            ->get($this->siteUrl('/ar/admin/activity-log'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('table.meta.total', 0));
    }

    public function test_activity_log_is_read_only(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RoutingRoute $route) => Str::contains($route->uri(), 'activity-log'));

        $this->assertNotEmpty($routes);

        foreach ($routes as $route) {
            $this->assertSame([], array_diff($route->methods(), ['GET', 'HEAD']), "{$route->uri()} must only read.");
        }

        $superAdmin = $this->superAdmin();
        foreach (['post', 'put', 'patch', 'delete'] as $method) {
            $this->actingAs($superAdmin)->{$method}($this->siteUrl('/ar/admin/activity-log'))->assertMethodNotAllowed();
        }
    }

    public function test_user_without_permission_gets_403(): void
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::IT_ADMIN->value);
        \Spatie\Permission\Models\Role::findByName(UserRole::IT_ADMIN->value)->revokePermissionTo('Activity Log View List');

        $this->actingAs($user)->get($this->siteUrl('/ar/admin/activity-log'))->assertForbidden();
    }

    private function superAdmin(): User
    {
        return User::where('email', config('admin.email'))->firstOrFail();
    }
}
