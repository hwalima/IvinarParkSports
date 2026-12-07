<?php

use App\Http\Controllers\Registry\AthleteController;
use App\Http\Controllers\Registry\AthleteImportController;
use App\Http\Controllers\Registry\OrganisationController;
use Illuminate\Support\Facades\Route;

/*
| Registry (blueprint 05 §2): schools and regions, athletes, Excel import.
*/
Route::middleware(['auth', 'verified', 'permission:registry.manage'])
    ->prefix('registry')
    ->name('registry.')
    ->group(function () {
        Route::get('organisations', [OrganisationController::class, 'index'])->name('organisations.index');
        Route::post('organisations', [OrganisationController::class, 'store'])->name('organisations.store');
        Route::put('organisations/{organisation}', [OrganisationController::class, 'update'])->name('organisations.update');
        Route::delete('organisations/{organisation}', [OrganisationController::class, 'destroy'])->name('organisations.destroy');

        Route::get('athletes/import', [AthleteImportController::class, 'show'])->name('athletes.import');
        Route::post('athletes/import/preview', [AthleteImportController::class, 'preview'])->name('athletes.import.preview');
        Route::post('athletes/import', [AthleteImportController::class, 'store'])->name('athletes.import.store');
        Route::get('athletes/import/template', [AthleteImportController::class, 'template'])->name('athletes.import.template');

        Route::get('athletes', [AthleteController::class, 'index'])->name('athletes.index');
        Route::post('athletes', [AthleteController::class, 'store'])->name('athletes.store');
        Route::put('athletes/{athlete}', [AthleteController::class, 'update'])->name('athletes.update');
        Route::delete('athletes/{athlete}', [AthleteController::class, 'destroy'])->name('athletes.destroy');
    });
