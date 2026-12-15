<?php

use App\Support\Locales;
use Illuminate\Support\Facades\Route;
use Modules\Company\Http\Controllers\Admin\CurrentCompanyController;

Route::middleware(['auth', 'verified'])->prefix('{locale}')->where(['locale' => Locales::pattern()])->group(function () {
    Route::prefix('admin')->middleware(['active', 'staff', 'company'])->group(function () {
        // Every staff user works in a company: no permission beyond being signed-in staff.
        Route::put('/current-company', [CurrentCompanyController::class, 'update'])->name('current-company.update');
    });
});
