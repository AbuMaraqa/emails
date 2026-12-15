<?php

namespace Modules\Mail\Console;

use Illuminate\Console\Command;
use Modules\Mail\Entities\Domain;
use Modules\Mail\Enums\DomainStatus;
use Modules\Mail\Services\DnsCheckService;
use Throwable;

/**
 * The daily read-only DNS check of every active domain, in every company (scheduled at 03:00). A
 * domain whose check fails is reported and the others are still checked; the command then fails.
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
        $failed = 0;

        // لا يوجد مستخدم في الطرفية: نرفع حدّ الشركة صراحةً لنفحص نطاقات كل الشركات
        Domain::withoutCompanyScope()
            ->where('status', '!=', DomainStatus::INACTIVE->value)
            ->orderBy('id')
            ->each(function (Domain $domain) use ($service, &$count, &$failed): void {
                try {
                    $check = $service->check($domain);
                } catch (Throwable $e) {
                    report($e);
                    $failed++;
                    $this->error("{$domain->name}: the check failed");

                    return;
                }

                $count++;

                $this->line(sprintf('%s: MX %s, SPF %s, DKIM %s, DMARC %s', $domain->name, ...array_map(
                    fn (string $key) => match ($check->recordOk($key)) {
                        true => 'ok',
                        false => 'missing',
                        null => 'could not check',
                    },
                    ['mx', 'spf', 'dkim', 'dmarc'],
                )));
            });

        $this->info("Checked {$count} domains.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
