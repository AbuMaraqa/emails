<?php

namespace Modules\Signature\Providers;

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
     * Signatures section (sort 50-69).
     */
    public function boot(): void
    {
        $sidebar = $this->app->make(SidebarService::class);

        $sidebar->add((new SidebarItem('Employee signatures', 'signatures', ['Signature View List'], 'signatures.index', 50))->section('Signatures'));
        $sidebar->add((new SidebarItem('Signature templates', 'signature-templates', ['Signature Template View List'], 'templates.index', 51))->section('Signatures'));
    }

    /**
     * Get the services provided by the provider.
     */
    public function provides(): array
    {
        return [];
    }
}
