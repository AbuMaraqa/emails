<?php

namespace Tests\Feature\Mail;

use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Company\Entities\Company;
use Modules\Core\Support\CurrentCompany;
use Modules\Mail\Entities\Domain;
use Modules\Mail\Entities\ServerConnection;
use Modules\Mail\Enums\DomainStatus;
use Modules\Mail\Enums\MailProvider;
use Tests\Concerns\MakesDomains;
use Tests\DatabaseTestCase;

/**
 * A Super Admin adds, moves and deletes domains; a Company Admin sees only their own company's
 * domains and never another company's (404).
 */
class DomainPagesTest extends DatabaseTestCase
{
    use MakesDomains;

    public function test_super_admin_adds_domain_to_company(): void
    {
        $company = $this->makeCompany('Mazaya');

        $this->actingAs($this->superAdmin())
            ->post($this->siteUrl('/ar/admin/domains'), $this->payload($company, ['name' => ' MazayaCo.PS ']))
            ->assertSessionHasNoErrors()
            ->assertRedirect('/ar/admin/domains');

        $domain = Domain::withoutCompanyScope()->where('name', 'mazayaco.ps')->firstOrFail();

        $this->assertSame($company->id, $domain->company_id);
        $this->assertSame(DomainStatus::PENDING, $domain->status);
        $this->assertSame('default', $domain->dkim_selector);
        $this->assertSame($this->superAdmin()->id, $domain->created_by);

        $this->actingAs($this->superAdmin())
            ->get($this->siteUrl('/en/admin/domains'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Mail/Domain/Index')
                ->where('table.data.0.name', 'mazayaco.ps')
                ->where('table.data.0.company', 'Mazaya'));

        // The same name again, in any case, is refused.
        $this->actingAs($this->superAdmin())
            ->post($this->siteUrl('/ar/admin/domains'), $this->payload($company, ['name' => 'MAZAYACO.ps']))
            ->assertSessionHasErrors('name');

        // A record is never made without its company.
        $this->actingAs($this->superAdmin())
            ->post($this->siteUrl('/ar/admin/domains'), $this->payload($company, ['name' => 'other.ps', 'company_id' => null]))
            ->assertSessionHasErrors('company_id');
        $this->assertFalse(Domain::withoutCompanyScope()->where('name', 'other.ps')->exists());
    }

    public function test_domain_name_must_be_a_hostname(): void
    {
        $company = $this->makeCompany();

        foreach (['http://x', 'x', '-a.com', 'a..com', 'mail.example.com/', 'example.c', 'ex ample.com'] as $name) {
            $this->actingAs($this->superAdmin())
                ->post($this->siteUrl('/ar/admin/domains'), $this->payload($company, ['name' => $name]))
                ->assertSessionHasErrors('name');
        }

        $this->actingAs($this->superAdmin())
            ->post($this->siteUrl('/ar/admin/domains'), $this->payload($company, ['name' => 'example.com', 'dkim_selector' => 'bad selector']))
            ->assertSessionHasErrors('dkim_selector');

        $this->assertSame(0, Domain::withoutCompanyScope()->count());
    }

    public function test_company_admin_sees_only_own_domains_and_cannot_add(): void
    {
        $own = $this->makeCompany('Own');
        $foreign = $this->makeCompany('Foreign');
        $ownDomain = $this->makeDomain($own, 'own.ps');
        $this->makeDomain($foreign, 'foreign.ps');
        $admin = $this->companyAdmin($own);

        $this->actingAs($admin)
            ->get($this->siteUrl('/ar/admin/domains'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('table.meta.total', 1)
                ->where('table.data.0.id', $ownDomain->id)
                ->where('companyOptions', fn ($options) => collect($options)->pluck('value')->all() === [$own->id]));

        $this->actingAs($admin)->get($this->siteUrl("/ar/admin/domains/{$ownDomain->id}"))->assertOk();

        $this->actingAs($admin)->get($this->siteUrl('/ar/admin/domains/add'))->assertForbidden();
        $this->actingAs($admin)->post($this->siteUrl('/ar/admin/domains'), $this->payload($own, ['name' => 'new.ps']))->assertForbidden();
        $this->actingAs($admin)->get($this->siteUrl("/ar/admin/domains/{$ownDomain->id}/edit"))->assertForbidden();
        $this->actingAs($admin)->delete($this->siteUrl("/ar/admin/domains/{$ownDomain->id}"))->assertForbidden();

        // Holding the permissions through a custom grant is still not enough: domains are the Super Admin's.
        $admin->givePermissionTo('Domain Create', 'Domain Update', 'Domain Delete');
        $this->actingAs($admin)->post($this->siteUrl('/ar/admin/domains'), $this->payload($own, ['name' => 'new.ps']))->assertForbidden();
        $this->actingAs($admin)
            ->put($this->siteUrl("/ar/admin/domains/{$ownDomain->id}"), $this->payload($own, ['name' => 'renamed.ps']))
            ->assertForbidden();
        $this->actingAs($admin)->delete($this->siteUrl("/ar/admin/domains/{$ownDomain->id}"))->assertForbidden();

        $this->assertFalse(Domain::withoutCompanyScope()->where('name', 'new.ps')->exists());
        $this->assertSame('own.ps', $ownDomain->fresh()->name);
        $this->assertNotSoftDeleted($ownDomain);
    }

    public function test_domain_of_other_company_is_404(): void
    {
        $own = $this->makeCompany('Own');
        $foreign = $this->makeCompany('Foreign');
        $foreignDomain = $this->makeDomain($foreign, 'foreign.ps');
        $admin = $this->companyAdmin($own);
        $admin->givePermissionTo('Domain Update', 'Domain Delete');

        $this->actingAs($admin)->get($this->siteUrl("/ar/admin/domains/{$foreignDomain->id}"))->assertNotFound();
        $this->actingAs($admin)->get($this->siteUrl("/ar/admin/domains/{$foreignDomain->id}/edit"))->assertNotFound();
        $this->actingAs($admin)
            ->put($this->siteUrl("/ar/admin/domains/{$foreignDomain->id}"), $this->payload($own, ['name' => 'stolen.ps']))
            ->assertNotFound();
        $this->actingAs($admin)->delete($this->siteUrl("/ar/admin/domains/{$foreignDomain->id}"))->assertNotFound();

        $this->actingAs($admin)
            ->get($this->siteUrl('/ar/admin/domains?filter[company]='.$foreign->id))
            ->assertInertia(fn (Assert $page) => $page->where('table.meta.total', 0));

        $this->assertSame('foreign.ps', $foreignDomain->fresh()->name);
        $this->assertSame($foreign->id, $foreignDomain->fresh()->company_id);
        $this->assertNotSoftDeleted($foreignDomain);
    }

    public function test_super_admin_edits_moves_and_deletes_a_domain(): void
    {
        $first = $this->makeCompany('First');
        $second = $this->makeCompany('Second');
        $domain = $this->makeDomain($first, 'first.ps');

        $this->actingAs($this->superAdmin())->get($this->siteUrl("/ar/admin/domains/{$domain->id}/edit"))->assertOk();

        $this->actingAs($this->superAdmin())
            ->put($this->siteUrl("/ar/admin/domains/{$domain->id}"), $this->payload($second, ['name' => 'First.PS', 'dkim_selector' => 'Mail', 'active' => false]))
            ->assertSessionHasNoErrors()
            ->assertRedirect('/ar/admin/domains');

        $domain = Domain::withoutCompanyScope()->findOrFail($domain->id);
        $this->assertSame($second->id, $domain->company_id);
        $this->assertSame('mail', $domain->dkim_selector);
        $this->assertSame(DomainStatus::INACTIVE, $domain->status);

        // Switched on again, it waits for its next check.
        $this->actingAs($this->superAdmin())
            ->put($this->siteUrl("/ar/admin/domains/{$domain->id}"), $this->payload($second, ['name' => 'first.ps']))
            ->assertSessionHasNoErrors();
        $this->assertSame(DomainStatus::PENDING, $domain->fresh()->status);

        $this->actingAs($this->superAdmin())->delete($this->siteUrl("/ar/admin/domains/{$domain->id}"))->assertSessionHas('success');
        $this->assertSoftDeleted($domain);
    }

    public function test_company_with_domains_cannot_be_deleted(): void
    {
        $company = $this->makeCompany('Mazaya');
        $other = $this->makeCompany('Other');
        $domain = $this->makeDomain($company, 'mazayaco.ps');

        // Working in another company must not hide the domains from the check.
        $this->actingAs($this->superAdmin())
            ->withSession([CurrentCompany::SESSION_KEY => $other->id])
            ->delete($this->siteUrl("/ar/admin/companies/{$company->id}"))
            ->assertSessionHas('error', __('This company still has domains.'));

        $this->assertNotSoftDeleted($company);

        $domain->delete();

        $this->actingAs($this->superAdmin())
            ->delete($this->siteUrl("/ar/admin/companies/{$company->id}"))
            ->assertSessionHas('success');

        $this->assertSoftDeleted($company);
    }

    public function test_server_connection_credentials_are_encrypted_and_hidden(): void
    {
        $connection = ServerConnection::create([
            'name' => 'FastPanel',
            'provider' => MailProvider::FASTPANEL,
            'base_url' => 'https://panel.example.com',
            'credentials' => ['token' => 'very-secret-token'],
        ]);

        $raw = DB::table(config('mail.table_prefix') . 'server_connections')->where('id', $connection->id)->value('credentials');

        $this->assertNotNull($raw);
        $this->assertStringNotContainsString('very-secret-token', $raw);
        $this->assertSame(['token' => 'very-secret-token'], $connection->fresh()->credentials);
        $this->assertArrayNotHasKey('credentials', $connection->fresh()->toArray());
        $this->assertStringNotContainsString('very-secret-token', $connection->fresh()->toJson());

        // Nor does the audit log keep it.
        $this->assertFalse(DB::table('activity_log')->where('properties', 'like', '%very-secret-token%')->exists());
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(Company $company, array $overrides = []): array
    {
        return array_replace([
            'name' => 'mazayaco.ps',
            'company_id' => $company->id,
            'dkim_selector' => 'default',
            'active' => true,
        ], $overrides);
    }
}
