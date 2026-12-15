<?php

use App\Support\Locales;
use Illuminate\Support\Facades\Route;
use Modules\Mail\Http\Controllers\Admin\DomainController;

Route::middleware(['auth', 'verified'])->prefix('{locale}')->where(['locale' => Locales::pattern()])->group(function () {
    Route::prefix('admin')->middleware(['active', 'staff', 'company'])->group(function () {
        Route::prefix('domains')->name('domains.')->controller(DomainController::class)->group(function () {
            Route::get('/', 'index')->name('index')->can('Domain View List');
            Route::get('/add', 'add')->name('add')->can('Domain Create');
            Route::post('/', 'store')->name('store')->can('Domain Create');
            Route::get('/{domain}', 'show')->whereNumber('domain')->name('show')->can('Domain View');
            Route::get('/{domain}/edit', 'edit')->whereNumber('domain')->name('edit')->can('Domain Update');
            Route::put('/{domain}', 'update')->whereNumber('domain')->name('update')->can('Domain Update');
            Route::delete('/{domain}', 'destroy')->whereNumber('domain')->name('destroy')->can('Domain Delete');
            Route::post('/{domain}/check', 'check')->whereNumber('domain')->name('check')->middleware('throttle:6,1')->can('Domain Check DNS');
        });
    });
});
