<?php

use Illuminate\Support\Facades\Route;
use Modules\Signature\Http\Controllers\SignatureImageController;

// Loaded by mail recipients: outside the `web` group on purpose (no session, no cookie). The
// address is printed in sent mails, so it never changes.
Route::get('/media/signature/{kind}/{token}.png', [SignatureImageController::class, 'show'])
    ->whereIn('kind', ['photo', 'logo'])
    ->middleware('throttle:signature-images')
    ->name('signature-images.show');
