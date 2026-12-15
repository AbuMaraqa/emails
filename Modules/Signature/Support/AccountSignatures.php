<?php

namespace Modules\Signature\Support;

use Modules\Company\Entities\Company;
use Modules\Core\Entities\User;
use Modules\Mail\Entities\Account;
use Modules\Mail\Enums\AccountStatus;
use Modules\Signature\Entities\Signature;
use Modules\Signature\Entities\Template;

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
            'reason' => $signatures === [] ? self::reason($account, $admin) : null,
            'images_public' => PublicAddress::isPublic(),
        ];
    }

    /**
     * Why an account has no signature, in the words of whoever reads it, and where to mend it.
     *
     * @return array{text: string, action: array{label: string, url: string}|null}
     */
    private static function reason(Account $account, ?User $admin): array
    {
        $source = SignatureSource::of($account);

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

        return self::because(__('This company has no published signature yet.'), self::action($source->company, $admin));
    }

    /**
     * The company's own draft to finish, or a new signature, for whoever may do it.
     *
     * @return array{label: string, url: string}|null
     */
    private static function action(Company $company, User $admin): ?array
    {
        $draft = $company->signature_template_id === null ? null : Template::forCompany($company->id)->find($company->signature_template_id);

        if ($draft !== null && $admin->can('Signature Template View') && $admin->can('Signature Template Publish') && $admin->can('publish', $draft)) {
            return ['label' => __('Finish and publish it'), 'url' => route('templates.edit', $draft)];
        }

        return $admin->can('Signature Template Create')
            ? ['label' => __('Create the signature'), 'url' => route('templates.add', ['company' => $company->id])]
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
