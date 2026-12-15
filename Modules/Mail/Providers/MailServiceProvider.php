<?php

namespace Modules\Mail\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Modules\Mail\Console\CheckDomainsDnsCommand;
use Modules\Mail\Entities\DnsCheck;
use Modules\Mail\Entities\Domain;
use Modules\Mail\Entities\Account;
use Modules\Mail\Interfaces\DnsResolverInterface;
use Modules\Mail\Interfaces\MailServerProviderInterface;
use Modules\Mail\Policies\AccountPolicy;
use Modules\Mail\Policies\DomainPolicy;
use Modules\Mail\Services\Providers\ManualProvider;
use Modules\Mail\Support\PhpDnsResolver;
use Nwidart\Modules\Traits\PathNamespace;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class MailServiceProvider extends ServiceProvider
{
    use PathNamespace;

    protected string $name = 'Mail';

    protected string $nameLower = 'mail';

    /**
     * Boot the application events.
     */
    public function boot(): void
    {
        $this->registerCommands();
        $this->registerCommandSchedules();
        $this->registerTranslations();
        $this->registerConfig();
        $this->registerViews();

        Gate::policy(Domain::class, DomainPolicy::class);
        Gate::policy(Account::class, AccountPolicy::class);
    }

    /**
     * Registration the service provider.
     */
    public function register(): void
    {
        $this->app->register(EventServiceProvider::class);
        $this->app->register(RouteServiceProvider::class);
        $this->app->register(SidebarServiceProvider::class);

        $this->app->bind(DnsResolverInterface::class, PhpDnsResolver::class);
        // لا يوجد ربط بخادم البريد بعد: كل عملية على الخادم تُجاب بـ unsupported
        $this->app->bind(MailServerProviderInterface::class, ManualProvider::class);
    }

    /**
     * Registration commands in the format of Command::class
     */
    protected function registerCommands(): void
    {
        $this->commands([
            CheckDomainsDnsCommand::class,
        ]);
    }

    /**
     * Registration command Schedules.
     */
    protected function registerCommandSchedules(): void
    {
        $this->app->booted(function () {
            $schedule = $this->app->make(Schedule::class);
            $schedule->command('mail:check-dns')->dailyAt('03:00')->withoutOverlapping();
            // model:prune يبحث في app/Models فقط، لذلك نسمّي نماذج الوحدة صراحةً
            $schedule->command('model:prune', ['--model' => [DnsCheck::class]])->daily();
        });
    }

    /**
     * Registration translations.
     */
    public function registerTranslations(): void
    {
        $langPath = module_path($this->name, 'Lang');

        $this->loadTranslationsFrom($langPath, $this->nameLower);
        $this->loadJsonTranslationsFrom($langPath);
    }

    /**
     * Registration config.
     */
    protected function registerConfig(): void
    {
        $configPath = module_path($this->name, config('modules.paths.generator.config.path'));

        if (is_dir($configPath)) {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($configPath));

            foreach ($iterator as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    $config = str_replace($configPath.DIRECTORY_SEPARATOR, '', $file->getPathname());
                    $config_key = str_replace([DIRECTORY_SEPARATOR, '.php'], ['.', ''], $config);
                    $segments = explode('.', $this->nameLower.'.'.$config_key);

                    // Remove duplicated adjacent segments
                    $normalized = [];
                    foreach ($segments as $segment) {
                        if (end($normalized) !== $segment) {
                            $normalized[] = $segment;
                        }
                    }

                    $key = ($config === 'config.php') ? $this->nameLower : implode('.', $normalized);

                    $this->publishes([$file->getPathname() => config_path($config)], 'config');
                    $this->merge_config_from($file->getPathname(), $key);
                }
            }
        }
    }

    /**
     * Merge config from the given path recursively.
     */
    protected function merge_config_from(string $path, string $key): void
    {
        $existing = config($key, []);
        $module_config = require $path;

        config([$key => array_replace_recursive($existing, $module_config)]);
    }

    /**
     * Registration views.
     */
    public function registerViews(): void
    {
        $viewPath = resource_path('views/modules/'.$this->nameLower);
        $sourcePath = module_path($this->name, 'resources/views');

        // Git keeps no empty folder, and view:cache stops at a registered one that is missing.
        if (! is_dir($sourcePath)) {
            return;
        }

        $this->publishes([$sourcePath => $viewPath], ['views', $this->nameLower.'-module-views']);

        $this->loadViewsFrom(array_merge($this->getPublishableViewPaths(), [$sourcePath]), $this->nameLower);

        Blade::componentNamespace(config('modules.namespace').'\\'.$this->name.'\\View\\Components', $this->nameLower);
    }

    /**
     * Get the services provided by the provider.
     */
    public function provides(): array
    {
        return [];
    }

    private function getPublishableViewPaths(): array
    {
        $paths = [];
        foreach (config('view.paths') as $path) {
            if (is_dir($path.'/modules/'.$this->nameLower)) {
                $paths[] = $path.'/modules/'.$this->nameLower;
            }
        }

        return $paths;
    }
}
