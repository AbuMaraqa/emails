<?php

namespace Modules\Signature\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Modules\Signature\Console\ForgetRoundcubeNoncesCommand;
use Modules\Signature\Console\RenderSignaturesCommand;
use Modules\Signature\Console\RoundcubeSecretCommand;
use Modules\Signature\Entities\Template;
use Modules\Signature\Http\Requests\RoundcubeIdentityRequest;
use Modules\Signature\Policies\TemplatePolicy;
use Modules\Signature\Support\PendingSignatures;
use Nwidart\Modules\Traits\PathNamespace;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class SignatureServiceProvider extends ServiceProvider
{
    use PathNamespace;

    protected string $name = 'Signature';

    protected string $nameLower = 'signature';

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

        // Mail recipients, by their real address (TrustProxies reads it behind nginx).
        RateLimiter::for('signature-images', fn (Request $request) => Limit::perMinute(600)->by('signature-images|'.$request->ip()));

        // Every change in the designer asks for a new drawing.
        RateLimiter::for('signature-preview', fn (Request $request) => Limit::perMinute(240)->by('signature-preview|'.$request->user()?->getAuthIdentifier()));

        // The Roundcube plugin: every mailbox comes from the same address.
        $tooMany = fn (Request $request, array $headers) => response()->json(['message' => 'Too Many Requests'], 429, $headers);
        RateLimiter::for('roundcube-address', fn (Request $request) => Limit::perMinute(300)->by('roundcube-address|'.$request->ip())->response($tooMany));
        RateLimiter::for('roundcube-mailbox', fn (Request $request) => Limit::perMinute(20)->by('roundcube-mailbox|'.RoundcubeIdentityRequest::mailboxOf($request))->response($tooMany));

        Gate::policy(Template::class, TemplatePolicy::class);
    }

    /**
     * Registration the service provider.
     */
    public function register(): void
    {
        $this->app->register(EventServiceProvider::class);
        $this->app->register(RouteServiceProvider::class);
        $this->app->register(SidebarServiceProvider::class);

        // One per request (or job): it gathers what the request changed.
        $this->app->scoped(PendingSignatures::class);
    }

    /**
     * Registration commands in the format of Command::class
     */
    protected function registerCommands(): void
    {
        $this->commands([
            ForgetRoundcubeNoncesCommand::class,
            RenderSignaturesCommand::class,
            RoundcubeSecretCommand::class,
        ]);
    }

    /**
     * Registration command Schedules.
     */
    protected function registerCommandSchedules(): void
    {
        $this->app->booted(function () {
            $schedule = $this->app->make(Schedule::class);
            $schedule->command('roundcube:forget-nonces')->dailyAt('03:30');
            // Repairs what a failed drawing left missing, out of date or behind.
            $schedule->command('signatures:render')->dailyAt('04:00')->withoutOverlapping();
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
