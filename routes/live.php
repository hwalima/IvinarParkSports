<?php

use App\Http\Controllers\ClockController;
use App\Http\Controllers\Live\DisplayController;
use App\Http\Controllers\Live\PortalController;
use App\Http\Controllers\Live\ScreenController;
use Illuminate\Support\Facades\Route;

/*
| Public, no sign-in (blueprint 07 §1, 07 §5). Screens and spectators on the
| venue Wi-Fi share one address, so the limits are per address and generous.
*/
Route::middleware('throttle:3000,1')->group(function () {
    Route::get('screen/{token}', [ScreenController::class, 'show'])->where('token', '[a-z0-9]{40}')->name('screen.show');
    Route::get('screen/{token}/state', [ScreenController::class, 'state'])->where('token', '[a-z0-9]{40}')->name('screen.state');

    Route::get('live', [PortalController::class, 'index'])->name('live.index');
    Route::get('live/time', ClockController::class)->name('live.time');
    Route::get('live/events/{event}', [PortalController::class, 'event'])->name('live.event');
    Route::get('live/events/{event}/data', [PortalController::class, 'eventData'])->name('live.event.data');
    Route::get('live/units/{unit}', [PortalController::class, 'unit'])->name('live.unit');
    Route::get('live/units/{unit}/data', [PortalController::class, 'unitData'])->name('live.unit.data');
});

/*
| The Broadcast console (blueprint 07 §1).
*/
Route::middleware(['auth', 'verified', 'permission:displays.control'])
    ->prefix('displays')
    ->name('displays.')
    ->group(function () {
        Route::get('/', [DisplayController::class, 'index'])->name('index');
        Route::post('/', [DisplayController::class, 'store'])->name('store');
        Route::put('{display}', [DisplayController::class, 'update'])->name('update');
        Route::patch('{display}/switch', [DisplayController::class, 'switch'])->name('switch');
        Route::post('{display}/token', [DisplayController::class, 'token'])->name('token');
        Route::delete('{display}', [DisplayController::class, 'destroy'])->name('destroy');
    });
