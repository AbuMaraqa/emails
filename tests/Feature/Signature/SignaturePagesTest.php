<?php

namespace Tests\Feature\Signature;

use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Company\Entities\Company;
use Modules\Core\Entities\User;
use Modules\Core\Enums\UserRole;
use Modules\Core\Support\CurrentCompany;
use Modules\Employee\Entities\Employee;
use Modules\Employee\Enums\EmployeeStatus;
use Modules\Mail\Entities\Account;
use Modules\Mail\Enums\AccountStatus;
use Modules\Mail\Enums\AccountType;
use Modules\Signature\Entities\Template;
use Modules\Signature\Services\SignatureRenderer;
use RuntimeException;
use Tests\Concerns\MakesSignatures;
use Tests\DatabaseTestCase;

/**
 * Where a finished signature is taken from: the list of every account, the pages of one account and
 * one employee, and the employee's own page. Each shows only what its viewer may have, and says in
 * plain words why there is none.
 */
class SignaturePagesTest extends DatabaseTestCase
{
    use MakesSignatures;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('media');
        Storage::fake('media-private');
    }

    public function test_admin_sees_signatures_of_own_company_only(): void
    {
        [$company, $employee, $account] = $this->signedCompany('Mazaya', 'mazayaco.ps', 'Shadi');
        [$foreign] = $this->signedCompany('Other', 'other.ps', 'Stranger');
        $admin = $this->companyAdmin($company);

        foreach (['', '?filter[company]='.$foreign->id, '?filter[search]=stranger'] as $i => $query) {
            $this->actingAs($admin)->get($this->siteUrl('/ar/admin/signatures'.$query))
                ->assertOk()
                ->assertDontSee('Stranger Test')
                ->assertInertia(fn (Assert $page) => $page->component('Signature/Signature/Index')->where('table.meta.total', $i === 0 ? 1 : 0));
        }

        $this->actingAs($admin)->get($this->siteUrl('/ar/admin/signatures?filter[search]=shadi'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('table.data.0.email', 'shadi@mazayaco.ps')
                ->where('table.data.0.employee', 'Shadi Test')
                ->where('table.data.0.reason', null)
                ->has('table.data.0.signatures', 1)
                ->where('table.data.0.signatures.0.dir', 'rtl')
                ->where('table.data.0.signatures.0.html', fn (string $html) => str_contains($html, 'Shadi Test')));

        // The pages of the account and of the employee carry the same.
        foreach (["accounts/{$account->id}", "employees/{$employee->id}"] as $path) {
            $this->actingAs($admin)->get($this->siteUrl("/ar/admin/{$path}/edit"))
                ->assertInertia(fn (Assert $page) => $page->where('signatures.0.email', 'shadi@mazayaco.ps')->has('signatures.0.signatures', 1));
        }

        // An IT Admin copies signatures too; someone without the permission gets none of it.
        $this->actingAs($this->itAdmin($company))->get($this->siteUrl('/ar/admin/signatures'))->assertOk();
        $admin->roles->first()->revokePermissionTo('Signature View List');
        $viewer = User::query()->findOrFail($admin->id);
        $this->actingAs($viewer)->get($this->siteUrl('/ar/admin/signatures'))->assertForbidden();
        $this->actingAs($viewer)->get($this->siteUrl("/ar/admin/accounts/{$account->id}/edit"))->assertInertia(fn (Assert $page) => $page->where('signatures', null));
        $this->actingAs($viewer)->get($this->siteUrl("/ar/admin/employees/{$employee->id}/edit"))->assertInertia(fn (Assert $page) => $page->where('signatures', null));

        // A Super Admin in "All companies" sees them all, and may choose one company.
        $super = fn (string $query) => $this->actingAs($this->superAdmin())->withSession([CurrentCompany::SESSION_KEY => null])->get($this->siteUrl('/ar/admin/signatures'.$query));
        $super('')->assertInertia(fn (Assert $page) => $page->where('table.meta.total', 2)->has('companyOptions', 2));
        $super('?filter[company]='.$foreign->id)->assertInertia(fn (Assert $page) => $page->where('table.meta.total', 1)->where('table.data.0.email', 'stranger@other.ps'));
    }

    public function test_employee_sees_only_own_signatures(): void
    {
        [$company, $employee, , $user] = $this->signedCompany('Mazaya', 'mazayaco.ps', 'Shadi');
        $colleague = $this->makeEmployee($company, 'Colleague');
        $this->makeAccount($company->domains()->withoutCompanyScope()->first(), 'colleague', ['employee_id' => $colleague->id]);
        $this->signedCompany('Other', 'other.ps', 'Stranger');

        $response = $this->actingAs($user)->get($this->siteUrl('/ar/me'))
            ->assertOk()
            ->assertDontSee('Colleague')
            ->assertDontSee('Stranger')
            // The name a template has in the admin's list is not for employees.
            ->assertDontSee('Internal name')
            ->assertInertia(fn (Assert $page) => $page
                ->has('signatures', 1)
                ->where('signatures.0.email', 'shadi@mazayaco.ps')
                ->has('signatures.0.signatures', 1)
                ->where('signatures.0.signatures.0.html', fn (string $html) => str_contains($html, 'Shadi Test')));

        $signature = $response->viewData('page')['props']['signatures'][0];
        $this->assertEqualsCanonicalizing(['email', 'signatures', 'reason', 'images_public'], array_keys($signature));
        $this->assertEqualsCanonicalizing(['locale', 'native', 'dir', 'html'], array_keys($signature['signatures'][0]));

        $this->actingAs($user)->get($this->siteUrl('/ar/admin/signatures'))->assertForbidden();

        // Without one: said plainly, with nothing to open.
        Template::withoutCompanyScope()->where('company_id', $company->id)->sole()->archive();
        $this->actingAs($user)->get($this->siteUrl('/ar/me'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('signatures.0.signatures', 0)
                ->where('signatures.0.reason', ['text' => __('Your company has not published a signature yet. It shows here when it does.', [], 'ar'), 'action' => null]));
    }

    public function test_employee_copies_the_signature_of_a_shared_mailbox_they_answer_for(): void
    {
        [, $employee, $account, $user] = $this->signedCompany('Mazaya', 'mazayaco.ps', 'Shadi');
        $this->makeAccount($account->domain()->withoutGlobalScopes()->first(), 'info', ['employee_id' => $employee->id, 'type' => AccountType::SHARED]);

        $signatures = collect($this->actingAs($user)->get($this->siteUrl('/ar/me'))->assertOk()->viewData('page')['props']['signatures'])->keyBy('email');

        $this->assertStringContainsString('Shadi Test', $signatures['shadi@mazayaco.ps']['signatures'][0]['html']);
        $this->assertStringContainsString('Mazaya', $signatures['info@mazayaco.ps']['signatures'][0]['html']);
        $this->assertStringNotContainsString('Shadi', $signatures['info@mazayaco.ps']['signatures'][0]['html']);
    }

    public function test_account_without_template_says_why(): void
    {
        $company = $this->makeCompany('Mazaya');
        $employee = $this->makeEmployee($company, 'Shadi');
        $account = $this->makeAccount($this->makeDomain($company, 'mazayaco.ps'), 'shadi', ['employee_id' => $employee->id]);
        $admin = $this->companyAdmin($company);
        $reason = fn (User $viewer) => $this->actingAs($viewer)->get($this->siteUrl('/en/admin/signatures'))
            ->assertOk()->viewData('page')['props']['table']['data'][0]['reason'];

        $none = $reason($admin);
        $this->assertSame('This company has no published signature yet.', $none['text']);
        $this->assertStringEndsWith("/en/admin/templates/add?company={$company->id}", $none['action']['url']);
        // Whoever may not make one is only told.
        $this->assertNull($reason($this->itAdmin($company))['action']);

        // A draft is there: it only waits to be published.
        $template = $this->makeTemplate($company);
        $company->update(['signature_template_id' => $template->id]);
        $this->assertStringEndsWith("/en/admin/templates/{$template->id}/edit", $reason($admin)['action']['url']);

        // Published, and there is still none: it could not be drawn.
        Queue::fake();
        $template->publish($admin);
        $this->assertSame('The signature could not be prepared.', $reason($admin)['text']);

        $employee->update(['status' => EmployeeStatus::INACTIVE]);
        $this->assertSame('The employee of this account is not active, so it has no signature.', $reason($admin)['text']);
        $account->update(['status' => AccountStatus::SUSPENDED]);
        $this->assertSame('This mail account is suspended or deleted, so it has no signature.', $reason($admin)['text']);

        $this->actingAs($admin)->get($this->siteUrl('/en/admin/signatures?filter[ready]=1'))->assertInertia(fn (Assert $page) => $page->where('table.meta.total', 0));
        $this->actingAs($admin)->get($this->siteUrl('/en/admin/signatures?filter[ready]=0'))->assertInertia(fn (Assert $page) => $page->where('table.meta.total', 1));
    }

    /**
     * A signature that could not be drawn says so, to everyone who looks for it, and whoever may
     * publish tries again from there.
     */
    public function test_a_signature_that_could_not_be_drawn_is_tried_again(): void
    {
        [$company, $employee, $account, $user] = $this->signedCompany('Mazaya', 'mazayaco.ps', 'Shadi');
        $admin = $this->companyAdmin($company);
        $url = $this->siteUrl("/en/admin/signatures/{$account->id}/render");
        $row = fn (User $viewer) => $this->actingAs($viewer)->get($this->siteUrl('/en/admin/signatures'))->assertOk()->viewData('page')['props']['table']['data'][0];
        $mine = fn () => $this->actingAs($user)->get($this->siteUrl('/en/me'))->assertOk()->viewData('page')['props']['signatures'][0];
        $this->assertNull($row($admin)['reason']);

        // The change is saved, and the signature keeps what it said before.
        $this->app->bind(SignatureRenderer::class, fn () => throw new RuntimeException('cannot draw'));
        $employee->refresh()->update(['work_phone' => '02 888 8888']);

        $retry = ['label' => 'Try again', 'url' => route('signatures.render', ['locale' => 'en', 'account' => $account->id]), 'method' => 'post'];
        $this->assertCount(1, $row($admin)['signatures']);
        $this->assertSame(['text' => 'The last changes could not be put in this signature.', 'action' => $retry], $row($admin)['reason']);
        $this->assertNull($row($this->itAdmin($company))['reason']['action']);
        $this->assertSame(['text' => 'The last changes could not be put in this signature. Tell whoever manages the signatures in your company.', 'action' => null], $mine()['reason']);

        // Without any stored signature.
        $account->signatures()->delete();
        $this->assertSame(['text' => 'The signature could not be prepared.', 'action' => $retry], $row($admin)['reason']);
        $this->assertSame(['text' => 'The signature could not be prepared. Tell whoever manages the signatures in your company.', 'action' => null], $mine()['reason']);

        // Trying again: still broken, then mended.
        $this->actingAs($user)->post($url)->assertForbidden();
        $this->actingAs($this->itAdmin($company))->post($url)->assertForbidden();
        $this->actingAs($admin)->post($url)->assertSessionHas('error', 'The signature could not be prepared. Try again later.');
        $this->app->bind(SignatureRenderer::class);
        $this->actingAs($admin)->post($url)->assertSessionHas('success', 'The signature is ready.');

        $this->assertNull($row($admin)['reason']);
        $this->assertStringContainsString('02 888 8888', $row($admin)['signatures'][0]['html']);

        // One of two languages is missing: not everything is there.
        $account->refresh()->update(['signature_locales' => ['ar', 'en']]);
        $account->signatures()->where('locale', 'en')->delete();
        $this->assertSame($retry, $row($admin)['reason']['action']);
    }

    /**
     * Why each account has none is found for the whole page at once, however many there are: in one
     * company, and for a Super Admin with every account in another company.
     */
    public function test_a_long_list_without_signatures_asks_no_more_than_a_short_one(): void
    {
        $company = $this->makeCompany('Mazaya');
        $company->update(['signature_template_id' => $this->makeTemplate($company)->id]);
        $domain = $this->makeDomain($company, 'mazayaco.ps');
        $admin = $this->companyAdmin($company);
        $add = function (int $from, int $to) use ($company, $domain): void {
            foreach (range($from, $to) as $i) {
                $employee = $this->makeEmployee($company, "Employee {$i}", 'Test', ['department_id' => $this->makeDepartment($company, "Department {$i}")->id, 'status' => $i % 2 ? EmployeeStatus::ACTIVE : EmployeeStatus::INACTIVE]);
                $this->makeAccount($domain, "e{$i}", ['employee_id' => $employee->id]);
                $other = $this->makeCompany("Company {$i}");
                $other->update(['signature_template_id' => $this->makeTemplate($other)->id]);
                $this->makeAccount($this->makeDomain($other, "c{$i}.ps"), 'info');
            }
        };
        $count = fn (User $user) => $this->countQueries($user, '/ar/admin/signatures?perPage=100');

        $add(1, 5);
        $this->withSession([CurrentCompany::SESSION_KEY => null]);
        $count($this->superAdmin());
        $few = [$count($this->superAdmin())];
        $this->withSession([CurrentCompany::SESSION_KEY => $company->id]);
        $few[] = $count($admin);

        auth()->logout();
        $add(6, 50);
        $this->withSession([CurrentCompany::SESSION_KEY => null]);
        $many = [$count($this->superAdmin())];
        $this->withSession([CurrentCompany::SESSION_KEY => $company->id]);
        $many[] = $count($admin);

        $this->assertSame($few, $many);
        $this->assertLessThan(60, max($many));
    }

    public function test_both_languages_are_listed(): void
    {
        [$company, , $account] = $this->signedCompany('Mazaya', 'mazayaco.ps', 'Shadi');
        $admin = $this->companyAdmin($company);
        $save = fn (array $values) => $this->actingAs($admin)->put($this->siteUrl("/ar/admin/accounts/{$account->id}"), [
            'local_part' => 'shadi', 'domain_id' => $account->domain_id, 'employee_id' => $account->employee_id, 'type' => 1, 'status' => 1, ...$values,
        ]);

        $save(['signature_locales' => ['ar', 'en'], 'default_signature_locale' => 'en'])->assertSessionHasNoErrors();

        // The default one first.
        $this->actingAs($admin)->get($this->siteUrl('/ar/admin/signatures'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('table.data.0.signatures.0.locale', 'en')
                ->where('table.data.0.signatures.0.dir', 'ltr')
                ->where('table.data.0.signatures.1.locale', 'ar'));
        $this->actingAs($admin)->get($this->siteUrl("/ar/admin/accounts/{$account->id}/edit"))
            ->assertInertia(fn (Assert $page) => $page->where('account.signature_locales', ['ar', 'en'])->where('account.default_signature_locale', 'en'));

        // The default is one of the chosen, of the languages there are, and at least one is chosen.
        $save(['signature_locales' => ['ar'], 'default_signature_locale' => 'en'])->assertSessionHasErrors('default_signature_locale');
        $save(['signature_locales' => ['ar', 'fr'], 'default_signature_locale' => 'ar'])->assertSessionHasErrors('signature_locales.1');
        $save(['signature_locales' => [], 'default_signature_locale' => 'ar'])->assertSessionHasErrors('signature_locales');
        $save(['signature_locales' => ['ar']])->assertSessionHasErrors('default_signature_locale');
        $this->assertSame(['ar', 'en'], $account->fresh()->signatureLocales());

        // A request that says nothing about them leaves them as they are.
        $save([])->assertSessionHasNoErrors();
        $this->assertSame(['ar', 'en'], $account->fresh()->signatureLocales());

        $save(['signature_locales' => ['ar'], 'default_signature_locale' => 'ar'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->get($this->siteUrl('/ar/admin/signatures'))->assertInertia(fn (Assert $page) => $page->has('table.data.0.signatures', 1));
    }

    /**
     * A copied signature loads its images from this site's address: a local copy says so.
     */
    public function test_a_local_copy_warns_about_the_images(): void
    {
        [$company] = $this->signedCompany('Mazaya', 'mazayaco.ps', 'Shadi');
        $admin = $this->companyAdmin($company);

        foreach (['http://127.0.0.1:8760' => false, 'https://mail.example.com' => true] as $address => $public) {
            $page = $this->siteUrl('/ar/admin/signatures');
            config(['app.url' => $address]);
            $this->actingAs($admin)->get($page)->assertInertia(fn (Assert $page) => $page->where('table.data.0.images_public', $public));
            config(['app.url' => 'http://127.0.0.1:8760']);
        }
    }

    /**
     * A company whose one employee, with a sign-in and a mail account, has a published signature.
     *
     * @return array{0: Company, 1: Employee, 2: Account, 3: User}
     */
    private function signedCompany(string $name, string $domain, string $firstName): array
    {
        $company = $this->makeCompany($name);
        [$employee, $user] = $this->linkedEmployee($company, $firstName);
        $account = $this->makeAccount($this->makeDomain($company, $domain), strtolower($firstName), ['employee_id' => $employee->id]);
        $template = $this->makeTemplate($company, 'Internal name');
        $company->update(['signature_template_id' => $template->id]);
        $template->publish($this->superAdmin());

        return [$company, $employee, $account, $user];
    }

    private function itAdmin(Company $company): User
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::IT_ADMIN->value);
        $user->companies()->attach($company->id);

        return $user;
    }
}
