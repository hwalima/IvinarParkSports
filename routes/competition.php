<?php

use App\Http\Controllers\Competition\BibController;
use App\Http\Controllers\Competition\CallRoomController;
use App\Http\Controllers\Competition\EntryController;
use App\Http\Controllers\Competition\EntryImportController;
use App\Http\Controllers\Competition\EntryRulesController;
use App\Http\Controllers\Competition\JudgeController;
use App\Http\Controllers\Competition\MeetController;
use App\Http\Controllers\Competition\ProgrammeController;
use App\Http\Controllers\Competition\ProgrammeItemController;
use App\Http\Controllers\Competition\ResultsController;
use App\Http\Controllers\Competition\ResultsSyncController;
use App\Http\Controllers\Competition\StartListController;
use App\Http\Controllers\Competition\TrackController;
use Illuminate\Support\Facades\Route;

/*
| Athletics competition (blueprint 05 §3, 05 §4): the meet programme, entries,
| bibs, seeding into heats or flights, and start lists.
*/
Route::get('meets', MeetController::class)
    ->middleware(['auth', 'verified', 'permission:entries.manage|entries.manage-own-school|competition.manage|assignments.manage|accreditation.manage'])
    ->name('meets.index');

/*
| Every pad's offline outbox sends here (blueprint 04 §4). Each change is
| idempotent by uuid and checked against the official's role.
*/
Route::post('results/sync', ResultsSyncController::class)
    ->middleware(['auth', 'verified', 'permission:results.enter-field|results.enter-track|results.start', 'throttle:240,1'])
    ->name('results.sync');

/*
| Field judge pad (blueprint 05 §6, 07 §7).
*/
Route::middleware(['auth', 'verified', 'permission:results.enter-field'])
    ->prefix('judge')
    ->name('judge.')
    ->group(function () {
        Route::get('/', [JudgeController::class, 'index'])->name('index');
        Route::get('units/{unit}', [JudgeController::class, 'pad'])->name('pad');
        Route::get('units/{unit}/snapshot', [JudgeController::class, 'snapshot'])->name('snapshot');
        Route::post('units/{unit}/finish', [JudgeController::class, 'finish'])->name('finish');
        Route::post('units/{unit}/reopen', [JudgeController::class, 'reopen'])->middleware('permission:results.confirm-field')->name('reopen');
    });

/*
| Track pads (blueprint 05 §7): starter, timekeepers, Chief Timekeeper's desk.
*/
Route::middleware(['auth', 'verified', 'permission:results.start|results.enter-track'])
    ->prefix('track')
    ->name('track.')
    ->group(function () {
        Route::get('/', [TrackController::class, 'index'])->name('index');
        Route::get('units/{unit}/snapshot', [TrackController::class, 'snapshot'])->name('snapshot');
        Route::get('units/{unit}/{role}', [TrackController::class, 'pad'])->whereIn('role', TrackController::ROLES)->name('pad');
        Route::post('units/{unit}/finish', [TrackController::class, 'finish'])->middleware('permission:results.enter-track')->name('finish');
        Route::post('units/{unit}/reopen', [TrackController::class, 'reopen'])->middleware('permission:results.confirm-track')->name('reopen');
    });

/*
| Call room (blueprint 05 §9): the steward checks athletes in before each
| heat or flight; closing it marks the absent DNS.
*/
Route::middleware(['auth', 'verified', 'permission:callroom.check-in'])
    ->prefix('call-room')
    ->name('callroom.')
    ->group(function () {
        Route::get('/', [CallRoomController::class, 'index'])->name('index');
        Route::get('units/{unit}', [CallRoomController::class, 'show'])->name('show');
        Route::get('units/{unit}/snapshot', [CallRoomController::class, 'snapshot'])->name('snapshot');
        Route::post('units/{unit}/open', [CallRoomController::class, 'open'])->name('open');
        Route::post('units/{unit}/close', [CallRoomController::class, 'close'])->name('close');
        Route::post('units/{unit}/reopen', [CallRoomController::class, 'reopen'])->name('reopen');
        Route::put('units/{unit}/athletes/{position}', [CallRoomController::class, 'check'])->whereNumber('position')->name('check');
    });

/*
| Referees' results desk (blueprint 05 §5): sign-off, protests, publishing.
*/
Route::middleware(['auth', 'verified', 'permission:results.confirm-track|results.confirm-field|results.publish|protests.rule'])
    ->prefix('results')
    ->name('results.')
    ->group(function () {
        Route::get('/', [ResultsController::class, 'index'])->name('index');
        Route::get('units/{unit}', [ResultsController::class, 'show'])->name('show');
        Route::post('units/{unit}/transition', [ResultsController::class, 'transition'])->name('transition');
    });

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
            Route::put('programme/{programmeItem}/field-rules', [ProgrammeItemController::class, 'fieldRules'])->name('programme.field-rules');
            Route::put('programme/{programmeItem}/track-rules', [ProgrammeItemController::class, 'trackRules'])->name('programme.track-rules');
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
