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
            // dns_get_record يطلق تحذيرًا عند فشل الاستعلام: نعتبره بلا سجلات
            $records = @dns_get_record($host, $type);
        } catch (\Throwable) {
            return [];
        }

        return is_array($records) ? array_values($records) : [];
    }
}
