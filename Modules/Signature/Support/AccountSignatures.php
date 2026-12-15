<?php

namespace Modules\Signature\Support;

use Illuminate\Support\Collection;
use Modules\Core\Entities\User;
use Modules\Mail\Entities\Account;
use Modules\Mail\Enums\AccountStatus;
use Modules\Signature\Entities\Signature;

/**
 * The finished signatures of one mail account as every page shows them (SignatureCard.vue): its
 * languages, the default first, or why there is none. No id and no template name: the employee's
 * own page shows the same.
 */
final class AccountSignatures
{
    /**
     * @param  User|null  $admin  who may be led to the template; null for the employee themselves
     * @return array{email: string, signatures: list<array{locale: string, native: string, dir: string, html: string}>, reason: array{text: string, action: array{label: string, url: string}|null}|null, images_public: bool}
     */
    public static function of(Account $account, ?User $admin = null): array
    {
        return self::all(collect([$account]), $admin)[$account->id];
    }

    /**
     * The same for many accounts, with as many queries as for one. Their `signatures` are best
     * loaded before.
     *
     * @param  Collection<int, Account>  $accounts
     * @return array<int, array{email: string, signatures: list<array{locale: string, native: string, dir: string, html: string}>, reason: array{text: string, action: array{label: string, url: string}|null}|null, images_public: bool}> by the account's id
     */
    public static function all(Collection $accounts, ?User $admin = null): array
    {
        // Only an account without a signature has to say why.
        $sources = SignatureSource::many($accounts->filter(fn (Account $account) => $account->signatures->isEmpty()));

        return $accounts
            ->mapWithKeys(fn (Account $account) => [$account->id => self::row($account, $sources->get($account->id), $admin)])
            ->all();
    }

    /**
     * @return array{email: string, signatures: list<array{locale: string, native: string, dir: string, html: string}>, reason: array{text: string, action: array{label: string, url: string}|null}|null, images_public: bool}
     */
    private static function row(Account $account, ?SignatureSource $source, ?User $admin): array
    {
        $signatures = $account->signatures
            ->sortBy(fn (Signature $signature) => [$signature->locale !== $account->default_signature_locale, $signature->locale])
            ->map(fn (Signature $signature) => [
                'locale' => $signature->locale,
                'native' => config("app.locales.{$signature->locale}.native") ?? $signature->locale,
                'dir' => config("app.locales.{$signature->locale}.dir") ?? 'ltr',
                'html' => $signature->html,
            ])
            ->values()
            ->all();

        return [
            'email' => $account->email,
            'signatures' => $signatures,
            'reason' => $source === null ? null : self::reason($source, $admin),
            'images_public' => PublicAddress::isPublic(),
        ];
    }

    /**
     * Why an account has no signature, in the words of whoever reads it, and where to mend it.
     *
     * @return array{text: string, action: array{label: string, url: string}|null}
     */
    private static function reason(SignatureSource $source, ?User $admin): array
    {
        $account = $source->account;

        if ($source->isAllowed() && $source->template() !== null) {
            return self::because(__('The signature is being prepared. Reload the page in a moment.'));
        }

        if ($account->status === AccountStatus::SUSPENDED || $account->status === AccountStatus::DELETED_ON_SERVER) {
            return self::because(__('This mail account is suspended or deleted, so it has no signature.'));
        }

        if ($admin === null) {
            return self::because(__('Your company has not published a signature yet. It shows here when it does.'));
        }

        if (! $source->isAllowed()) {
            return self::because($source->company?->isActive()
                ? __('The employee of this account is not active, so it has no signature.')
                : __('The company of this account is not active, so it has no signature.'));
        }

        return self::because(__('This company has no published signature yet.'), self::action($source, $admin));
    }

    /**
     * The company's own draft to finish, or a new signature, for whoever may do it.
     *
     * @return array{label: string, url: string}|null
     */
    private static function action(SignatureSource $source, User $admin): ?array
    {
        $draft = $source->companyTemplate();

        if ($draft !== null && $admin->can('Signature Template View') && $admin->can('Signature Template Publish') && $admin->can('publish', $draft)) {
            return ['label' => __('Finish and publish it'), 'url' => route('templates.edit', $draft)];
        }

        return $admin->can('Signature Template Create')
            ? ['label' => __('Create the signature'), 'url' => route('templates.add', ['company' => $source->company->id])]
            : null;
    }

    /**
     * @param  array{label: string, url: string}|null  $action
     * @return array{text: string, action: array{label: string, url: string}|null}
     */
    private static function because(string $text, ?array $action = null): array
    {
        return ['text' => $text, 'action' => $action];
    }
}
