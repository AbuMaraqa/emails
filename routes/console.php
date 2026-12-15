<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Run at the end of every deploy: a server with a local .env shows its data and never draws signatures.
Artisan::command('server:check', function () {
    $wrong = array_keys(array_filter([
        'APP_ENV must be production' => config('app.env') !== 'production',
        'APP_DEBUG must be false' => (bool) config('app.debug'),
        'APP_URL must be the https address of the site' => ! str_starts_with((string) config('app.url'), 'https://'),
        'QUEUE_CONNECTION must be sync' => config('queue.default') !== 'sync',
        'INERTIA_DEVTOOLS_ENABLED must be false' => (bool) config('inertia.devtools.enabled'),
        'TRUSTED_PROXIES must be set' => blank(config('trustedproxy.proxies')),
    ]));

    foreach ($wrong as $message) {
        $this->error($message.' (.env)');
    }

    if ($wrong === []) {
        $this->info('The server settings are right.');
    }

    return $wrong === [] ? 0 : 1;
})->purpose('Check the .env of a live server');
