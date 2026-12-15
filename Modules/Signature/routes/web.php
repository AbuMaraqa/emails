<?php

use App\Support\Locales;
use Illuminate\Support\Facades\Route;
use Modules\Signature\Http\Controllers\Admin\SignatureController;
use Modules\Signature\Http\Controllers\Admin\TemplateController;

Route::middleware(['auth', 'verified'])->prefix('{locale}')->where(['locale' => Locales::pattern()])->group(function () {
    Route::prefix('admin')->middleware(['live', 'active', 'staff', 'company'])->group(function () {
        Route::get('/signatures', [SignatureController::class, 'index'])->name('signatures.index')->can('Signature View List');
        Route::post('/signatures/{account}/render', [SignatureController::class, 'render'])->whereNumber('account')->name('signatures.render')->can('Signature Template Publish');

        Route::prefix('templates')->name('templates.')->controller(TemplateController::class)->group(function () {
            Route::get('/', 'index')->name('index')->can('Signature Template View List');
            Route::get('/add', 'add')->name('add')->can('Signature Template Create');
            Route::post('/', 'store')->name('store')->can('Signature Template Create');
            // Nothing is saved: the add page draws a layout before there is a template.
            Route::post('/preview', 'preview')->name('preview-new')->middleware('throttle:signature-preview')->can('Signature Template Create');
            // A shared template opens for everyone; the page says who may change it.
            Route::get('/{template}/edit', 'edit')->whereNumber('template')->name('edit')->can('Signature Template View');
            Route::put('/{template}', 'update')->whereNumber('template')->name('update')->can('Signature Template Update');
            Route::post('/{template}/preview', 'preview')->whereNumber('template')->name('preview')->middleware('throttle:signature-preview')->can('Signature Template View');
            Route::post('/{template}/duplicate', 'duplicate')->whereNumber('template')->name('duplicate')->can('Signature Template Create');
            Route::post('/{template}/publish', 'publish')->whereNumber('template')->name('publish')->can('Signature Template Publish');
            Route::post('/{template}/rollback', 'rollback')->whereNumber('template')->name('rollback')->can('Signature Template Publish');
            Route::put('/{template}/archive', 'archive')->whereNumber('template')->name('archive')->can('Signature Template Publish');
            Route::put('/{template}/assignments', 'assign')->whereNumber('template')->name('assign')->can('Signature Template Update');
            Route::delete('/{template}', 'destroy')->whereNumber('template')->name('destroy')->can('Signature Template Delete');
            Route::put('/{template}/restore', 'restore')->whereNumber('template')->name('restore')->withTrashed()->can('Signature Template Delete');
        });
    });
});
