<?php

namespace Modules\Signature\Providers;

use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Modules\Signature\Listeners\DeleteSignaturePhotos;
use Modules\Signature\Listeners\RefreshSignatures;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event handler mappings for the application.
     *
     * @var array<string, array<int, string>>
     */
    protected $listen = [
        'eloquent.deleting: '.Media::class => [
            DeleteSignaturePhotos::class,
        ],
    ];

    /**
     * The subscribers to register.
     *
     * @var array<int, string>
     */
    protected $subscribe = [
        RefreshSignatures::class,
    ];

    /**
     * Indicates if events should be discovered.
     *
     * @var bool
     */
    protected static $shouldDiscoverEvents = true;

    /**
     * Configure the proper event listeners for email verification.
     */
    protected function configureEmailVerification(): void {}
}
