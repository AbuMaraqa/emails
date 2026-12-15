<?php

namespace Modules\Mail\Support;

use Modules\Mail\Interfaces\DnsResolverInterface;

/**
 * PHP's dns_get_record() through the server's own resolver.
 */
class PhpDnsResolver implements DnsResolverInterface
{
    public function records(string $host, int $type): array
    {
        try {
            // اسم بلا سجلات يعيد قائمة فارغة، وفشل الاستعلام يعيد false مع تحذير
            $records = @dns_get_record($host, $type);
        } catch (\Throwable $e) {
            throw new DnsLookupException("The DNS lookup of {$host} failed.", previous: $e);
        }

        return is_array($records) ? array_values($records) : throw new DnsLookupException("The DNS lookup of {$host} failed.");
    }
}
