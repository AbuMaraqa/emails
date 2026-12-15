<?php

use App\Support\Locales;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Modules\Core\Http\Controllers\Admin\DashboardController;
use Symfony\Component\HttpKernel\Exception\HttpException;

Route::middleware(['auth', 'verified'])->prefix('{locale}')->where(['locale' => Locales::pattern()])->group(function () {
    Route::prefix('admin')->middleware('staff')->group(function () {
        Route::get('/', DashboardController::class)->name('dashboard');
    });
});

// URLs without a locale (/admin/users) go to /{locale}/admin/users when that exists.
Route::fallback(function (Request $request) {
    abort_if($request->is('api/*'), 404);

    $locale = session('locale');
    $locale = in_array($locale, Locales::keys(), true) ? $locale : Locales::default();
    $path = rtrim('/'.$locale.'/'.ltrim($request->path(), '/'), '/');

    try {
        $target = Route::getRoutes()->match(Request::create($request->getSchemeAndHttpHost().$path, 'GET'));
    } catch (HttpException) {
        abort(404);
    }

    abort_if($target->isFallback, 404);

    return redirect($path.($request->getQueryString() ? '?'.$request->getQueryString() : ''));
});
