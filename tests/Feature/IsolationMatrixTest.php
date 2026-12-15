<?php

namespace Tests\Feature;

use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Modules\Company\Entities\Company;
use Modules\Core\Entities\User;
use Modules\Core\Enums\UserRole;
use Modules\Employee\Entities\Department;
use Modules\Employee\Entities\Employee;
use Modules\Employee\Entities\ProfileRequest;
use Modules\Employee\Enums\ProfileRequestStatus;
use Modules\Mail\Entities\Account;
use Modules\Mail\Entities\Domain;
use Modules\Signature\Entities\Template;
use Spatie\Permission\Models\Permission;
use Tests\Concerns\MakesCompanies;
use Tests\DatabaseTestCase;

/**
 * Every admin route that takes a company-owned record, read from the router itself: a route added
 * later is covered without touching this test. The actor holds every permission, so only the
 * company isolation can refuse, and it must answer 404 as if the record did not exist.
 */
class IsolationMatrixTest extends DatabaseTestCase
{
    use MakesCompanies;

    private const TENANT_PARAMETERS = ['company', 'department', 'employee', 'domain', 'account', 'profileRequest', 'template'];

    public function test_every_route_with_a_record_of_another_company_is_404(): void
    {
        $own = $this->recordsOf($this->makeCompany('Company A'), 'company-a.test');
        $foreign = $this->recordsOf($this->makeCompany('Company B'), 'company-b.test');

        $admin = User::factory()->create();
        $admin->assignRole(UserRole::COMPANY_ADMIN->value);
        $admin->givePermissionTo(Permission::all());
        $admin->companies()->attach($own['company']);

        $routes = $this->tenantRoutes();

        // Edit, update and destroy of the six entities at least, approve and reject of a request.
        $this->assertGreaterThanOrEqual(17, $routes->count());
        $this->assertEqualsCanonicalizing(self::TENANT_PARAMETERS, $routes->map(fn (RoutingRoute $route) => $route->parameterNames()[1])->unique()->values()->all());

        foreach ($routes as $route) {
            $parameter = $route->parameterNames()[1];
            $method = $route->methods()[0];
            $url = $this->siteUrl('/'.Str::replace(['{locale}', '{'.$parameter.'}'], ['ar', $foreign[$parameter]->getKey()], $route->uri()));

            $status = $this->actingAs($admin)->call($method, $url)->getStatusCode();

            $this->assertSame(404, $status, "{$method} {$route->uri()} must be 404 for another company.");
        }

        foreach ($foreign as $parameter => $record) {
            $this->assertNotNull($record->newQueryWithoutScopes()->when(method_exists($record, 'trashed'), fn ($query) => $query->whereNull('deleted_at'))->find($record->getKey()), "The other company's {$parameter} must be untouched.");
        }

        $this->assertSame(ProfileRequestStatus::PENDING, $foreign['profileRequest']->fresh()->status);
    }

    /**
     * A restore route binds deleted records: another company's is a 404 too, and stays deleted.
     */
    public function test_every_restore_route_with_a_deleted_record_of_another_company_is_404(): void
    {
        $own = $this->recordsOf($this->makeCompany('Company A'), 'company-a.test');
        $foreign = $this->recordsOf($this->makeCompany('Company B'), 'company-b.test');

        $admin = User::factory()->create();
        $admin->assignRole(UserRole::COMPANY_ADMIN->value);
        $admin->givePermissionTo(Permission::all());
        $admin->companies()->attach($own['company']);

        $routes = $this->tenantRoutes()->filter(fn (RoutingRoute $route) => Str::endsWith($route->uri(), '/restore'));
        $this->assertEqualsCanonicalizing(['employee', 'domain', 'account', 'template'], $routes->map(fn (RoutingRoute $route) => $route->parameterNames()[1])->values()->all());

        foreach ($routes as $route) {
            $parameter = $route->parameterNames()[1];
            $restore = fn (int $id) => $this->actingAs($admin)
                ->call($route->methods()[0], $this->siteUrl('/'.Str::replace(['{locale}', '{'.$parameter.'}'], ['ar', $id], $route->uri())))
                ->getStatusCode();

            $foreign[$parameter]->delete();
            $own[$parameter]->delete();

            $this->assertSame(404, $restore($foreign[$parameter]->getKey()), "{$route->uri()} must be 404 for another company.");
            $this->assertSoftDeleted($foreign[$parameter]);

            // Their own is found: only a Super Admin handles domains, so that one is refused by its policy.
            $this->assertSame($parameter === 'domain' ? 403 : 302, $restore($own[$parameter]->getKey()), $route->uri());
            $own[$parameter]->restore();
        }
    }

    /**
     * The same actor opens their own records: the 404s above come from the company, not from a
     * broken URL.
     */
    public function test_the_same_pages_open_for_the_own_company(): void
    {
        $own = $this->recordsOf($this->makeCompany('Company A'), 'company-a.test');

        $admin = User::factory()->create();
        $admin->assignRole(UserRole::COMPANY_ADMIN->value);
        $admin->givePermissionTo(Permission::all());
        $admin->companies()->attach($own['company']);

        foreach (['companies' => 'company', 'departments' => 'department', 'employees' => 'employee', 'domains' => 'domain', 'accounts' => 'account', 'templates' => 'template'] as $path => $parameter) {
            $status = $this->actingAs($admin)
                // Only a Super Admin edits a domain: its own page is the one a Company Admin opens.
                ->get($this->siteUrl("/ar/admin/{$path}/{$own[$parameter]->getKey()}".($path === 'domains' ? '' : '/edit')))
                ->getStatusCode();

            $this->assertSame(200, $status, "{$path} must open for the own record.");
        }
    }

    /**
     * @return \Illuminate\Support\Collection<int, RoutingRoute>
     */
    private function tenantRoutes(): \Illuminate\Support\Collection
    {
        return collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RoutingRoute $route) => Str::startsWith($route->uri(), '{locale}/admin/')
                && count($route->parameterNames()) === 2
                && in_array($route->parameterNames()[1], self::TENANT_PARAMETERS, true))
            ->values();
    }

    /**
     * One record of every company-owned entity.
     *
     * @return array{company: Company, department: Department, employee: Employee, domain: Domain, account: Account, profileRequest: ProfileRequest, template: Template}
     */
    private function recordsOf(Company $company, string $domainName): array
    {
        $department = new Department(['company_id' => $company->id]);
        $employee = new Employee(['company_id' => $company->id]);

        foreach (['ar', 'en'] as $locale) {
            $department->translateOrNew($locale)->fill(['name' => 'Sales']);
            $employee->translateOrNew($locale)->fill(['first_name' => 'Shadi', 'last_name' => 'Test']);
        }

        $department->save();
        $employee->save();

        $domain = new Domain(['company_id' => $company->id, 'name' => $domainName]);
        $domain->save();

        $account = new Account(['domain_id' => $domain->id, 'local_part' => 'shadi']);
        $account->save();

        $profileRequest = new ProfileRequest(['company_id' => $company->id, 'employee_id' => $employee->id, 'changes' => ['extension' => ['old' => null, 'new' => '100']]]);
        $profileRequest->save();

        $template = new Template(['company_id' => $company->id, 'name' => 'Template', 'layout' => 'photo-side', 'settings' => []]);
        $template->save();

        return compact('company', 'department', 'employee', 'domain', 'account', 'profileRequest', 'template');
    }
}
