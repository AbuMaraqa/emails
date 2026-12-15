<?php

namespace Modules\Signature\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Modules\Mail\Entities\Account;
use Modules\Signature\Jobs\RenderSignatures;
use Throwable;

/**
 * Draws every account's signature again, or one company's: after an update that changed a layout,
 * or to repair what could not be drawn. It also takes away what should not be there. Runs every
 * night, and is safe to run at any time.
 */
class RenderSignaturesCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'signatures:render {--company= : The id of one company}';

    /**
     * The console command description.
     */
    protected $description = 'Draw the stored signatures of every mail account again, or of one company.';

    public function handle(): int
    {
        $count = 0;
        $failed = 0;

        // لا يوجد مستخدم في الطرفية: نرفع حدّ الشركة صراحةً
        Account::withoutCompanyScope()
            ->withTrashed()
            ->where(fn (Builder $query) => $query->whereNull('deleted_at')->orWhereHas('signatures'))
            ->when($this->option('company') !== null, fn (Builder $query) => $query->where('company_id', (int) $this->option('company')))
            ->select(['id', 'email'])
            ->eachById(function (Account $account) use (&$count, &$failed): void {
                try {
                    RenderSignatures::dispatchSync($account->id);
                    $count++;
                } catch (Throwable $e) {
                    report($e);
                    $failed++;
                    $this->error("{$account->email}: the signature could not be drawn");
                }
            });

        $this->info("Checked the signatures of {$count} accounts.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
