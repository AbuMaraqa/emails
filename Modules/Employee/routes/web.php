<?php

use App\Support\Locales;
use Illuminate\Support\Facades\Route;
use Modules\Employee\Http\Controllers\Admin\DepartmentController;

Route::middleware(['auth', 'verified'])->prefix('{locale}')->where(['locale' => Locales::pattern()])->group(function () {
    Route::prefix('admin')->middleware(['active', 'staff', 'company'])->group(function () {
        Route::prefix('departments')->name('departments.')->controller(DepartmentController::class)->group(function () {
            Route::get('/', 'index')->name('index')->can('Department View List');
            Route::get('/add', 'add')->name('add')->can('Department Create');
            Route::post('/', 'store')->name('store')->can('Department Create');
            Route::get('/{department}/edit', 'edit')->whereNumber('department')->name('edit')->can('Department Update');
            Route::put('/{department}', 'update')->whereNumber('department')->name('update')->can('Department Update');
            Route::delete('/{department}', 'destroy')->whereNumber('department')->name('destroy')->can('Department Delete');
        });
    });
});
