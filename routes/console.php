<?php

use App\Results\UnitLifecycle;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
| Signed results become FINAL when their protest window runs out
| (blueprint 05 §5). The cron entry in docs/ops/deploy-cpanel.md runs the scheduler.
*/
Artisan::command('results:finalise', function (UnitLifecycle $lifecycle) {
    $closed = $lifecycle->finaliseDue();
    $this->info("Closed {$closed} protest ".($closed === 1 ? 'window' : 'windows').'.');
})->purpose('Make signed results final once their protest window closes');

Schedule::command('results:finalise')->everyMinute()->withoutOverlapping();
