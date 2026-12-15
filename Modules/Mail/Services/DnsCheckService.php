<?php

namespace Modules\Mail\Services;

use Illuminate\Support\Facades\DB;
use Modules\Mail\Entities\DnsCheck;
use Modules\Mail\Entities\Domain;
use Modules\Mail\Enums\DomainStatus;
use Modules\Mail\Interfaces\DnsResolverInterface;
use Throwable;

/**
 * The read-only health check of a domain's public DNS: MX, one SPF record, DMARC, and DKIM for the
 * domain's selector. It only reads records through the resolver: it never writes DNS and never
 * connects to any host (port checks come with server connections). The messages are English keys
 * translated where they are shown.
 */
class DnsCheckService
{
    public function __construct(private DnsResolverInterface $resolver) {}

    /**
     * Checks the domain now, keeps the result as a DnsCheck and sets the domain's status:
     * verified when MX, SPF and DMARC are right, otherwise needs attention. While one of the three
     * could not be looked up the domain keeps the status it had. An inactive domain stays inactive.
     */
    public function check(Domain $domain): DnsCheck
    {
        $name = $domain->name;

        $result = [
            'mx' => $this->mx($name),
            'spf' => $this->spf($name),
            'dkim' => $this->dkim($name, $domain->dkim_selector),
            'dmarc' => $this->dmarc($name),
            'connect' => ['ok' => null, 'host' => null, 'records' => [], 'message' => 'Port checks come with the mail server connection.'],
        ];

        $deciding = [$result['mx']['ok'], $result['spf']['ok'], $result['dmarc']['ok']];
        $answered = ! in_array(null, $deciding, true);
        $verified = ! in_array(false, $deciding, true);

        return DB::transaction(function () use ($domain, $result, $answered, $verified): DnsCheck {
            $check = DnsCheck::create([
                'domain_id' => $domain->id,
                // False also when the lookup failed: DnsCheck::recordOk() tells the two apart.
                'mx_ok' => (bool) $result['mx']['ok'],
                'spf_ok' => (bool) $result['spf']['ok'],
                'dkim_ok' => (bool) $result['dkim']['ok'],
                'dmarc_ok' => (bool) $result['dmarc']['ok'],
                'connect_ok' => null,
                'result' => $result,
                'checked_at' => now(),
            ]);

            $domain->last_checked_at = $check->checked_at;

            if ($domain->isActive() && $answered) {
                if ($verified && $domain->status !== DomainStatus::VERIFIED) {
                    $domain->verified_at = $check->checked_at;
                } elseif (! $verified) {
                    $domain->verified_at = null;
                }

                $domain->status = $verified ? DomainStatus::VERIFIED : DomainStatus::PROBLEM;
            }

            // سجل النشاط يحفظ تغيّر الحالة فقط؛ تاريخ كل فحص محفوظ في جدول الفحوص
            $domain->isDirty('status') ? $domain->save() : $domain->saveQuietly();

            return $check;
        });
    }

    /**
     * At least one MX record.
     *
     * @return array{ok: ?bool, host: string, records: list<string>, message: string}
     */
    private function mx(string $name): array
    {
        $records = $this->lookup($name, DNS_MX);

        if ($records === null) {
            return $this->failed($name);
        }

        $found = collect($records)
            ->filter(fn (array $record) => ! empty($record['target']))
            ->sortBy('pri')
            ->map(fn (array $record) => trim(($record['pri'] ?? '').' '.$record['target']))
            ->values()
            ->all();

        return [
            'ok' => $found !== [],
            'host' => $name,
            'records' => $found,
            'message' => $found !== [] ? 'MX records found.' : 'No MX record found.',
        ];
    }

    /**
     * Exactly one TXT record starting with v=spf1 (two or more break SPF).
     *
     * @return array{ok: ?bool, host: string, records: list<string>, message: string}
     */
    private function spf(string $name): array
    {
        $texts = $this->texts($name);

        if ($texts === null) {
            return $this->failed($name);
        }

        $found = array_values(array_filter($texts, fn (string $text) => preg_match('/^v=spf1(\s|$)/i', $text) === 1));

        return [
            'ok' => count($found) === 1,
            'host' => $name,
            'records' => $found,
            'message' => match (count($found)) {
                0 => 'No SPF record found.',
                1 => 'SPF record found.',
                default => 'More than one SPF record found. Keep only one.',
            },
        ];
    }

    /**
     * A TXT record at <selector>._domainkey.<domain> with a non-empty key (p=).
     *
     * @return array{ok: ?bool, host: ?string, records: list<string>, message: string}
     */
    private function dkim(string $name, ?string $selector): array
    {
        if ($selector === null || $selector === '') {
            return ['ok' => false, 'host' => null, 'records' => [], 'message' => 'No DKIM selector set.'];
        }

        $host = "{$selector}._domainkey.{$name}";
        $texts = $this->texts($host);

        if ($texts === null) {
            return $this->failed($host);
        }

        $found = array_values(array_filter($texts, fn (string $text) => $this->dkimKey($text) !== null));

        return [
            'ok' => $found !== [],
            'host' => $host,
            'records' => $found !== [] ? $found : $texts,
            'message' => $found !== [] ? 'DKIM key found.' : 'No DKIM key found for this selector.',
        ];
    }

    /**
     * Exactly one TXT record at _dmarc.<domain> starting with v=DMARC1 (two or more are ignored by
     * receivers, as if there were none).
     *
     * @return array{ok: ?bool, host: string, records: list<string>, message: string}
     */
    private function dmarc(string $name): array
    {
        $host = "_dmarc.{$name}";
        $texts = $this->texts($host);

        if ($texts === null) {
            return $this->failed($host);
        }

        $found = array_values(array_filter($texts, fn (string $text) => preg_match('/^v=DMARC1(\s*;|\s*$)/i', $text) === 1));

        return [
            'ok' => count($found) === 1,
            'host' => $host,
            'records' => $found,
            'message' => match (count($found)) {
                0 => 'No DMARC record found.',
                1 => 'DMARC record found.',
                default => 'More than one DMARC record found. Keep only one.',
            },
        ];
    }

    /**
     * The `p=` value of a DKIM record, or null when it is missing or empty (a revoked key).
     */
    private function dkimKey(string $text): ?string
    {
        foreach (explode(';', $text) as $tag) {
            [$key, $value] = array_map('trim', explode('=', $tag, 2)) + [1 => ''];

            if (strtolower($key) === 'p') {
                return $value !== '' ? $value : null;
            }
        }

        return null;
    }

    /**
     * The TXT strings of a host, each record's parts joined, or null when the lookup failed.
     *
     * @return list<string>|null
     */
    private function texts(string $host): ?array
    {
        $records = $this->lookup($host, DNS_TXT);

        return $records === null ? null : array_values(array_map(
            fn (array $record) => trim(implode('', $record['entries'] ?? [$record['txt'] ?? ''])),
            $records,
        ));
    }

    /**
     * The records with every text as valid UTF-8: DNS may hold any bytes, and the result is saved
     * as JSON.
     *
     * @return list<array<string, mixed>>|null null when the resolver failed
     */
    private function lookup(string $host, int $type): ?array
    {
        try {
            $records = array_values(array_filter($this->resolver->records($host, $type), 'is_array'));

            array_walk_recursive($records, function (mixed &$value): void {
                $value = is_string($value) ? mb_scrub($value, 'UTF-8') : $value;
            });

            return $records;
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * The record could not be looked up: neither right nor wrong.
     *
     * @return array{ok: null, host: string, records: list<string>, message: string}
     */
    private function failed(string $host): array
    {
        return ['ok' => null, 'host' => $host, 'records' => [], 'message' => 'The DNS lookup failed. Try again later.'];
    }
}
