<?php

namespace Modules\Mail\Providers;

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
     * Mail section (sort 30-49).
     */
    public function boot(): void
    {
        $sidebar = $this->app->make(SidebarService::class);

        $sidebar->add((new SidebarItem('Domains', 'domains', ['Domain View List'], 'domains.index', 30))->section('Mail'));
        $sidebar->add((new SidebarItem('Mail Accounts', 'mailboxes', ['Mail Account View List'], 'accounts.index', 32))->section('Mail'));
    }

    /**
     * Get the services provided by the provider.
     */
    public function provides(): array
    {
        return [];
    }
}
