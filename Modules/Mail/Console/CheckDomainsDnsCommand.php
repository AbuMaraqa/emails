<?php

namespace Modules\Mail\Console;

use Illuminate\Console\Command;
use Modules\Mail\Entities\Domain;
use Modules\Mail\Enums\DomainStatus;
use Modules\Mail\Services\DnsCheckService;

/**
 * The daily read-only DNS check of every active domain, in every company (scheduled at 03:00).
 */
class CheckDomainsDnsCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'mail:check-dns';

    /**
     * The console command description.
     */
    protected $description = 'Check the public DNS records (MX, SPF, DKIM, DMARC) of every active domain. Read only.';

    public function handle(DnsCheckService $service): int
    {
        $count = 0;

        // لا يوجد مستخدم في الطرفية: نرفع حدّ الشركة صراحةً لنفحص نطاقات كل الشركات
        Domain::withoutCompanyScope()
            ->where('status', '!=', DomainStatus::INACTIVE->value)
            ->orderBy('id')
            ->each(function (Domain $domain) use ($service, &$count): void {
                $check = $service->check($domain);
                $count++;

                $this->line(sprintf('%s: MX %s, SPF %s, DKIM %s, DMARC %s', $domain->name, ...array_map(
                    fn (bool $ok) => $ok ? 'ok' : 'missing',
                    [$check->mx_ok, $check->spf_ok, $check->dkim_ok, $check->dmarc_ok],
                )));
            });

        $this->info("Checked {$count} domains.");

        return self::SUCCESS;
    }
}
