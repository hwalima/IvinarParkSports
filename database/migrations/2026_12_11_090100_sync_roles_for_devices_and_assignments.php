<?php

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * New permission `assignments.manage`, and `devices.manage` for the Meet
 * Director (blueprint 05 §11: a lost phone is revoked at once, on the day).
 * The deploy only migrates, so the role mapping is synced from here. The
 * seeder is safe to run again.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new RolesAndPermissionsSeeder)->run();
    }

    public function down(): void
    {
        // Nothing to undo: the seeder only adds and syncs.
    }
};
