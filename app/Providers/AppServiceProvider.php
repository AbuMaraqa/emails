<?php

namespace App\Providers;

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Contracts\View\View as ViewContract;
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
    }
}
