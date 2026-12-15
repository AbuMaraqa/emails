<?php

namespace Tests\Fakes;

use Modules\Mail\Interfaces\DnsResolverInterface;
use RuntimeException;

/**
 * DNS answers set by the test: no network. Records have the shape dns_get_record() returns.
 * Every lookup is kept, so a test can see which names were asked for.
 */
class FakeDnsResolver implements DnsResolverInterface
{
    /** @var array<int, array<string, list<array<string, mixed>>>> */
    private array $records = [];

    /** @var list<array{0: string, 1: int}> */
    public array $lookups = [];

    /** @var list<string> */
    private array $failing = [];

    public function __construct(private bool $fail = false) {}

    /**
     * Lookups of these names fail (the DNS server does not answer); the others work.
     */
    public function failFor(string ...$hosts): static
    {
        $this->failing = [...$this->failing, ...$hosts];

        return $this;
    }

    public function mx(string $host, string ...$targets): static
    {
        foreach ($targets as $i => $target) {
            $this->records[DNS_MX][$host][] = ['host' => $host, 'class' => 'IN', 'ttl' => 300, 'type' => 'MX', 'pri' => 10 * ($i + 1), 'target' => $target];
        }

        return $this;
    }

    public function txt(string $host, string ...$values): static
    {
        foreach ($values as $value) {
            $this->records[DNS_TXT][$host][] = ['host' => $host, 'class' => 'IN', 'ttl' => 300, 'type' => 'TXT', 'txt' => $value, 'entries' => [$value]];
        }

        return $this;
    }

    /**
     * Everything a healthy domain publishes.
     */
    public function healthy(string $domain, ?string $selector = 'default'): static
    {
        $this->mx($domain, "mail.{$domain}")
            ->txt($domain, 'v=spf1 mx a -all', 'google-site-verification=abc')
            ->txt("_dmarc.{$domain}", 'v=DMARC1; p=quarantine; rua=mailto:dmarc@'.$domain);

        if ($selector !== null) {
            $this->txt("{$selector}._domainkey.{$domain}", 'v=DKIM1; k=rsa; p=MIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEA');
        }

        return $this;
    }

    public function records(string $host, int $type): array
    {
        $this->lookups[] = [$host, $type];

        if ($this->fail || in_array($host, $this->failing, true)) {
            throw new RuntimeException('DNS server unreachable');
        }

        return $this->records[$type][$host] ?? [];
    }
}
