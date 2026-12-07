<?php

use App\Http\Controllers\Access\AccreditationController;
use Illuminate\Support\Facades\Route;

/*
| Accreditation and signed QR tags (blueprint 06 §1–2). Gates come later.
*/
Route::middleware(['auth', 'verified', 'permission:accreditation.manage'])
    ->prefix('events/{event}/accreditation')
    ->name('accreditation.')
    ->group(function () {
        Route::get('/', [AccreditationController::class, 'index'])->name('index');
        Route::post('/', [AccreditationController::class, 'store'])->name('store');
        Route::post('bulk', [AccreditationController::class, 'bulk'])->name('bulk');
        Route::put('zones', [AccreditationController::class, 'zones'])->name('zones');
        Route::get('print', [AccreditationController::class, 'print'])->name('print');
        Route::post('printed', [AccreditationController::class, 'printed'])->name('printed');
        Route::put('{credential}', [AccreditationController::class, 'update'])->name('update');
        Route::post('{credential}/revoke', [AccreditationController::class, 'revoke'])->name('revoke');
        Route::post('{credential}/restore', [AccreditationController::class, 'restore'])->name('restore');
        Route::delete('{credential}', [AccreditationController::class, 'destroy'])->name('destroy');
    });
