<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('general.site_name', 'Maraqa Mail');
        $this->migrator->add('general.panel_color', '#1B2A5E');
        $this->migrator->add('general.default_locale', 'ar');
    }

    public function down(): void
    {
        $this->migrator->delete('general.site_name');
        $this->migrator->delete('general.panel_color');
        $this->migrator->delete('general.default_locale');
    }
};
