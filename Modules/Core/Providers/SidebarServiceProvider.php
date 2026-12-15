<?php

namespace Modules\Core\Providers;

use Illuminate\Support\ServiceProvider;
use Modules\Core\Services\SidebarItem;
use Modules\Core\Services\SidebarService;

class SidebarServiceProvider extends ServiceProvider
{
    /**
     * Registration the service provider.
     */
    public function register(): void
    {
        $this->app->singleton(SidebarService::class, function () {
            return new SidebarService;
        });
    }

    /**
     * The sidebar's sections come in this order, kept together by their sort: Overview (0-9),
     * Directory (10-29), Mail (30-49), Signatures (50-69), Administration (70-99). An item whose
     * route does not exist yet stays hidden.
     */
    public function boot(): void
    {
        $sidebar = $this->app->make(SidebarService::class);

        $sidebar->add((new SidebarItem('Dashboard', 'home', [], 'dashboard', 0))->section('Overview'));

        $sidebar->add((new SidebarItem('Users', 'users', ['User View List'], 'users.index', 70))->section('Administration'));
        $sidebar->add((new SidebarItem('Roles And Permissions', 'roles', ['Roles And Permissions View List'], 'roles.index', 71))->section('Administration'));
        $sidebar->add((new SidebarItem('Activity Log', 'activity', ['Activity Log View List'], 'activity-log.index', 72))->section('Administration'));
        $sidebar->add((new SidebarItem('Settings', 'settings', ['Setting View List'], 'settings', 73))->section('Administration'));
    }

    /**
     * Get the services provided by the provider.
     */
    public function provides(): array
    {
        return [];
    }
}
