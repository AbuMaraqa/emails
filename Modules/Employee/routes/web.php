<?php

use App\Support\Locales;
use Illuminate\Support\Facades\Route;
use Modules\Employee\Entities\Employee;
use Modules\Employee\Http\Controllers\Admin\DepartmentController;
use Modules\Employee\Http\Controllers\Admin\EmployeeController;
use Modules\Employee\Http\Controllers\Admin\InvitationController;
use Modules\Employee\Http\Controllers\Admin\ProfileRequestController;
use Modules\Employee\Http\Controllers\EmployeePhotoController;
use Modules\Employee\Http\Controllers\Me\ProfileController;

// Employee photos: signed links only, except the signature size (mail recipients load it).
Route::get('/media/employees/{uuid}/{conversion}', [EmployeePhotoController::class, 'show'])
    ->whereUuid('uuid')
    ->whereIn('conversion', ['original', ...array_keys(Employee::PHOTO_CONVERSIONS)])
    ->name('employee-photos.show');

// A photo an employee proposed: signed links only.
Route::get('/media/profile-requests/{uuid}', [EmployeePhotoController::class, 'proposed'])
    ->whereUuid('uuid')
    ->name('profile-request-photos.show');

Route::middleware(['auth', 'verified'])->prefix('{locale}')->where(['locale' => Locales::pattern()])->group(function () {
    Route::prefix('admin')->middleware(['live', 'active', 'staff', 'company'])->group(function () {
        Route::prefix('departments')->name('departments.')->controller(DepartmentController::class)->group(function () {
            Route::get('/', 'index')->name('index')->can('Department View List');
            Route::get('/add', 'add')->name('add')->can('Department Create');
            Route::post('/', 'store')->name('store')->can('Department Create');
            Route::get('/{department}/edit', 'edit')->whereNumber('department')->name('edit')->can('Department Update');
            Route::put('/{department}', 'update')->whereNumber('department')->name('update')->can('Department Update');
            Route::delete('/{department}', 'destroy')->whereNumber('department')->name('destroy')->can('Department Delete');
        });

        Route::prefix('employees')->name('employees.')->controller(EmployeeController::class)->group(function () {
            Route::get('/', 'index')->name('index')->can('Employee View List');
            Route::get('/add', 'add')->name('add')->can('Employee Create');
            Route::post('/', 'store')->name('store')->can('Employee Create');
            Route::get('/export', 'export')->name('export')->can('Employee View List');
            Route::get('/import/template', 'template')->name('template')->can('Employee Create');
            Route::post('/import', 'import')->name('import')->middleware('throttle:10,1')->can('Employee Create');
            Route::post('/bulk', 'bulk')->name('bulk')->can('Employee Update');
            Route::get('/{employee}/edit', 'edit')->whereNumber('employee')->name('edit')->can('Employee Update');
            Route::put('/{employee}', 'update')->whereNumber('employee')->name('update')->can('Employee Update');
            Route::delete('/{employee}', 'destroy')->whereNumber('employee')->name('destroy')->can('Employee Delete');
            Route::put('/{employee}/restore', 'restore')->whereNumber('employee')->name('restore')->withTrashed()->can('Employee Delete');
            Route::post('/{employee}/invite', [InvitationController::class, 'store'])->whereNumber('employee')->name('invite')->middleware('throttle:employee-invite')->can('Employee Update');
        });

        Route::prefix('profile-requests')->name('profile-requests.')->controller(ProfileRequestController::class)->group(function () {
            Route::get('/', 'index')->name('index')->can('Employee Profile Request Review');
            Route::post('/{profileRequest}/approve', 'approve')->whereNumber('profileRequest')->name('approve')->can('Employee Profile Request Review');
            Route::post('/{profileRequest}/reject', 'reject')->whereNumber('profileRequest')->name('reject')->can('Employee Profile Request Review');
        });
    });

    // The employee's own area: never an id in the URL, everything comes from the signed-in user.
    Route::prefix('me')->name('me.')->middleware(['live', 'active', 'employee'])->group(function () {
        Route::get('/', [ProfileController::class, 'index'])->name('index');
        Route::put('/', [ProfileController::class, 'update'])->name('update')->middleware('throttle:me-update');
    });
});
