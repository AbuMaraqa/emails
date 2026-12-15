<?php

namespace Modules\Core\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Core\Http\Requests\Admin\SettingRequest;
use Modules\Core\Settings\GeneralSettings;
use Modules\Core\Support\DashboardTheme;

class SettingController extends Controller
{
    /** Colours white button text reads on: the default navy first. */
    private const COLOR_PRESETS = [DashboardTheme::DEFAULT_COLOR, '#0F5132', '#7A1F3D', '#5B2A86', '#0B5394', '#8A4B08', '#334155'];

    public function index(GeneralSettings $settings): Response
    {
        return Inertia::render('Core/Settings/Index', [
            'settings' => [
                'site_name' => $settings->site_name,
                'panel_color' => $settings->panel_color,
                'default_locale' => $settings->default_locale,
            ],
            'colorPresets' => array_values(array_filter(self::COLOR_PRESETS, DashboardTheme::isReadable(...))),
            'localeOptions' => collect(config('app.locales'))
                ->map(fn (array $locale, string $code) => ['value' => $code, 'label' => $locale['native']])
                ->values(),
        ]);
    }

    public function update(SettingRequest $request, GeneralSettings $settings): RedirectResponse
    {
        $data = $request->validated();
        $old = $settings->toArray();

        $settings->site_name = $data['site_name'];
        $settings->panel_color = strtoupper($data['panel_color']);
        $settings->default_locale = $data['default_locale'];
        $settings->save();

        // Settings are no model: the change is logged here, each changed key old → new (none is secret).
        $changed = array_keys(array_diff_assoc($settings->toArray(), $old));

        if ($changed !== []) {
            activity('Setting')
                ->causedBy($request->user())
                ->event('updated')
                ->withChanges(['old' => Arr::only($old, $changed), 'attributes' => Arr::only($settings->toArray(), $changed)])
                ->log('The settings were changed');
        }

        return to_route('settings')->with('success', __('Settings saved.'));
    }
}
