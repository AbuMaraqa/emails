<?php

namespace Tests\Feature\Core;

use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * Inertia's dev tools answer anyone with what the admin pages showed. They follow APP_ENV=local by
 * default, and a server once ran with that value: here they are on only when asked for by name.
 */
class DevToolsAreOffTest extends TestCase
{
    public function test_dev_tools_stay_off_unless_asked_for(): void
    {
        $this->assertFalse(config('inertia.devtools.enabled'));
    }

    public function test_the_server_check_names_what_is_wrong(): void
    {
        config(['app.env' => 'local', 'app.debug' => true, 'app.url' => 'https://id.example.com', 'queue.default' => 'database', 'inertia.devtools.enabled' => true, 'trustedproxy.proxies' => null]);

        $this->assertSame(1, Artisan::call('server:check'));
        $output = Artisan::output();

        foreach (['APP_ENV', 'APP_DEBUG', 'QUEUE_CONNECTION', 'INERTIA_DEVTOOLS_ENABLED', 'TRUSTED_PROXIES'] as $key) {
            $this->assertStringContainsString($key, $output);
        }
    }

    public function test_the_server_check_passes_with_the_right_settings(): void
    {
        config(['app.env' => 'production', 'app.debug' => false, 'app.url' => 'https://id.example.com', 'queue.default' => 'sync', 'inertia.devtools.enabled' => false, 'trustedproxy.proxies' => '127.0.0.1']);

        $this->assertSame(0, Artisan::call('server:check'));
    }
}
