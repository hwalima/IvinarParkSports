<?php

use App\Http\Controllers\Competition\BibController;
use App\Http\Controllers\Competition\EntryController;
use App\Http\Controllers\Competition\EntryImportController;
use App\Http\Controllers\Competition\EntryRulesController;
use App\Http\Controllers\Competition\MeetController;
use App\Http\Controllers\Competition\ProgrammeController;
use App\Http\Controllers\Competition\ProgrammeItemController;
use App\Http\Controllers\Competition\StartListController;
use Illuminate\Support\Facades\Route;

/*
| Athletics competition (blueprint §7.3, §7.4): the meet programme, entries,
| bibs, seeding into heats or flights, and start lists.
*/
Route::get('meets', MeetController::class)
    ->middleware(['auth', 'verified', 'permission:entries.manage|entries.manage-own-school|competition.manage'])
    ->name('meets.index');

Route::middleware(['auth', 'verified'])
    ->scopeBindings()
    ->prefix('events/{event}')
    ->name('events.')
    ->group(function () {
        Route::middleware('permission:events.manage')->group(function () {
            Route::get('programme', [ProgrammeController::class, 'index'])->name('programme');
            Route::post('programme/bulk', [ProgrammeController::class, 'bulk'])->name('programme.bulk');
            Route::put('programme/{programmeItem}', [ProgrammeController::class, 'update'])->name('programme.update');
            Route::delete('programme/{programmeItem}', [ProgrammeController::class, 'destroy'])->name('programme.destroy');
        });

        Route::middleware('permission:events.manage|entries.manage|competition.manage')->group(function () {
            Route::get('programme/{programmeItem}', [ProgrammeItemController::class, 'show'])->name('programme.show');
            Route::get('programme/{programmeItem}/start-list', [StartListController::class, 'item'])->name('programme.start-list');
            Route::get('start-lists', [StartListController::class, 'event'])->name('start-lists');
        });

        Route::middleware('permission:competition.manage')->group(function () {
            Route::post('programme/{programmeItem}/heats', [ProgrammeItemController::class, 'heats'])->name('programme.heats');
            Route::delete('programme/{programmeItem}/heats', [ProgrammeItemController::class, 'clearHeats'])->name('programme.heats.clear');
        });

        Route::middleware('permission:entries.manage|entries.manage-own-school')->group(function () {
            Route::get('entries', [EntryController::class, 'index'])->name('entries');
            Route::post('entries', [EntryController::class, 'store'])->name('entries.store');
            Route::put('entries/sync', [EntryController::class, 'sync'])->name('entries.sync');
            Route::post('entries/relay', [EntryController::class, 'relay'])->name('entries.relay');

            Route::get('entries/import', [EntryImportController::class, 'show'])->name('entries.import');
            Route::post('entries/import/preview', [EntryImportController::class, 'preview'])->name('entries.import.preview');
            Route::post('entries/import', [EntryImportController::class, 'store'])->name('entries.import.store');
            Route::get('entries/import/template', [EntryImportController::class, 'template'])->name('entries.import.template');

            Route::put('entries/{entry}', [EntryController::class, 'update'])->name('entries.update');
            Route::delete('entries/{entry}', [EntryController::class, 'destroy'])->name('entries.destroy');
        });

        Route::middleware('permission:entries.manage')->group(function () {
            Route::post('bibs', [BibController::class, 'store'])->name('bibs.store');
            Route::put('bibs', [BibController::class, 'update'])->name('bibs.update');
            Route::get('bibs/print', [BibController::class, 'print'])->name('bibs.print');
            Route::put('entry-rules', [EntryRulesController::class, 'update'])->name('entry-rules.update');
        });
    });
