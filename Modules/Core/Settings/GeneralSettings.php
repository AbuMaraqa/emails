<?php

namespace Modules\Core\Settings;

use Spatie\LaravelSettings\Settings;

class GeneralSettings extends Settings
{
    public string $site_name = 'Maraqa Mail';

    public string $panel_color = '#1B2A5E';

    public string $default_locale = 'ar';

    public static function group(): string
    {
        return 'general';
    }
}
