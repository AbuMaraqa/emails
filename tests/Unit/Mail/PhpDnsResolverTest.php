<?php

namespace Modules\Mail\Support {
    use Tests\Unit\Mail\PhpDnsResolverTest;

    /**
     * Stands in for PHP's function inside PhpDnsResolver's namespace: no test reads real DNS.
     *
     * @return list<array<string, mixed>>|false
     */
    function dns_get_record(string $host, int $type): array|false
    {
        return (PhpDnsResolverTest::$answer)();
    }
}

namespace Tests\Unit\Mail {
    use Closure;
    use Modules\Mail\Support\DnsLookupException;
    use Modules\Mail\Support\PhpDnsResolver;
    use PHPUnit\Framework\TestCase;
    use ValueError;

    /**
     * PHP answers an empty list when a name has no records and false when it could not ask: the
     * resolver keeps the two apart.
     */
    class PhpDnsResolverTest extends TestCase
    {
        public static Closure $answer;

        public function test_no_records_is_an_empty_list(): void
        {
            self::$answer = fn () => [];
            $this->assertSame([], (new PhpDnsResolver)->records('mazayaco.ps', DNS_MX));

            self::$answer = fn () => [['target' => 'mail.mazayaco.ps']];
            $this->assertSame([['target' => 'mail.mazayaco.ps']], (new PhpDnsResolver)->records('mazayaco.ps', DNS_MX));
        }

        public function test_a_failed_lookup_is_an_exception(): void
        {
            foreach ([fn () => false, fn () => throw new ValueError('bad type')] as $answer) {
                self::$answer = $answer;

                try {
                    (new PhpDnsResolver)->records('mazayaco.ps', DNS_MX);
                    $this->fail('A failed lookup looked like a name with no records.');
                } catch (DnsLookupException $e) {
                    $this->assertStringContainsString('mazayaco.ps', $e->getMessage());
                }
            }
        }
    }
}
