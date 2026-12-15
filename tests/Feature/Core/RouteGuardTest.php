<?php

namespace Tests\Feature\Core;

use App\Http\Middleware\EnsureActiveUser;
use App\Http\Middleware\EnsureStaff;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Core\Entities\User;
use Modules\Core\Enums\UserRole;
use Modules\Core\Enums\UserStatus;
use Tests\DatabaseTestCase;

/**
 * The admin panel is for signed-in staff only. Middleware is checked after resolving aliases and
 * groups, so a route counts only if the middleware really runs on it.
 */
class RouteGuardTest extends DatabaseTestCase
{
    public function test_admin_routes_require_login_and_staff(): void
    {
        $admin = collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RoutingRoute $route) => Str::is(['{locale}/admin', '{locale}/admin/*'], $route->uri()));

        $this->assertNotEmpty($admin);

        foreach ($admin as $route) {
            $middleware = $this->middlewareClasses($route);

            $this->assertContains(Authenticate::class, $middleware, "{$route->uri()} must require login.");
            $this->assertContains(EnsureStaff::class, $middleware, "{$route->uri()} must be staff only.");
            $this->assertContains(EnsureActiveUser::class, $middleware, "{$route->uri()} must refuse inactive accounts.");
        }

        $this->assertSame('{locale}/admin', Route::getRoutes()->getByName('dashboard')?->uri());
    }

    public function test_guest_is_sent_to_login(): void
    {
        $this->get($this->siteUrl('/ar/admin'))->assertRedirect(route('login'));
    }

    public function test_employee_gets_403_on_admin(): void
    {
        $employee = User::factory()->create();
        $employee->assignRole(UserRole::EMPLOYEE->value);

        $this->actingAs($employee)
            ->get($this->siteUrl('/ar/admin'))
            ->assertForbidden()
            ->assertInertia(fn (Assert $page) => $page->component('Errors/Error')->where('status', 403));
    }

    /**
     * The 403 page knows who is signed in, so it can offer to sign out instead of leaving an
     * employee stuck on it.
     */
    public function test_error_page_shares_the_signed_in_user(): void
    {
        $employee = User::factory()->create();
        $employee->assignRole(UserRole::EMPLOYEE->value);

        $this->actingAs($employee)
            ->get($this->siteUrl('/ar/admin'))
            ->assertForbidden()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Errors/Error')
                ->where('auth.user.id', $employee->id)
                ->has('ziggy.routes.logout'));
    }

    /**
     * A custom role opens the admin too: staff is anyone whose role is not Employee.
     */
    public function test_custom_role_opens_the_admin(): void
    {
        \Spatie\Permission\Models\Role::create(['name' => 'Support', 'guard_name' => 'web'])->givePermissionTo('User View List');
        $user = User::factory()->create();
        $user->assignRole('Support');

        $this->actingAs($user)->get($this->siteUrl('/ar/admin/users'))->assertOk();
        $this->actingAs($user)->get($this->siteUrl('/ar/admin'))->assertOk();
        $this->assertTrue($user->isStaff());

        $employee = User::factory()->create();
        $employee->assignRole(UserRole::EMPLOYEE->value);
        $this->assertFalse($employee->isStaff());
        $this->assertFalse(User::factory()->create()->isStaff());
    }

    /**
     * Status is checked on every request, not only at sign-in: an account switched off loses its
     * open sessions on the next click.
     */
    public function test_inactive_user_is_signed_out(): void
    {
        $user = User::factory()->create(['status' => UserStatus::INACTIVE]);
        $user->assignRole(UserRole::COMPANY_ADMIN->value);

        $this->actingAs($user)
            ->get($this->siteUrl('/ar/admin/users'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email' => __('This account is disabled.')]);

        $this->assertGuest();
    }

    public function test_url_without_locale_redirects(): void
    {
        $admin = User::where('email', config('admin.email'))->firstOrFail();

        $this->actingAs($admin)->get($this->siteUrl('/admin'))->assertRedirect('/ar/admin');
    }

    /**
     * @return list<string> the route's middleware with aliases and groups resolved, parameters stripped
     */
    private function middlewareClasses(RoutingRoute $route): array
    {
        // The HTTP kernel gives the router its aliases and groups when it is built.
        app(\Illuminate\Contracts\Http\Kernel::class);

        return collect(app('router')->gatherRouteMiddleware($route))
            ->filter(fn ($middleware) => is_string($middleware))
            ->map(fn (string $middleware) => Str::before($middleware, ':'))
            ->values()
            ->all();
    }
}
