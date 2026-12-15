<?php

namespace App\Http\Middleware;

use App\Support\FrontendTranslations;
use App\Support\Locales;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;
use Modules\Company\Entities\Company;
use Modules\Core\Services\SidebarService;
use Modules\Core\Support\CurrentCompany;
use Modules\Core\Support\DashboardTheme;
use Throwable;
use Tighten\Ziggy\Ziggy;

class HandleInertiaRequests extends Middleware
{
    /** The panel's name and color until the general settings hold them. */
    public const DEFAULT_SETTINGS = ['site_name' => 'Maraqa Mail', 'panel_color' => '#1B2A5E'];

    /** The settings class the panel's name and color come from, once the Core module has it. */
    private const GENERAL_SETTINGS = 'Modules\Core\Settings\GeneralSettings';

    protected $rootView = 'app';

    /**
     * The locale is part of the version: switching language forces a full load so `once` props are
     * never stale.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request).'-'.app()->getLocale();
    }

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        // The admin is rendered in the browser only.
        Inertia::disableSsr();

        return [
            ...parent::share($request),
            'auth' => fn () => ['user' => $request->user() ? [
                'id' => $request->user()->id,
                'name' => $request->user()->name,
                'email' => $request->user()->email,
                'avatar_url' => $request->user()->avatar_url,
                'roles' => $request->user()->getRoleNames(),
                'permissions' => $request->user()->getAllPermissions()->pluck('name'),
            ] : null],
            // The companies the switcher offers (Company's scope keeps them to the user's own) and the current one.
            'companies' => fn () => $request->user()
                ? Company::query()->with('translations')->get()
                    ->map(fn (Company $company) => ['id' => $company->id, 'name' => (string) $company->name])
                    ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
                    ->values()
                : [],
            'currentCompany' => fn () => $request->user() && ($company = app(CurrentCompany::class)->company())
                ? ['id' => $company->id, 'name' => (string) $company->name]
                : null,
            'locale' => fn () => app()->getLocale(),
            'dir' => fn () => Locales::isRtl() ? 'rtl' : 'ltr',
            'locales' => fn () => collect(config('app.locales'))
                ->map(fn (array $locale, string $code) => ['code' => $code, 'native' => $locale['native'], 'flag' => $locale['flag'], 'dir' => $locale['dir']])
                ->values(),
            'flash' => fn () => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
            ],
            'translations' => Inertia::once(fn () => FrontendTranslations::all()),
            'ziggy' => Inertia::once(fn () => (new Ziggy)->toArray()),
            // Only the entries the user's permissions open.
            'sidebar' => fn () => $request->user() ? app(SidebarService::class)->all() : [],
            'settings' => fn () => self::settings(),
            // The panel colour as the `brand-*` scale: a saved colour shows without a reload.
            'dashboardTheme' => fn () => ['css' => DashboardTheme::css(self::settings()['panel_color'])],
        ];
    }

    /**
     * The panel's name and color from the general settings, or the defaults while those settings
     * (their class, table or saved row) are not there yet.
     *
     * @return array{site_name: string, panel_color: string}
     */
    public static function settings(): array
    {
        if (! class_exists(self::GENERAL_SETTINGS)) {
            return self::DEFAULT_SETTINGS;
        }

        try {
            $settings = app(self::GENERAL_SETTINGS);

            return [
                'site_name' => $settings->site_name ?: self::DEFAULT_SETTINGS['site_name'],
                'panel_color' => $settings->panel_color ?: self::DEFAULT_SETTINGS['panel_color'],
            ];
        } catch (Throwable) {
            return self::DEFAULT_SETTINGS;
        }
    }
}
