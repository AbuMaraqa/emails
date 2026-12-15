<?php

namespace Tests\Feature;

use Closure;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Modules\Core\Entities\User;
use Modules\Employee\Entities\Employee;
use Modules\Employee\Entities\ProfileRequest;
use Modules\Mail\Entities\Account;
use Modules\Mail\Entities\Domain;
use Modules\Signature\Entities\Template;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Concerns\MakesEmployees;
use Tests\DatabaseTestCase;

/**
 * Live checks: a form asks the server about the field the user just left (Laravel Precognition).
 * The answer is about that field alone, uses the same FormRequest as the save, refuses the same
 * people, and nothing is ever written.
 */
class PrecognitionTest extends DatabaseTestCase
{
    use MakesEmployees;

    /**
     * Read from the router: a form added later is covered without touching this test. Without the
     * middleware a live check would run the controller, that is: save.
     */
    public function test_every_route_that_writes_can_be_checked_live_without_running(): void
    {
        $this->app->make(Kernel::class);

        $routes = collect(Route::getRoutes()->getRoutes())->filter(fn (RoutingRoute $route) => Str::is(['{locale}/admin/*', '{locale}/me'], $route->uri())
            && array_intersect($route->methods(), ['POST', 'PUT', 'PATCH', 'DELETE']) !== []);

        $this->assertGreaterThan(30, $routes->count());

        foreach ($routes as $route) {
            $middleware = collect(app('router')->gatherRouteMiddleware($route));

            $this->assertContains(HandlePrecognitiveRequests::class, $middleware, "{$route->uri()} would be run by a live check.");
            $this->assertTrue($middleware->contains(fn ($name) => is_string($name) && Str::endsWith($name, ':live-checks')), "{$route->uri()} has no limit on live checks.");
        }
    }

    public function test_every_form_answers_about_one_field_and_writes_nothing(): void
    {
        Notification::fake();
        $forms = $this->forms();

        $named = collect(Route::getRoutes()->getRoutesByName())->keys()
            ->filter(fn (string $name) => Str::endsWith($name, ['.store', '.update']) && ! in_array($name, ['current-company.update', 'login.store', 'two-factor.login.store', 'password.update', 'password.confirm.store'], true));
        $this->assertSame([], $named->diff(array_keys($forms))->values()->all(), 'These forms are not covered.');

        foreach ($forms as $name => [$actor, $method, $url, $field, $bad, $good]) {
            $company = ['company_id' => $this->firstCompanyId()];

            $writes = $this->writesDuring(function () use ($actor, $method, $url, $field, $bad, $name, $company): void {
                $response = $this->live($actor, $method, $url, $company, $field, $bad);

                $this->assertSame(422, $response->getStatusCode(), "{$name} must refuse the wrong value.");
                $response->assertHeader('Precognition', 'true');
                $this->assertSame([$field], array_keys($response->json('errors')), "{$name}: only the field asked about.");
            });
            $this->assertSame([], $writes, "{$name} wrote during a live check.");

            $writes = $this->writesDuring(function () use ($actor, $method, $url, $field, $good, $name, $company): void {
                $response = $this->live($actor, $method, $url, $company, $field, $good);

                $this->assertSame(204, $response->getStatusCode(), "{$name} must accept the right value.");
                $response->assertSuccessfulPrecognition();
            });
            $this->assertSame([], $writes, "{$name} wrote during a live check.");
        }

        Notification::assertNothingSent();
    }

    /**
     * Even a whole valid form: the controller never runs.
     */
    public function test_a_complete_valid_form_is_not_saved_by_a_live_check(): void
    {
        $company = $this->makeCompany('Company A');
        $payload = [
            'company_id' => $company->id,
            'status' => 1,
            'translations' => [
                'ar' => ['first_name' => 'شادي', 'last_name' => 'مرقة'],
                'en' => ['first_name' => 'Shadi', 'last_name' => 'Maraqa'],
            ],
        ];
        $admin = $this->companyAdmin($company);

        $writes = $this->writesDuring(fn () => $this->actingAs($admin)
            ->withPrecognition()
            ->postJson($this->siteUrl('/ar/admin/employees'), $payload)
            ->assertSuccessfulPrecognition());

        $this->assertSame([], $writes);
        $this->assertSame(0, Employee::withoutGlobalScopes()->count());

        $this->flushHeaders()->post($this->siteUrl('/ar/admin/employees'), $payload)->assertSessionHasNoErrors();
        $this->assertSame(1, Employee::withoutGlobalScopes()->count());
    }

    public function test_actions_without_a_form_request_are_not_run_by_a_live_check(): void
    {
        Notification::fake();
        $company = $this->makeCompany('Company A');
        $employee = $this->makeEmployee($company, 'Shadi');
        $csv = UploadedFile::fake()->createWithContent('employees.csv', "employee_number,first_name_ar\n1,شادي\n");

        $this->actingAs($this->superAdmin())->withSession(['current_company_id' => $company->id])->withHeaders(['Precognition' => 'true', 'Accept' => 'application/json']);

        $writes = $this->writesDuring(function () use ($company, $employee, $csv): void {
            $this->post($this->siteUrl('/ar/admin/employees/import'), ['company_id' => $company->id, 'file' => $csv])->assertNoContent();
            $this->delete($this->siteUrl("/ar/admin/employees/{$employee->id}"))->assertNoContent();
            $this->post($this->siteUrl("/ar/admin/employees/{$employee->id}/invite"), ['email' => 'shadi@company-a.test'])->assertNoContent();
        });

        $this->assertSame([], $writes);
        $this->assertNotSoftDeleted($employee);
        Notification::assertNothingSent();
    }

    /**
     * The same 404 and 403 as a real save: a live check says nothing about another company.
     */
    public function test_live_checks_refuse_the_same_people(): void
    {
        $own = $this->makeCompany('Company A');
        $foreign = $this->makeCompany('Company B');
        $admin = $this->companyAdmin($own);
        $admin->givePermissionTo(Permission::all());

        $domain = $this->makeDomain($foreign, 'company-b.test');

        $urls = [
            "/ar/admin/companies/{$foreign->id}" => 'phone',
            "/ar/admin/departments/{$this->makeDepartment($foreign, 'Sales')->id}" => 'status',
            "/ar/admin/employees/{$this->makeEmployee($foreign, 'Shadi')->id}" => 'extension',
            "/ar/admin/domains/{$domain->id}" => 'name',
            "/ar/admin/accounts/{$this->makeAccount($domain, 'info')->id}" => 'local_part',
            "/ar/admin/users/{$this->companyAdmin($foreign)->id}" => 'name',
        ];

        foreach ($urls as $url => $field) {
            $response = $this->live($admin, 'put', $url, [], $field, 'x!');

            $this->assertSame(404, $response->getStatusCode(), $url);
            $this->assertNull($response->json('errors'), $url);
        }

        $viewer = User::factory()->create();
        $viewer->assignRole(Role::create(['name' => 'Viewer', 'guard_name' => 'web'])->givePermissionTo('Employee View List'));
        $viewer->companies()->attach($own);

        $this->live($viewer, 'post', '/ar/admin/employees', ['company_id' => $own->id], 'extension', 'x')->assertForbidden();
        $this->live($viewer, 'put', "/ar/admin/employees/{$this->makeEmployee($own, 'Ali')->id}", [], 'extension', 'x')->assertForbidden();
        $this->live($viewer, 'put', '/ar/me', [], 'extension', 'x')->assertForbidden();
    }

    public function test_a_guest_gets_no_live_answer(): void
    {
        $this->live(null, 'post', '/ar/admin/employees', [], 'extension', 'x')->assertUnauthorized();
    }

    /**
     * The hooks that run after the rules look at several fields: a live check hears only about its own.
     */
    public function test_rules_across_fields_stay_silent_about_untouched_fields(): void
    {
        $super = $this->superAdmin();
        $company = $this->makeCompany('Company A');

        // The role is still empty on a new user: no 404, no word about it.
        $this->live($super, 'post', '/ar/admin/users', ['role' => null], 'name', 'Shadi')->assertSuccessfulPrecognition();
        $this->live($super, 'post', '/ar/admin/users', [], 'name', 'Shadi')->assertSuccessfulPrecognition();

        // The last Super Admin: the name passes while the role says otherwise, the role itself does not.
        $this->live($super, 'put', "/ar/admin/users/{$super->id}", ['role' => 'Company Admin', 'status' => 0], 'name', 'Shadi')->assertSuccessfulPrecognition();
        $this->assertOnlyError('role', $this->live($super, 'put', "/ar/admin/users/{$super->id}", ['status' => 0], 'role', 'Company Admin'));

        $system = Role::findByName('Company Admin', 'web');
        $this->live($super, 'put', "/ar/admin/roles/{$system->id}", ['name' => 'Other'], 'permissions', [])->assertSuccessfulPrecognition();
        $this->assertOnlyError('name', $this->live($super, 'put', "/ar/admin/roles/{$system->id}", [], 'name', 'Other'));

        $domain = $this->makeDomain($company, 'company-a.test');
        $this->makeAccount($domain, 'info');
        $this->live($super, 'put', "/ar/admin/domains/{$domain->id}", ['name' => 'other.test'], 'dkim_selector', 'mail')->assertSuccessfulPrecognition();
        $this->assertOnlyError('name', $this->live($super, 'put', "/ar/admin/domains/{$domain->id}", [], 'name', 'other.test'));
    }

    /**
     * A permission the author does not hold is named on the permissions, not while the name is checked.
     */
    public function test_permissions_out_of_reach_are_not_mentioned_while_the_name_is_checked(): void
    {
        $author = User::factory()->create();
        $author->assignRole(Role::create(['name' => 'Roles', 'guard_name' => 'web'])->givePermissionTo('Roles And Permissions Create'));
        $author->companies()->attach($this->makeCompany());
        $foreign = ['permissions' => [Permission::findByName('User Delete', 'web')->id]];

        $this->live($author, 'post', '/ar/admin/roles', $foreign, 'name', 'Support')->assertSuccessfulPrecognition();
        $this->assertOnlyError('permissions', $this->live($author, 'post', '/ar/admin/roles', $foreign, 'permissions'));
    }

    /**
     * The header that names the fields only narrows a live check: on a save it changes nothing.
     */
    public function test_the_live_header_never_weakens_a_save(): void
    {
        $super = $this->superAdmin();

        $this->actingAs($super)
            ->withHeaders(['Precognition-Validate-Only' => 'name'])
            ->put($this->siteUrl("/ar/admin/users/{$super->id}"), ['name' => 'Shadi', 'email' => $super->email, 'status' => 1, 'locale' => 'ar', 'role' => 'Company Admin', 'companies' => [$this->makeCompany()->id]])
            ->assertSessionHasErrors('role');

        $this->assertTrue($super->fresh()->isSuperAdmin());
    }

    public function test_live_checks_read_the_input_as_the_save_does(): void
    {
        $super = $this->superAdmin();
        $company = $this->makeCompany('Company A');
        $company->update(['slug' => 'taken']);

        $this->live($super, 'post', '/ar/admin/companies', [], 'slug', '  My-Company ')->assertSuccessfulPrecognition();
        $this->assertOnlyError('slug', $this->live($super, 'post', '/ar/admin/companies', [], 'slug', ' TAKEN '));
        $this->live($super, 'post', '/ar/admin/companies', [], 'primary_color', ' #1b2a5e ')->assertSuccessfulPrecognition();
        $this->assertOnlyError('email', $this->live($super, 'post', '/ar/admin/users', [], 'email', ' '.Str::upper($super->email).' '));
        $this->live($super, 'post', '/ar/admin/domains', [], 'name', ' Example.COM ')->assertSuccessfulPrecognition();

        // A name in one language, while the other is still empty.
        $this->makeDepartment($company, 'Sales');
        $names = ['translations' => ['ar' => ['name' => ''], 'en' => ['name' => ' Sales ']]];
        $this->assertOnlyError('translations.en.name', $this->live($this->companyAdmin($company), 'post', '/ar/admin/departments', ['company_id' => $company->id, ...$names], 'translations.en.name'));
    }

    /**
     * A form with files goes as POST with `_method`; its live checks travel as JSON.
     */
    public function test_a_put_sent_as_post_is_checked_live(): void
    {
        $company = $this->makeCompany('Company A');
        $employee = $this->makeEmployee($company, 'Shadi');
        $links = ['social_links' => [['platform' => 1, 'url' => 'https://example.com'], ['platform' => 1, 'url' => 'example']]];

        $this->assertOnlyError('social_links.1.url', $this->live($this->companyAdmin($company), 'post', "/ar/admin/employees/{$employee->id}", ['_method' => 'put', ...$links], 'social_links.0.url,social_links.1.url'));
    }

    /**
     * Another tab switched company, or none is chosen: a live check says nothing (the save refuses).
     */
    public function test_a_page_of_another_company_gets_no_live_answer(): void
    {
        $a = $this->makeCompany('Company A');
        $b = $this->makeCompany('Company B');
        $this->makeEmployee($b, 'Shadi', 'Test', ['employee_number' => '100']);
        $admin = $this->companyAdmin($a, $b);

        $this->withSession(['current_company_id' => $b->id]);
        $this->live($admin, 'post', '/ar/admin/employees', ['company_id' => $a->id], 'employee_number', '100')->assertSuccessfulPrecognition();
        $this->assertOnlyError('employee_number', $this->live($admin, 'post', '/ar/admin/employees', ['company_id' => $b->id], 'employee_number', '100'));
        $this->flushHeaders()->post($this->siteUrl('/ar/admin/employees'), ['company_id' => $a->id])->assertSessionHasErrors('company');
    }

    public function test_without_a_current_company_there_is_no_live_answer(): void
    {
        foreach (['employees' => 'extension', 'departments' => 'status', 'accounts' => 'local_part'] as $path => $field) {
            $this->live($this->superAdmin(), 'post', "/ar/admin/{$path}", ['company_id' => null], $field, 'x!')->assertSuccessfulPrecognition();
        }
    }

    /**
     * Checked live, the current password could be guessed without ever saving.
     */
    public function test_the_current_password_is_never_checked_live(): void
    {
        $admin = $this->companyAdmin($this->makeCompany());

        $this->live($admin, 'put', '/ar/admin/profile/password', [], 'current_password', 'wrong-guess')->assertSuccessfulPrecognition();

        $this->flushHeaders()
            ->put($this->siteUrl('/ar/admin/profile/password'), ['current_password' => 'wrong-guess', 'password' => 'New-password-2026', 'password_confirmation' => 'New-password-2026'])
            ->assertSessionHasErrors('current_password');
    }

    public function test_sign_in_is_not_checked_live(): void
    {
        $this->app->make(Kernel::class);

        $routes = collect(Route::getRoutes()->getRoutes())->filter(fn (RoutingRoute $route) => in_array($route->uri(), ['login', 'forgot-password', 'reset-password', 'two-factor-challenge'], true)
            && in_array('POST', $route->methods(), true));

        $this->assertCount(4, $routes);

        foreach ($routes as $route) {
            $this->assertNotContains(HandlePrecognitiveRequests::class, app('router')->gatherRouteMiddleware($route), $route->uri());
        }
    }

    public function test_live_checks_have_their_own_limit(): void
    {
        $company = $this->makeCompany('Company A');
        [, $user] = $this->linkedEmployee($company, 'Shadi');
        [, $other] = $this->linkedEmployee($company, 'Ali');

        for ($i = 0; $i < 120; $i++) {
            $this->live($user, 'put', '/ar/me', [], 'extension', '12')->assertSuccessfulPrecognition();
        }

        $this->live($user, 'put', '/ar/me', [], 'extension', '12')->assertTooManyRequests();
        $this->live($other, 'put', '/ar/me', [], 'extension', '12')->assertSuccessfulPrecognition();

        // Saving was not used up, and keeps its own limit: 20 a minute.
        $this->actingAs($user)->flushHeaders();

        for ($i = 0; $i < 20; $i++) {
            $this->put($this->siteUrl('/ar/me'), ['extension' => '12'])->assertRedirect();
        }

        $this->put($this->siteUrl('/ar/me'), ['extension' => '12'])->assertTooManyRequests();
    }

    /**
     * The forms: who fills them, where they go, and a wrong and a right value of one field.
     *
     * @return array<string, array{0: User, 1: string, 2: string, 3: string, 4: mixed, 5: mixed}>
     */
    private function forms(): array
    {
        $company = $this->makeCompany('Company A');
        $super = $this->superAdmin();
        $admin = $this->companyAdmin($company);
        $employee = $this->makeEmployee($company, 'Shadi');
        [, $linked] = $this->linkedEmployee($company, 'Ali');
        $domain = $this->makeDomain($company, 'company-a.test');
        $account = $this->makeAccount($domain, 'info');
        $department = $this->makeDepartment($company, 'Sales');
        $role = Role::create(['name' => 'Support', 'guard_name' => 'web']);
        $profileRequest = new ProfileRequest(['company_id' => $company->id, 'employee_id' => $employee->id, 'changes' => ['extension' => ['old' => null, 'new' => '100']]]);
        $profileRequest->save();
        $template = new Template(['company_id' => $company->id, 'name' => 'Main', 'layout' => 'photo-side', 'settings' => []]);
        $template->save();

        return [
            'companies.store' => [$super, 'post', '/ar/admin/companies', 'website', 'mazaya', 'https://mazaya.ps'],
            'companies.update' => [$super, 'put', "/ar/admin/companies/{$company->id}", 'phone', 'abc', '022222222'],
            'users.store' => [$super, 'post', '/ar/admin/users', 'email', 'shadi', 'shadi@mazaya.ps'],
            'users.update' => [$super, 'put', "/ar/admin/users/{$admin->id}", 'name', '', 'Shadi'],
            'users.password' => [$super, 'put', "/ar/admin/users/{$admin->id}/password", 'password', 'short', 'Long-password-2026'],
            'roles.store' => [$super, 'post', '/ar/admin/roles', 'name', 'Support', 'Sales team'],
            'roles.update' => [$super, 'put', "/ar/admin/roles/{$role->id}", 'name', '', 'Sales team'],
            'settings.update' => [$super, 'put', '/ar/admin/settings', 'panel_color', '#ffffff', '#1B2A5E'],
            'profile.update' => [$admin, 'put', '/ar/admin/profile', 'name', '', 'Shadi'],
            'profile.password' => [$admin, 'put', '/ar/admin/profile/password', 'current_password', '', 'anything'],
            'departments.store' => [$admin, 'post', '/ar/admin/departments', 'translations.ar.name', '', 'المبيعات'],
            'departments.update' => [$admin, 'put', "/ar/admin/departments/{$department->id}", 'sort_order', -1, 3],
            'employees.store' => [$admin, 'post', '/ar/admin/employees', 'extension', 'abc', '120'],
            'employees.update' => [$admin, 'put', "/ar/admin/employees/{$employee->id}", 'employee_number', 'رقم', 'E-1'],
            'employees.invite' => [$admin, 'post', "/ar/admin/employees/{$employee->id}/invite", 'email', 'shadi', 'shadi@mazaya.ps'],
            'profile-requests.reject' => [$admin, 'post', "/ar/admin/profile-requests/{$profileRequest->id}/reject", 'note', str_repeat('a', 1001), 'No'],
            'domains.store' => [$super, 'post', '/ar/admin/domains', 'name', 'http://mazaya.ps', 'mazaya.ps'],
            'domains.update' => [$super, 'put', "/ar/admin/domains/{$domain->id}", 'dkim_selector', 'a b', 'mail'],
            'accounts.store' => [$admin, 'post', '/ar/admin/accounts', 'local_part', 'a b', 'shadi'],
            'accounts.update' => [$admin, 'put', "/ar/admin/accounts/{$account->id}", 'quota_mb', 0, 500],
            'templates.store' => [$admin, 'post', '/ar/admin/templates', 'name', '', 'Main'],
            'templates.update' => [$admin, 'put', "/ar/admin/templates/{$template->id}", 'settings.primary_color', 'red', '#1B2A5E'],
            'me.update' => [$linked, 'put', '/ar/me', 'mobile_phone', 'abc', '0599000000'],
        ];
    }

    private function makeAccount(Domain $domain, string $localPart): Account
    {
        $account = new Account(['domain_id' => $domain->id, 'local_part' => $localPart]);
        $account->save();

        return $account;
    }

    private function assertOnlyError(string $field, TestResponse $response): void
    {
        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame([$field], array_keys($response->json('errors')));
    }

    /**
     * Asks about one field, as the page does: JSON, the Precognition headers, the form so far.
     */
    private function live(?User $actor, string $method, string $url, array $data, string $fields, mixed ...$value): TestResponse
    {
        if ($actor !== null) {
            $this->actingAs($actor);
        }

        if ($value !== []) {
            data_set($data, $fields, $value[0]);
        }

        return $this->flushHeaders()
            ->withHeaders(['Precognition' => 'true', 'Precognition-Validate-Only' => $fields])
            ->json($method, $this->siteUrl($url), $data);
    }

    /**
     * @return list<string> the statements that change a table
     */
    private function writesDuring(Closure $action): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $action();
        DB::disableQueryLog();

        return collect(DB::getQueryLog())
            ->pluck('query')
            ->reject(fn (string $sql) => Str::startsWith(Str::lower(ltrim($sql, " (\n")), ['select', 'show']))
            ->values()
            ->all();
    }
}
