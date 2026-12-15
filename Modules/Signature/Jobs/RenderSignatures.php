<?php

namespace Modules\Signature\Jobs;

use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Modules\Company\Entities\Company;
use Modules\Mail\Entities\Account;
use Modules\Signature\Entities\Signature;
use Modules\Signature\Services\SignatureRenderer;
use Modules\Signature\Support\SignatureData;
use Modules\Signature\Support\SignatureSettings;
use Modules\Signature\Support\SignatureSource;

/**
 * Draws the signatures of one mail account, one for each of its languages, and stores them; takes
 * them away when none should be there. It reads everything again when it runs, so what is stored is
 * the latest of whatever changed meanwhile. Dispatched by PendingSignatures after the save is
 * committed. One waiting job per account is enough; a change that comes while it runs gets its own.
 */
class RenderSignatures implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** Seconds after which a lost job no longer holds the account's place. */
    public int $uniqueFor = 600;

    public function __construct(public int $accountId) {}

    public function uniqueId(): string
    {
        return (string) $this->accountId;
    }

    public function handle(SignatureRenderer $renderer): void
    {
        DB::transaction(function () use ($renderer): void {
            // The lock comes before anything is read: two jobs take turns, and the second one
            // sees all that was saved before it.
            $account = Account::withoutCompanyScope()->withTrashed()->lockForUpdate()->find($this->accountId);

            if ($account === null) {
                return;
            }

            $source = SignatureSource::of($account);
            $version = $source->isAllowed() ? $source->template()?->currentVersion : null;
            $locales = $version === null ? [] : $account->signatureLocales();
            $stored = $account->signatures()->get()->keyBy('locale');

            $stored->reject(fn (Signature $signature) => in_array($signature->locale, $locales, true))->each->delete();

            if ($version === null) {
                return;
            }

            $settings = SignatureSettings::fromArray($version->settings, $source->company ?? new Company);
            $data = SignatureData::fromAccount($account, $source);

            foreach ($locales as $locale) {
                $html = $renderer->render($version->layout, $settings, $data, $locale);
                $signature = $stored->get($locale) ?? $account->signatures()->make(['locale' => $locale]);

                $signature->fill(['template_version_id' => $version->id, 'html' => $html, 'hash' => hash('sha256', $html)]);

                if ($signature->isDirty()) {
                    $signature->fill(['rendered_at' => now()])->save();
                }
            }
        });
    }
}
