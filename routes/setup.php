<?php

use App\Http\Controllers\Events\AgeGroupController;
use App\Http\Controllers\Events\EventController;
use App\Http\Controllers\Events\EventSessionController;
use App\Http\Controllers\Events\SpaceBookingController;
use App\Http\Controllers\Setup\DisciplineController;
use App\Http\Controllers\Setup\VenueController;
use Illuminate\Support\Facades\Route;

/*
| Events of every kind (blueprint 01 §2): details, sessions, space bookings
| and, for competitions, age groups. Meet Director, Venue Manager and
| Technical Delegate.
*/
Route::middleware(['auth', 'verified', 'permission:events.manage'])->group(function () {
    Route::resource('events', EventController::class)->except(['create', 'edit']);

    Route::scopeBindings()->prefix('events/{event}')->name('events.')->group(function () {
        Route::post('sessions', [EventSessionController::class, 'store'])->name('sessions.store');
        Route::put('sessions/{session}', [EventSessionController::class, 'update'])->name('sessions.update');
        Route::delete('sessions/{session}', [EventSessionController::class, 'destroy'])->name('sessions.destroy');

        Route::post('bookings/bulk', [SpaceBookingController::class, 'bulk'])->name('bookings.bulk');
        Route::post('bookings', [SpaceBookingController::class, 'store'])->name('bookings.store');
        Route::put('bookings/{booking}', [SpaceBookingController::class, 'update'])->name('bookings.update');
        Route::delete('bookings/{booking}', [SpaceBookingController::class, 'destroy'])->name('bookings.destroy');

        Route::post('age-groups/standard', [AgeGroupController::class, 'standard'])->name('age-groups.standard');
        Route::post('age-groups', [AgeGroupController::class, 'store'])->name('age-groups.store');
        Route::put('age-groups/{ageGroup}', [AgeGroupController::class, 'update'])->name('age-groups.update');
        Route::delete('age-groups/{ageGroup}', [AgeGroupController::class, 'destroy'])->name('age-groups.destroy');
    });

    /*
    | Venue and catalogues (blueprint 05 §1, 09 §1).
    */
    Route::prefix('setup')->name('setup.')->group(function () {
        Route::get('venue', [VenueController::class, 'show'])->name('venue.show');
        Route::put('venue/{venue}', [VenueController::class, 'update'])->name('venue.update');
        Route::scopeBindings()->group(function () {
            Route::post('venue/{venue}/spaces', [VenueController::class, 'storeSpace'])->name('venue.spaces.store');
            Route::put('venue/{venue}/spaces/{space}', [VenueController::class, 'updateSpace'])->name('venue.spaces.update');
            Route::delete('venue/{venue}/spaces/{space}', [VenueController::class, 'destroySpace'])->name('venue.spaces.destroy');
        });

        Route::get('disciplines', [DisciplineController::class, 'index'])->name('disciplines.index');
        Route::post('disciplines', [DisciplineController::class, 'store'])->name('disciplines.store');
        Route::put('disciplines/{discipline}', [DisciplineController::class, 'update'])->name('disciplines.update');
        Route::delete('disciplines/{discipline}', [DisciplineController::class, 'destroy'])->name('disciplines.destroy');

        // Old addresses from before blueprint v1.3.
        Route::redirect('meets', '/events');
        Route::redirect('events', '/setup/disciplines');
    });
});
