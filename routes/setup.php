<?php

use App\Http\Controllers\Setup\AgeGroupController;
use App\Http\Controllers\Setup\EventDefinitionController;
use App\Http\Controllers\Setup\MeetController;
use App\Http\Controllers\Setup\MeetSessionController;
use App\Http\Controllers\Setup\VenueController;
use Illuminate\Support\Facades\Route;

/*
| Meet setup (blueprint §7.1): meets, sessions, age groups, the venue and the
| event catalogue. Meet Director and Technical Delegate.
*/
Route::middleware(['auth', 'verified', 'permission:meets.manage'])
    ->prefix('setup')
    ->name('setup.')
    ->group(function () {
        Route::resource('meets', MeetController::class)->except(['create', 'edit']);

        Route::scopeBindings()->prefix('meets/{meet}')->name('meets.')->group(function () {
            Route::post('sessions', [MeetSessionController::class, 'store'])->name('sessions.store');
            Route::put('sessions/{session}', [MeetSessionController::class, 'update'])->name('sessions.update');
            Route::delete('sessions/{session}', [MeetSessionController::class, 'destroy'])->name('sessions.destroy');

            Route::post('age-groups/standard', [AgeGroupController::class, 'standard'])->name('age-groups.standard');
            Route::post('age-groups', [AgeGroupController::class, 'store'])->name('age-groups.store');
            Route::put('age-groups/{ageGroup}', [AgeGroupController::class, 'update'])->name('age-groups.update');
            Route::delete('age-groups/{ageGroup}', [AgeGroupController::class, 'destroy'])->name('age-groups.destroy');
        });

        Route::get('venue', [VenueController::class, 'show'])->name('venue.show');
        Route::put('venue/{venue}', [VenueController::class, 'update'])->name('venue.update');
        Route::scopeBindings()->group(function () {
            Route::post('venue/{venue}/areas', [VenueController::class, 'storeArea'])->name('venue.areas.store');
            Route::put('venue/{venue}/areas/{area}', [VenueController::class, 'updateArea'])->name('venue.areas.update');
            Route::delete('venue/{venue}/areas/{area}', [VenueController::class, 'destroyArea'])->name('venue.areas.destroy');
        });

        Route::get('events', [EventDefinitionController::class, 'index'])->name('events.index');
        Route::post('events', [EventDefinitionController::class, 'store'])->name('events.store');
        Route::put('events/{eventDefinition}', [EventDefinitionController::class, 'update'])->name('events.update');
        Route::delete('events/{eventDefinition}', [EventDefinitionController::class, 'destroy'])->name('events.destroy');
    });
