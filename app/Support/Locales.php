<?php

namespace App\Support;

use Throwable;

/**
 * The languages the platform speaks. `{locale}` routes and the language switch read this list.
 */
class Locales
{
    /** The settings class the default language comes from, once the Core module has it. */
    private const GENERAL_SETTINGS = 'Modules\Core\Settings\GeneralSettings';

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_keys(config('app.locales'));
    }

    /**
     * The language chosen in the general settings, or config('app.locale') while those settings
     * (their class, table or saved row) are not there yet.
     */
    public static function default(): string
    {
        try {
            $locale = class_exists(self::GENERAL_SETTINGS) ? app(self::GENERAL_SETTINGS)->default_locale : null;
        } catch (Throwable) {
            $locale = null;
        }

        return in_array($locale, self::keys(), true) ? $locale : config('app.locale');
    }

    /**
     * Route constraint for the `{locale}` parameter.
     */
    public static function pattern(): string
    {
        return implode('|', self::keys());
    }

    public static function isRtl(?string $locale = null): bool
    {
        return (config('app.locales')[$locale ?? app()->getLocale()]['dir'] ?? 'ltr') === 'rtl';
    }
}
