<?php

namespace Modules\Mail\Interfaces;

/**
 * Reads public DNS records. Read only: nothing here writes DNS or connects to a mail server.
 * Tests bind a fake so they never touch the network.
 */
interface DnsResolverInterface
{
    /**
     * The records of one type (DNS_MX, DNS_TXT) for a host, in the shape dns_get_record() returns.
     * An empty list when there are none or the lookup failed.
     *
     * @return list<array<string, mixed>>
     */
    public function records(string $host, int $type): array;
}
