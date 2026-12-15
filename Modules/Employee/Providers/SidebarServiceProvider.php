<?php

namespace Modules\Employee\Providers;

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

        $sidebar->add((new SidebarItem('Departments', 'departments', ['Department View List'], 'departments.index', 12))->section('Directory'));
        $sidebar->add((new SidebarItem('Employees', 'employees', ['Employee View List'], 'employees.index', 14))->section('Directory'));
        $sidebar->add((new SidebarItem('Profile requests', 'profile-requests', ['Employee Profile Request Review'], 'profile-requests.index', 16))->section('Directory'));
    }

    /**
     * Get the services provided by the provider.
     */
    public function provides(): array
    {
        return [];
    }
}
