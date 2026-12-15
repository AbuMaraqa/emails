<?php

namespace App\Support;

/**
 * The JSON translations the admin needs in the browser: every `Lang/<locale>.json` of the app and
 * its modules, for the current locale.
 */
class FrontendTranslations
{
    /**
     * @return array<string, string>
     */
    public static function all(): array
    {
        return app('translator')->getLoader()->load(app()->getLocale(), '*', '*');
    }
}
