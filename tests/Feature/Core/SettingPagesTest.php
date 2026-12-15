<?php

namespace Tests\Feature\Core;

use App\Support\Locales;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Core\Entities\User;
use Modules\Core\Enums\UserRole;
use Modules\Core\Settings\GeneralSettings;
use Tests\DatabaseTestCase;

class SettingPagesTest extends DatabaseTestCase
{
    public function test_settings_page_shows_the_saved_settings(): void
    {
        $this->actingAs($this->superAdmin())
            ->get($this->siteUrl('/ar/admin/settings'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Core/Settings/Index')
                ->where('settings.site_name', 'Maraqa Mail')
                ->where('settings.panel_color', '#1B2A5E')
                ->where('settings.default_locale', 'ar')
                ->has('localeOptions', count(config('app.locales'))));
    }

    public function test_super_admin_updates_settings_and_shared_props_change(): void
    {
        $this->actingAs($this->superAdmin())
            ->put($this->siteUrl('/ar/admin/settings'), [
                'site_name' => 'Mazaya Mail',
                'panel_color' => '#0F5132',
                'default_locale' => 'en',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/ar/admin/settings');

        $settings = app(GeneralSettings::class);
        $settings->refresh();
        $this->assertSame('Mazaya Mail', $settings->site_name);
        $this->assertSame('#0F5132', $settings->panel_color);
        $this->assertSame('en', $settings->default_locale);

        $response = $this->actingAs($this->superAdmin())->get($this->siteUrl('/ar/admin'));

        $response->assertInertia(fn (Assert $page) => $page
            ->where('settings.site_name', 'Mazaya Mail')
            ->where('settings.panel_color', '#0F5132')
            ->where('dashboardTheme.css', fn (string $css) => str_contains($css, '--color-brand-500:#0F5132')));

        // The panel colour is in the page head from the first paint.
        $this->assertStringContainsString('--color-brand-500:#0F5132', $response->getContent());

        // A URL without a language now goes to the default one.
        session()->forget('locale');
        $this->assertSame('en', Locales::default());
    }

    public function test_panel_color_must_be_hex(): void
    {
        foreach (['red', '#12345', '#1234567', '1B2A5E', '#GGGGGG', '#1B2A5E;}body{display:none'] as $color) {
            $this->actingAs($this->superAdmin())
                ->put($this->siteUrl('/ar/admin/settings'), ['site_name' => 'Maraqa Mail', 'panel_color' => $color, 'default_locale' => 'ar'])
                ->assertSessionHasErrors('panel_color');
        }

        // White button text must stay readable on it.
        $this->actingAs($this->superAdmin())
            ->put($this->siteUrl('/ar/admin/settings'), ['site_name' => 'Maraqa Mail', 'panel_color' => '#FFF59D', 'default_locale' => 'ar'])
            ->assertSessionHasErrors('panel_color');

        $this->actingAs($this->superAdmin())
            ->put($this->siteUrl('/ar/admin/settings'), ['site_name' => 'Maraqa Mail', 'panel_color' => '#1B2A5E', 'default_locale' => 'fr'])
            ->assertSessionHasErrors('default_locale');

        $this->assertSame('#1B2A5E', app(GeneralSettings::class)->refresh()->panel_color);
    }

    public function test_company_admin_cannot_open_settings(): void
    {
        $companyAdmin = User::factory()->create();
        $companyAdmin->assignRole(UserRole::COMPANY_ADMIN->value);

        $this->actingAs($companyAdmin)->get($this->siteUrl('/ar/admin/settings'))->assertForbidden();
        $this->actingAs($companyAdmin)
            ->put($this->siteUrl('/ar/admin/settings'), ['site_name' => 'Taken', 'panel_color' => '#000000', 'default_locale' => 'ar'])
            ->assertForbidden();

        $this->assertSame('Maraqa Mail', app(GeneralSettings::class)->refresh()->site_name);
    }

    public function test_sidebar_has_settings_and_activity_log_under_administration(): void
    {
        $this->actingAs($this->superAdmin())
            ->get($this->siteUrl('/ar/admin'))
            ->assertInertia(fn (Assert $page) => $page->where('sidebar', function ($sidebar): bool {
                $json = json_encode($sidebar);

                return str_contains($json, '"settings"') && str_contains($json, '"activity-log.index"');
            }));
    }

    private function superAdmin(): User
    {
        return User::where('email', config('admin.email'))->firstOrFail();
    }
}
