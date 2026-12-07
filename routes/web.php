<?php

use App\Http\Controllers\ClockController;
use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::get('time', ClockController::class)->middleware('throttle:600,1')->name('time');
});

require __DIR__.'/settings.php';
require __DIR__.'/admin.php';
require __DIR__.'/setup.php';
require __DIR__.'/registry.php';
require __DIR__.'/competition.php';
require __DIR__.'/live.php';
require __DIR__.'/officials.php';
require __DIR__.'/access.php';
