<?php

use App\Support\Locales;
use Illuminate\Support\Facades\Route;
use Modules\Mail\Http\Controllers\Admin\AccountController;
use Modules\Mail\Http\Controllers\Admin\DomainController;

Route::middleware(['auth', 'verified'])->prefix('{locale}')->where(['locale' => Locales::pattern()])->group(function () {
    Route::prefix('admin')->middleware(['live', 'active', 'staff', 'company'])->group(function () {
        Route::prefix('domains')->name('domains.')->controller(DomainController::class)->group(function () {
            Route::get('/', 'index')->name('index')->can('Domain View List');
            Route::get('/add', 'add')->name('add')->can('Domain Create');
            Route::post('/', 'store')->name('store')->can('Domain Create');
            Route::get('/{domain}', 'show')->whereNumber('domain')->name('show')->can('Domain View');
            Route::get('/{domain}/edit', 'edit')->whereNumber('domain')->name('edit')->can('Domain Update');
            Route::put('/{domain}', 'update')->whereNumber('domain')->name('update')->can('Domain Update');
            Route::delete('/{domain}', 'destroy')->whereNumber('domain')->name('destroy')->can('Domain Delete');
            Route::put('/{domain}/restore', 'restore')->whereNumber('domain')->name('restore')->withTrashed()->can('Domain Delete');
            Route::post('/{domain}/check', 'check')->whereNumber('domain')->name('check')->middleware('throttle:6,1')->can('Domain Check DNS');
        });

        Route::prefix('accounts')->name('accounts.')->controller(AccountController::class)->group(function () {
            Route::get('/', 'index')->name('index')->can('Mail Account View List');
            Route::get('/add', 'add')->name('add')->can('Mail Account Create');
            Route::post('/', 'store')->name('store')->can('Mail Account Create');
            Route::get('/{account}/edit', 'edit')->whereNumber('account')->name('edit')->can('Mail Account Update');
            Route::put('/{account}', 'update')->whereNumber('account')->name('update')->can('Mail Account Update');
            Route::delete('/{account}', 'destroy')->whereNumber('account')->name('destroy')->can('Mail Account Delete');
            Route::put('/{account}/restore', 'restore')->whereNumber('account')->name('restore')->withTrashed()->can('Mail Account Delete');

            // Asks the mail server; the record itself never changes here.
            Route::prefix('{account}/server')->whereNumber('account')->name('server.')->middleware('throttle:10,1')->group(function () {
                Route::post('/create', 'createOnServer')->name('create')->can('Mail Account Create On Server');
                Route::post('/suspend', 'suspendOnServer')->name('suspend')->can('Mail Account Suspend');
                Route::post('/activate', 'activateOnServer')->name('activate')->can('Mail Account Suspend');
                Route::post('/reset-password', 'resetPasswordOnServer')->name('reset-password')->can('Mail Account Reset Password');
                Route::post('/delete', 'deleteOnServer')->name('delete')->can('Mail Account Delete On Server');
            });
        });
    });
});
