<?php

namespace Tests\Unit\Mail;

use Modules\Mail\Entities\DnsCheck;
use Modules\Mail\Enums\DomainStatus;
use Modules\Mail\Interfaces\DnsResolverInterface;
use Modules\Mail\Services\DnsCheckService;
use Tests\Concerns\MakesDomains;
use Tests\DatabaseTestCase;
use Tests\Fakes\FakeDnsResolver;

/**
 * The read-only DNS check against a fake resolver: MX, one SPF, DMARC, and DKIM for the domain's
 * selector. A domain is verified when MX, SPF and DMARC are right.
 */
class DnsCheckServiceTest extends DatabaseTestCase
{
    use MakesDomains;

    public function test_all_records_present_is_verified(): void
    {
        $domain = $this->makeDomain($this->makeCompany(), 'mazayaco.ps', ['dkim_selector' => 'default']);
        $resolver = $this->resolver((new FakeDnsResolver)->healthy('mazayaco.ps'));

        $check = app(DnsCheckService::class)->check($domain);

        $this->assertInstanceOf(DnsCheck::class, $check);
        $this->assertTrue($check->exists);
        $this->assertTrue($check->mx_ok);
        $this->assertTrue($check->spf_ok);
        $this->assertTrue($check->dkim_ok);
        $this->assertTrue($check->dmarc_ok);
        $this->assertNull($check->connect_ok);
        $this->assertNotNull($check->checked_at);
        $this->assertSame(['10 mail.mazayaco.ps'], $check->result['mx']['records']);
        $this->assertSame(['v=spf1 mx a -all'], $check->result['spf']['records']);
        $this->assertSame('_dmarc.mazayaco.ps', $check->result['dmarc']['host']);
        $this->assertSame('default._domainkey.mazayaco.ps', $check->result['dkim']['host']);

        $domain->refresh();
        $this->assertSame(DomainStatus::VERIFIED, $domain->status);
        $this->assertNotNull($domain->verified_at);
        $this->assertNotNull($domain->last_checked_at);

        // Only the domain's own names were asked for.
        $this->assertEqualsCanonicalizing(
            ['mazayaco.ps', '_dmarc.mazayaco.ps', 'default._domainkey.mazayaco.ps'],
            array_values(array_unique(array_column($resolver->lookups, 0))),
        );
    }

    public function test_two_spf_records_fail(): void
    {
        $domain = $this->makeDomain($this->makeCompany(), 'mazayaco.ps', ['dkim_selector' => 'default']);
        $this->resolver((new FakeDnsResolver)->healthy('mazayaco.ps')->txt('mazayaco.ps', 'v=spf1 include:_spf.google.com ~all'));

        $check = app(DnsCheckService::class)->check($domain);

        $this->assertFalse($check->spf_ok);
        $this->assertTrue($check->mx_ok);
        $this->assertTrue($check->dmarc_ok);
        $this->assertCount(2, $check->result['spf']['records']);
        $this->assertSame('More than one SPF record found. Keep only one.', $check->result['spf']['message']);
        $this->assertSame(DomainStatus::PROBLEM, $domain->fresh()->status);
        $this->assertNull($domain->fresh()->verified_at);
    }

    public function test_missing_dmarc_is_problem(): void
    {
        $domain = $this->makeDomain($this->makeCompany(), 'mazayaco.ps');
        $this->resolver((new FakeDnsResolver)->mx('mazayaco.ps', 'mail.mazayaco.ps')->txt('mazayaco.ps', 'v=spf1 mx -all'));

        $check = app(DnsCheckService::class)->check($domain);

        $this->assertTrue($check->mx_ok);
        $this->assertTrue($check->spf_ok);
        $this->assertFalse($check->dmarc_ok);
        $this->assertSame('No DMARC record found.', $check->result['dmarc']['message']);
        $this->assertSame(DomainStatus::PROBLEM, $domain->fresh()->status);
    }

    public function test_dkim_without_selector(): void
    {
        $domain = $this->makeDomain($this->makeCompany(), 'mazayaco.ps', ['dkim_selector' => null]);
        $resolver = $this->resolver((new FakeDnsResolver)->healthy('mazayaco.ps'));

        $check = app(DnsCheckService::class)->check($domain);

        $this->assertFalse($check->dkim_ok);
        $this->assertSame('No DKIM selector set.', $check->result['dkim']['message']);
        $this->assertNotContains('default._domainkey.mazayaco.ps', array_column($resolver->lookups, 0));

        // DKIM does not decide the status: MX, SPF and DMARC do.
        $this->assertSame(DomainStatus::VERIFIED, $domain->fresh()->status);

        // A selector whose record has an empty key is not a DKIM key.
        $domain->update(['dkim_selector' => 'mail']);
        $this->resolver((new FakeDnsResolver)->healthy('mazayaco.ps', null)->txt('mail._domainkey.mazayaco.ps', 'v=DKIM1; k=rsa; p='));

        $check = app(DnsCheckService::class)->check($domain->fresh());
        $this->assertFalse($check->dkim_ok);
        $this->assertSame('No DKIM key found for this selector.', $check->result['dkim']['message']);
    }

    /**
     * A lookup that failed says nothing about the domain: it keeps the status it had.
     */
    public function test_failed_lookups_keep_the_status(): void
    {
        $verifiedAt = now()->subDays(3)->startOfSecond();
        $domain = $this->makeDomain($this->makeCompany(), 'mazayaco.ps', ['dkim_selector' => 'default', 'status' => DomainStatus::VERIFIED, 'verified_at' => $verifiedAt]);

        foreach ([
            new FakeDnsResolver(fail: true),
            (new FakeDnsResolver)->healthy('mazayaco.ps')->failFor('_dmarc.mazayaco.ps'),
        ] as $resolver) {
            $this->resolver($resolver);
            $check = app(DnsCheckService::class)->check($domain);

            $this->assertSame(DomainStatus::VERIFIED, $domain->fresh()->status);
            $this->assertEquals($verifiedAt, $domain->fresh()->verified_at);
            $this->assertNull($check->fresh()->recordOk('dmarc'));
            $this->assertTrue($check->hasFailedLookups());
            $this->assertSame('The DNS lookup failed. Try again later.', $check->result['dmarc']['message']);
        }

        $this->assertTrue($check->recordOk('mx'));

        // DKIM does not decide the status, so its failed lookup does not hold it back.
        $domain->update(['status' => DomainStatus::PENDING, 'verified_at' => null]);
        $this->resolver((new FakeDnsResolver)->healthy('mazayaco.ps')->failFor('default._domainkey.mazayaco.ps'));
        $check = app(DnsCheckService::class)->check($domain);
        $this->assertNull($check->recordOk('dkim'));
        $this->assertSame(DomainStatus::VERIFIED, $domain->fresh()->status);

        // A real answer does change it.
        $this->resolver(new FakeDnsResolver);
        $check = app(DnsCheckService::class)->check($domain->fresh());
        $this->assertFalse($check->recordOk('mx'));
        $this->assertFalse($check->hasFailedLookups());
        $this->assertSame(DomainStatus::PROBLEM, $domain->fresh()->status);
        $this->assertNull($domain->fresh()->verified_at);
    }

    public function test_resolver_failure_is_not_an_exception(): void
    {
        $domain = $this->makeDomain($this->makeCompany(), 'mazayaco.ps', ['dkim_selector' => 'default']);
        $this->resolver(new FakeDnsResolver(fail: true));

        $check = app(DnsCheckService::class)->check($domain);

        $this->assertFalse($check->mx_ok);
        $this->assertFalse($check->spf_ok);
        $this->assertFalse($check->dkim_ok);
        $this->assertFalse($check->dmarc_ok);
        $this->assertSame('The DNS lookup failed. Try again later.', $check->result['mx']['message']);
        $this->assertSame(DomainStatus::PENDING, $domain->fresh()->status);
        $this->assertNotNull($domain->fresh()->last_checked_at);
    }

    /**
     * DNS may hold any bytes: a TXT value that is not UTF-8 is kept readable, not a crash when the
     * result is saved as JSON.
     */
    public function test_a_record_that_is_not_utf8_is_cleaned(): void
    {
        $domain = $this->makeDomain($this->makeCompany(), 'mazayaco.ps', ['dkim_selector' => 'mail']);
        $this->resolver((new FakeDnsResolver)
            ->healthy('mazayaco.ps', null)
            ->mx('mazayaco.ps', "back\xFFup.mazayaco.ps")
            ->txt('mail._domainkey.mazayaco.ps', "broken \xE9\xFF value"));

        $check = app(DnsCheckService::class)->check($domain)->fresh();

        $this->assertTrue($check->spf_ok);
        $this->assertStringContainsString('broken', $check->result['dkim']['records'][0]);
        $this->assertTrue(mb_check_encoding($check->result['dkim']['records'][0], 'UTF-8'));
        $this->assertSame(DomainStatus::VERIFIED, $domain->fresh()->status);
    }

    public function test_inactive_domain_keeps_its_status(): void
    {
        $domain = $this->makeDomain($this->makeCompany(), 'mazayaco.ps', ['status' => DomainStatus::INACTIVE]);
        $this->resolver((new FakeDnsResolver)->healthy('mazayaco.ps'));

        $check = app(DnsCheckService::class)->check($domain);

        $this->assertTrue($check->mx_ok);
        $this->assertSame(DomainStatus::INACTIVE, $domain->fresh()->status);
        $this->assertNotNull($domain->fresh()->last_checked_at);
    }

    /**
     * The messages are stored as English keys and shown in the user's language.
     */
    public function test_every_message_has_an_arabic_translation(): void
    {
        $source = (string) file_get_contents(base_path('Modules/Mail/Services/DnsCheckService.php'));
        $arabic = json_decode((string) file_get_contents(base_path('Modules/Mail/Lang/ar.json')), true, flags: JSON_THROW_ON_ERROR);

        preg_match_all("/=> '([A-Z][^']+\.)'/", $source, $matches);

        $this->assertNotEmpty($matches[1]);
        $this->assertSame([], array_values(array_diff($matches[1], array_keys($arabic))));
    }

    private function resolver(FakeDnsResolver $resolver): FakeDnsResolver
    {
        $this->app->instance(DnsResolverInterface::class, $resolver);

        return $resolver;
    }
}
