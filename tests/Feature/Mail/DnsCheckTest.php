<?php

namespace Tests\Feature\Mail;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Exceptions;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Mail\Entities\DnsCheck;
use Modules\Mail\Entities\Domain;
use Modules\Mail\Enums\DomainStatus;
use Modules\Mail\Interfaces\DnsResolverInterface;
use Modules\Mail\Services\DnsCheckService;
use RuntimeException;
use Tests\Concerns\MakesDomains;
use Tests\DatabaseTestCase;
use Tests\Fakes\FakeDnsResolver;

/**
 * "Check now" on a domain, the daily check of every active domain, and the 90-day history.
 * The resolver is always the fake: no network.
 */
class DnsCheckTest extends DatabaseTestCase
{
    use MakesDomains;

    public function test_check_now_button_runs_check_for_own_domain(): void
    {
        $company = $this->makeCompany('Mazaya');
        $domain = $this->makeDomain($company, 'mazayaco.ps', ['dkim_selector' => 'default']);
        $admin = $this->companyAdmin($company);
        $this->resolver((new FakeDnsResolver)->healthy('mazayaco.ps'));

        $this->actingAs($admin)
            ->from($this->siteUrl("/ar/admin/domains/{$domain->id}"))
            ->post($this->siteUrl("/ar/admin/domains/{$domain->id}/check"))
            ->assertRedirect($this->siteUrl("/ar/admin/domains/{$domain->id}"))
            ->assertSessionHas('success');

        $this->assertSame(1, DnsCheck::query()->where('domain_id', $domain->id)->count());
        $this->assertSame(DomainStatus::VERIFIED, $domain->fresh()->status);

        $this->actingAs($admin)
            ->get($this->siteUrl("/en/admin/domains/{$domain->id}"))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Mail/Domain/Show')
                ->where('lastCheck.mx_ok', true)
                ->where('lastCheck.records.spf.records', ['v=spf1 mx a -all'])
                ->where('lastCheck.records.dkim.message', 'DKIM key found.')
                ->has('history', 1));

        $this->actingAs($admin)
            ->get($this->siteUrl('/en/admin/domains'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('table.data.0.health.mx', true)
                ->where('table.data.0.health.dmarc', true));

        // Without the permission the button does nothing.
        $other = $this->companyAdmin($company);
        $other->roles->first()->revokePermissionTo('Domain Check DNS');
        $other->forgetCachedPermissions();
        $this->actingAs($other->fresh())
            ->post($this->siteUrl("/ar/admin/domains/{$domain->id}/check"))
            ->assertForbidden();
        $this->assertSame(1, DnsCheck::query()->where('domain_id', $domain->id)->count());
    }

    public function test_a_failed_lookup_is_shown_as_not_checked(): void
    {
        $company = $this->makeCompany('Mazaya');
        $domain = $this->makeDomain($company, 'mazayaco.ps', ['status' => DomainStatus::VERIFIED]);
        $admin = $this->companyAdmin($company);
        $this->resolver((new FakeDnsResolver)->healthy('mazayaco.ps')->failFor('_dmarc.mazayaco.ps'));

        $this->actingAs($admin)
            ->post($this->siteUrl("/ar/admin/domains/{$domain->id}/check"))
            ->assertSessionHas('error', __('Some records could not be checked. Try again later.'));

        $this->actingAs($admin)
            ->get($this->siteUrl("/en/admin/domains/{$domain->id}"))
            ->assertInertia(fn (Assert $page) => $page
                ->where('domain.status', DomainStatus::VERIFIED->value)
                ->where('lastCheck.records.dmarc.ok', null)
                ->where('lastCheck.records.mx.ok', true)
                ->where('history.0.dmarc', null));

        $this->actingAs($admin)
            ->get($this->siteUrl('/en/admin/domains'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('table.data.0.health.dmarc', null)
                ->where('table.data.0.health.mx', true));
    }

    public function test_check_now_on_foreign_domain_is_404(): void
    {
        $own = $this->makeCompany('Own');
        $foreign = $this->makeCompany('Foreign');
        $domain = $this->makeDomain($foreign, 'foreign.ps');
        $resolver = $this->resolver((new FakeDnsResolver)->healthy('foreign.ps'));

        $this->actingAs($this->companyAdmin($own))
            ->post($this->siteUrl("/ar/admin/domains/{$domain->id}/check"))
            ->assertNotFound();

        $this->assertSame(0, DnsCheck::query()->count());
        $this->assertSame([], $resolver->lookups);
        $this->assertSame(DomainStatus::PENDING, $domain->fresh()->status);
    }

    public function test_command_checks_every_active_domain(): void
    {
        $first = $this->makeDomain($this->makeCompany('First'), 'first.ps');
        $second = $this->makeDomain($this->makeCompany('Second'), 'second.ps', ['status' => DomainStatus::PROBLEM]);
        $inactive = $this->makeDomain($this->makeCompany('Third'), 'inactive.ps', ['status' => DomainStatus::INACTIVE]);
        $deleted = $this->makeDomain($this->makeCompany('Fourth'), 'deleted.ps');
        $deleted->delete();
        $this->resolver((new FakeDnsResolver)->healthy('first.ps')->healthy('second.ps'));

        $this->artisan('mail:check-dns')->assertSuccessful();

        $this->assertEqualsCanonicalizing([$first->id, $second->id], DnsCheck::query()->pluck('domain_id')->all());
        $this->assertSame(DomainStatus::VERIFIED, $second->fresh()->status);
        $this->assertSame(DomainStatus::INACTIVE, $inactive->fresh()->status);

        $event = $this->scheduled('mail:check-dns');
        $this->assertSame('0 3 * * *', $event->expression);
    }

    /**
     * One domain that cannot be checked is reported; the ones after it are still checked.
     */
    public function test_command_goes_on_after_a_domain_that_fails(): void
    {
        $broken = $this->makeDomain($this->makeCompany('First'), 'broken.ps');
        $second = $this->makeDomain($this->makeCompany('Second'), 'second.ps');
        $resolver = $this->resolver((new FakeDnsResolver)->healthy('second.ps'));
        Exceptions::fake();

        $this->app->instance(DnsCheckService::class, new class($resolver) extends DnsCheckService
        {
            public function check(Domain $domain): DnsCheck
            {
                return $domain->name === 'broken.ps' ? throw new RuntimeException('Cannot save this check') : parent::check($domain);
            }
        });

        $this->artisan('mail:check-dns')
            ->expectsOutputToContain('broken.ps: the check failed')
            ->assertFailed();

        $this->assertSame([$second->id], DnsCheck::query()->pluck('domain_id')->all());
        $this->assertSame(DomainStatus::VERIFIED, $second->fresh()->status);
        $this->assertSame(DomainStatus::PENDING, $broken->fresh()->status);
        Exceptions::assertReported(fn (RuntimeException $e) => $e->getMessage() === 'Cannot save this check');
    }

    public function test_old_checks_are_pruned(): void
    {
        $domain = $this->makeDomain($this->makeCompany(), 'mazayaco.ps');
        $old = DnsCheck::create(['domain_id' => $domain->id, 'checked_at' => now()->subDays(91)]);
        $recent = DnsCheck::create(['domain_id' => $domain->id, 'checked_at' => now()->subDays(89)]);

        $event = $this->scheduled('model:prune');
        $this->assertStringContainsString('DnsCheck', $event->command);
        $this->assertSame('0 0 * * *', $event->expression);

        Artisan::call('model:prune', ['--model' => [DnsCheck::class]]);

        $this->assertModelMissing($old);
        $this->assertModelExists($recent);
    }

    private function scheduled(string $command): Event
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn (Event $event) => str_contains((string) $event->command, $command));

        $this->assertNotNull($event, "{$command} is not scheduled.");

        return $event;
    }

    private function resolver(FakeDnsResolver $resolver): FakeDnsResolver
    {
        $this->app->instance(DnsResolverInterface::class, $resolver);

        return $resolver;
    }
}
