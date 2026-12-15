<?php

namespace Modules\Company\Providers;

use Illuminate\Support\ServiceProvider;
use Modules\Core\Services\SidebarItem;
use Modules\Core\Services\SidebarService;

class SidebarServiceProvider extends ServiceProvider
{
    /**
     * Registration the service provider.
     */
    public function register(): void {}

    /**
     * Directory section (sort 10-29).
     */
    public function boot(): void
    {
        $sidebar = $this->app->make(SidebarService::class);

        $sidebar->add((new SidebarItem('Companies', 'companies', ['Company View List'], 'companies.index', 10))->section('Directory'));
    }

    /**
     * Get the services provided by the provider.
     */
    public function provides(): array
    {
        return [];
    }
}
