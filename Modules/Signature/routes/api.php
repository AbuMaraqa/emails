<?php

use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;
use Modules\Signature\Http\Controllers\Api\V1\RoundcubeController;
use Modules\Signature\Http\Middleware\VerifyRoundcubeSignature;

Route::prefix('v1')->as('v1.')->group(function () {
    // Called by the Roundcube plugin (docs/roundcube-api.md). The limit by mailbox comes after the
    // signature: nobody else can use it up. With SubstituteBindings in the list Laravel moves every
    // throttle before it, that one too, and the route has nothing to bind.
    Route::post('/roundcube/identity', [RoundcubeController::class, 'identity'])
        ->withoutMiddleware(SubstituteBindings::class)
        ->middleware(['throttle:roundcube-address', VerifyRoundcubeSignature::class, 'throttle:roundcube-mailbox'])
        ->name('roundcube.identity');
});
