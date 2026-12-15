<?php

namespace Tests\Feature\Company;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Company\Entities\Company;
use Modules\Core\Entities\User;
use Modules\Core\Enums\UserRole;
use Modules\Core\Support\CurrentCompany;
use Modules\Core\Traits\BelongsToCompany;
use Tests\DatabaseTestCase;

class CurrentCompanyTest extends DatabaseTestCase
{
    public function test_single_company_admin_has_it_as_current(): void
    {
        $company = $this->company('mazaya');
        $admin = $this->companyAdmin($company);

        $this->actingAs($admin)
            ->withSession([CurrentCompany::SESSION_KEY => $this->company('other')->id])
            ->get($this->siteUrl('/ar/admin'))
            ->assertOk();

        $this->assertSame($company->id, session(CurrentCompany::SESSION_KEY));
    }

    public function test_switching_to_an_allowed_company(): void
    {
        $first = $this->company('first');
        $second = $this->company('second');
        $admin = $this->companyAdmin($first, $second);

        $this->actingAs($admin)
            ->withSession([CurrentCompany::SESSION_KEY => $first->id])
            ->from($this->siteUrl('/ar/admin'))
            ->put($this->siteUrl('/ar/admin/current-company'), ['company_id' => $second->id])
            ->assertRedirect($this->siteUrl('/ar/admin'));

        $this->assertSame($second->id, session(CurrentCompany::SESSION_KEY));
    }

    public function test_switching_to_a_foreign_company_is_forbidden(): void
    {
        $first = $this->company('first');
        $second = $this->company('second');
        $foreign = $this->company('foreign');
        $admin = $this->companyAdmin($first, $second);

        $this->actingAs($admin)
            ->withSession([CurrentCompany::SESSION_KEY => $first->id])
            ->put($this->siteUrl('/ar/admin/current-company'), ['company_id' => $foreign->id])
            ->assertForbidden();

        $this->assertSame($first->id, session(CurrentCompany::SESSION_KEY));

        // "All companies" is a Super Admin's choice only.
        $this->actingAs($admin)
            ->put($this->siteUrl('/ar/admin/current-company'), ['company_id' => null])
            ->assertForbidden();

        $this->assertSame($first->id, session(CurrentCompany::SESSION_KEY));
    }

    public function test_super_admin_may_choose_all_companies(): void
    {
        $company = $this->company('mazaya');
        $superAdmin = $this->superAdmin();

        $this->actingAs($superAdmin)
            ->put($this->siteUrl('/ar/admin/current-company'), ['company_id' => $company->id])
            ->assertSessionHasNoErrors();
        $this->assertSame($company->id, session(CurrentCompany::SESSION_KEY));

        $this->actingAs($superAdmin)
            ->put($this->siteUrl('/ar/admin/current-company'), ['company_id' => null])
            ->assertSessionHasNoErrors();
        $this->assertNull(session(CurrentCompany::SESSION_KEY));

        $this->actingAs($superAdmin)->get($this->siteUrl('/ar/admin'))->assertOk();
        $this->assertNull(session(CurrentCompany::SESSION_KEY));
    }

    public function test_company_admin_lists_only_their_companies(): void
    {
        $own = $this->company('own');
        $this->company('foreign');

        $this->actingAs($this->companyAdmin($own));
        $this->assertSame([$own->id], Company::query()->pluck('id')->all());
        $this->assertNull(Company::query()->find($this->company('another')->id));

        $this->actingAs($this->superAdmin());
        $this->assertSame(Company::withoutGlobalScopes()->count(), Company::query()->count());
    }

    public function test_shared_props_carry_companies_and_current(): void
    {
        $first = $this->company('first');
        $second = $this->company('second');
        $this->company('foreign');
        $admin = $this->companyAdmin($first, $second);

        $this->actingAs($admin)
            ->withSession([CurrentCompany::SESSION_KEY => $second->id])
            ->get($this->siteUrl('/en/admin'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('currentCompany', ['id' => $second->id, 'name' => 'Second'])
                ->where('companies', fn ($companies) => collect($companies)->pluck('id')->sort()->values()->all() === [$first->id, $second->id]
                    && collect($companies)->firstWhere('id', $first->id)['name'] === 'First'));

        $this->actingAs($this->superAdmin())
            ->withSession([CurrentCompany::SESSION_KEY => null])
            ->get($this->siteUrl('/en/admin'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('currentCompany', null)
                ->where('companies', fn ($companies) => count($companies) === Company::withoutGlobalScopes()->count()));
    }

    /**
     * The trait on a tenant table: rows of other companies are invisible, a new row lands in the
     * current company, and nothing is ever created without a company.
     */
    public function test_tenant_scope_and_new_rows(): void
    {
        Schema::create('scoped_things', function (Blueprint $table) {
            $table->temporary();
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->string('name');
            $table->timestamps();
        });

        $own = $this->company('own');
        $foreign = $this->company('foreign');
        $current = app(CurrentCompany::class);

        // Super Admin, "All companies": sees everything, but must pick a company to create.
        $this->actingAs($this->superAdmin());
        $current->set(null);
        ScopedThing::query()->create(['name' => 'a', 'company_id' => $own->id]);
        ScopedThing::query()->create(['name' => 'b', 'company_id' => $foreign->id]);
        $this->assertSame(2, ScopedThing::query()->count());

        try {
            ScopedThing::query()->create(['name' => 'orphan']);
            $this->fail('A row without a company was created.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('company', $e->errors());
        }
        $this->assertSame(0, ScopedThing::withoutCompanyScope()->whereNull('company_id')->count());

        $current->set($foreign->id);
        $this->assertSame(['b'], ScopedThing::query()->pluck('name')->all());
        $this->assertSame($foreign->id, ScopedThing::query()->create(['name' => 'c'])->company_id);

        // Company Admin of $own only.
        $this->actingAs($this->companyAdmin($own));
        $current->set($own->id);
        $this->assertSame(['a'], ScopedThing::query()->pluck('name')->all());
        $this->assertSame(['a'], ScopedThing::query()->forCompany($own->id)->pluck('name')->all());

        // A forged session value never opens another company.
        $current->set($foreign->id);
        $this->assertSame([], ScopedThing::query()->pluck('name')->all());

        $current->set($own->id);
        $this->expectException(ValidationException::class);
        ScopedThing::query()->create(['name' => 'smuggled', 'company_id' => $foreign->id]);
    }

    public function test_exists_rule_is_limited_to_the_current_company(): void
    {
        Schema::create('scoped_things', function (Blueprint $table) {
            $table->temporary();
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->string('name');
            $table->timestamps();
        });

        $own = $this->company('own');
        $foreign = $this->company('foreign');
        $mine = ScopedThing::withoutCompanyScope()->forceCreate(['name' => 'mine', 'company_id' => $own->id]);
        $theirs = ScopedThing::withoutCompanyScope()->forceCreate(['name' => 'theirs', 'company_id' => $foreign->id]);

        $this->actingAs($this->companyAdmin($own));
        app(CurrentCompany::class)->set($own->id);

        $rule = ['id' => [CurrentCompany::exists('scoped_things')]];
        $this->assertTrue(Validator::make(['id' => $mine->id], $rule)->passes());
        $this->assertTrue(Validator::make(['id' => $theirs->id], $rule)->fails());
    }

    private function company(string $slug): Company
    {
        $company = new Company(['slug' => $slug]);
        $company->translateOrNew('en')->fill(['name' => ucfirst($slug)]);
        $company->translateOrNew('ar')->fill(['name' => $slug.' ar']);
        $company->save();

        return $company;
    }

    private function companyAdmin(Company ...$companies): User
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::COMPANY_ADMIN->value);
        $user->companies()->attach(array_map(fn (Company $company) => $company->id, $companies));

        return $user;
    }

    private function superAdmin(): User
    {
        return User::where('email', config('admin.email'))->firstOrFail();
    }
}

class ScopedThing extends Model
{
    use BelongsToCompany;

    protected $table = 'scoped_things';

    protected $fillable = ['name', 'company_id'];
}
