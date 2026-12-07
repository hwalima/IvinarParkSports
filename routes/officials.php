<?php

use App\Http\Controllers\Officials\AssignmentController;
use App\Http\Controllers\Officials\DeviceController;
use Illuminate\Support\Facades\Route;

/*
| Officials' devices and assignments (blueprint 04 §2, 05 §11).
*/
Route::middleware(['auth', 'verified'])->group(function () {
    // Any signed-in pad says which device it is.
    Route::post('devices/register', [DeviceController::class, 'register'])
        ->middleware('throttle:60,1')
        ->name('devices.register');

    Route::middleware('permission:devices.manage')->prefix('devices')->name('devices.')->group(function () {
        Route::get('/', [DeviceController::class, 'index'])->name('index');
        Route::put('{device}', [DeviceController::class, 'update'])->name('update');
        Route::post('{device}/revoke', [DeviceController::class, 'revoke'])->name('revoke');
        Route::post('{device}/restore', [DeviceController::class, 'restore'])->name('restore');
        Route::delete('{device}', [DeviceController::class, 'destroy'])->name('destroy');
    });

    Route::middleware('permission:assignments.manage')->prefix('events/{event}/officials')->name('officials.')->group(function () {
        Route::get('/', [AssignmentController::class, 'index'])->name('index');
        Route::post('/', [AssignmentController::class, 'store'])->name('store');
        Route::put('{assignment}', [AssignmentController::class, 'update'])->name('update');
        Route::delete('{assignment}', [AssignmentController::class, 'destroy'])->name('destroy');
    });
});
