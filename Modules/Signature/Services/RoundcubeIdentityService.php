<?php

namespace Modules\Signature\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\Mail\Entities\Account;
use Modules\Mail\Entities\SyncLog;
use Modules\Mail\Enums\SyncDirection;
use Modules\Mail\Support\ProviderResult;
use Modules\Signature\Entities\Signature;
use Modules\Signature\Support\SignatureData;
use Modules\Signature\Support\SignatureSource;

/**
 * What Roundcube shows for one mailbox: its name, company and finished signatures, one identity for
 * each language. Nobody is signed in, so the company scope is lifted for this one account, and
 * SignatureSource keeps everything else to the account's own company.
 */
class RoundcubeIdentityService
{
    /** The same for an unknown, suspended or unsigned mailbox: whoever asks is not told why. */
    private const UNMANAGED = ['managed' => false];

    /**
     * @param  string  $mailbox  in lower case, without spaces around
     * @return array{managed: bool, identities?: list<array{locale: string, name: string, email: string, organization: string, html: string, hash: string, is_default: bool}>, locked?: bool}
     */
    public function pull(string $mailbox): array
    {
        $account = Account::withoutCompanyScope()->with('signatures')->where('email', $mailbox)->first();

        // The column compares without accents; a mailbox does not. Most mailboxes that get nothing
        // stop here, before their employee, company and template are read.
        if ($account === null || $account->email !== $mailbox || $account->signatures->isEmpty()) {
            return self::UNMANAGED;
        }

        // Asked again now: a signature may have outlived a suspension or a template.
        $source = SignatureSource::of($account);
        $template = $source->isAllowed() ? $source->template() : null;
        $signatures = $this->ordered($account);

        if ($template === null || $signatures->isEmpty()) {
            return self::UNMANAGED;
        }

        $data = SignatureData::fromAccount($account, $source);
        $answer = [
            'managed' => true,
            'identities' => $signatures->map(fn (Signature $signature, int $index) => [
                'locale' => $signature->locale,
                'name' => $name = (string) $data->text('name', $signature->locale),
                'email' => $account->email,
                // A mailbox that speaks for the company has its name already.
                'organization' => $data->text('company', $signature->locale) ?? $name,
                'html' => $signature->html,
                'hash' => $signature->hash,
                'is_default' => $index === 0,
            ])->all(),
            'locked' => $template->is_locked,
        ];

        $this->recordDelivery($account, $signatures);

        return $answer;
    }

    /**
     * The signatures in the account's languages, the default first (or the first there is).
     *
     * @return Collection<int, Signature>
     */
    private function ordered(Account $account): Collection
    {
        return $account->signatures
            ->whereIn('locale', $account->signatureLocales())
            ->sortBy(fn (Signature $signature) => [$signature->locale !== $account->default_signature_locale, $signature->locale])
            ->values();
    }

    /**
     * Writes down what Roundcube was given, only when it is not what it was given last. The row
     * itself decides: of two requests at once, one records it.
     *
     * @param  Collection<int, Signature>  $signatures
     */
    private function recordDelivery(Account $account, Collection $signatures): void
    {
        $changed = $signatures
            ->reject(fn (Signature $signature) => $signature->isDelivered())
            ->filter(fn (Signature $signature) => Signature::query()
                ->whereKey($signature->id)
                ->where(fn (Builder $query) => $query->whereNull('roundcube_hash')->orWhere('roundcube_hash', '!=', $signature->hash))
                ->update(['roundcube_hash' => $signature->hash, 'roundcube_synced_at' => now()]) === 1);

        if ($changed->isNotEmpty()) {
            SyncLog::record($account, 'pullIdentity', ProviderResult::success(), null, SyncDirection::ROUNDCUBE_PULL);
        }
    }
}
