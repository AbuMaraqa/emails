<?php

use App\Support\Locales;
use Illuminate\Support\Facades\Route;
use Modules\Company\Http\Controllers\Admin\CompanyController;
use Modules\Company\Http\Controllers\Admin\CurrentCompanyController;

Route::middleware(['auth', 'verified'])->prefix('{locale}')->where(['locale' => Locales::pattern()])->group(function () {
    Route::prefix('admin')->middleware(['live', 'active', 'staff', 'company'])->group(function () {
        // Every staff user works in a company: no permission beyond being signed-in staff.
        Route::put('/current-company', [CurrentCompanyController::class, 'update'])->name('current-company.update');

        Route::prefix('companies')->name('companies.')->controller(CompanyController::class)->group(function () {
            Route::get('/', 'index')->name('index')->can('Company View List');
            Route::get('/add', 'add')->name('add')->can('Company Create');
            Route::post('/', 'store')->name('store')->can('Company Create');
            Route::get('/{company}/edit', 'edit')->whereNumber('company')->name('edit')->can('Company Update');
            Route::put('/{company}', 'update')->whereNumber('company')->name('update')->can('Company Update');
            Route::put('/{company}/status', 'status')->whereNumber('company')->name('status')->can('Company Update');
            Route::delete('/{company}', 'destroy')->whereNumber('company')->name('destroy')->can('Company Delete');
        });
    });
});
