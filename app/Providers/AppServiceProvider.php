<?php

namespace App\Providers;

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Modules\Core\Support\DashboardTheme;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // The panel colour, inlined so the first paint already shows it (also on the sign-in pages).
        View::composer('app', function (ViewContract $view): void {
            $view->with('themeCss', DashboardTheme::css(HandleInertiaRequests::settings()['panel_color']));
        });

        // Live checks while a form is filled (the `live` middleware group); a save is not counted here.
        RateLimiter::for('live-checks', fn (Request $request) => $request->isPrecognitive()
            ? Limit::perMinute(120)->by('live-checks|'.($request->user()?->getAuthIdentifier() ?? $request->ip()))
            : Limit::none());
    }
}
