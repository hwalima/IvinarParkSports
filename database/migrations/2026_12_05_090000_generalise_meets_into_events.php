<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Blueprint v1.3: ARENA hosts more than athletics. A "meet" becomes an
 * Event with a kind, the athletics catalogue becomes "disciplines", and the
 * venue's areas become bookable "spaces". Renames keep existing data.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::rename('meets', 'events');
        Schema::table('events', function (Blueprint $table) {
            $table->string('kind', 24)->default('athletics_meet')->after('venue_id')->index();
            $table->string('organiser')->nullable()->after('name');
            $table->unsignedInteger('expected_attendance')->nullable()->after('organiser');
            $table->json('settings')->nullable()->after('notes');
        });
        Schema::table('events', function (Blueprint $table) {
            $table->string('level', 32)->nullable()->change();
        });

        Schema::rename('meet_sessions', 'event_sessions');
        Schema::table('event_sessions', function (Blueprint $table) {
            $table->renameColumn('meet_id', 'event_id');
        });
        Schema::table('age_groups', function (Blueprint $table) {
            $table->renameColumn('meet_id', 'event_id');
        });

        Schema::rename('event_definitions', 'disciplines');
        Schema::table('disciplines', function (Blueprint $table) {
            $table->renameColumn('area_type', 'space_type');
        });

        Schema::rename('venue_areas', 'spaces');
        Schema::table('spaces', function (Blueprint $table) {
            $table->unsignedInteger('capacity')->nullable()->after('name');
            $table->boolean('is_bookable')->default(true)->after('capacity');
        });
        // Gates are access points, not spaces anyone hires.
        DB::table('spaces')->where('type', 'gate')->update(['is_bookable' => false]);

        Schema::create('space_bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('space_id')->constrained()->cascadeOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->unsignedSmallInteger('setup_minutes')->default(0);
            $table->unsignedSmallInteger('teardown_minutes')->default(0);
            $table->string('status', 16)->default('confirmed');
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->index(['space_id', 'starts_at', 'ends_at']);
        });

        $this->renameRecords('meets.manage', 'events.manage', 'App\\Models\\Meet', 'App\\Models\\Event', 'meets', 'events');
    }

    public function down(): void
    {
        $this->renameRecords('events.manage', 'meets.manage', 'App\\Models\\Event', 'App\\Models\\Meet', 'events', 'meets');

        Schema::dropIfExists('space_bookings');

        Schema::table('spaces', function (Blueprint $table) {
            $table->dropColumn(['capacity', 'is_bookable']);
        });
        Schema::rename('spaces', 'venue_areas');

        Schema::table('disciplines', function (Blueprint $table) {
            $table->renameColumn('space_type', 'area_type');
        });
        Schema::rename('disciplines', 'event_definitions');

        Schema::table('age_groups', function (Blueprint $table) {
            $table->renameColumn('event_id', 'meet_id');
        });
        Schema::table('event_sessions', function (Blueprint $table) {
            $table->renameColumn('event_id', 'meet_id');
        });
        Schema::rename('event_sessions', 'meet_sessions');

        Schema::table('events', function (Blueprint $table) {
            $table->dropIndex(['kind']);
            $table->dropColumn(['kind', 'organiser', 'expected_attendance', 'settings']);
        });
        Schema::rename('events', 'meets');
    }

    private function renameRecords(string $fromPermission, string $toPermission, string $fromModel, string $toModel, string $fromLog, string $toLog): void
    {
        DB::table(config('permission.table_names.permissions', 'permissions'))
            ->where('name', $fromPermission)
            ->update(['name' => $toPermission]);

        $log = config('activitylog.table_name', 'activity_log');
        DB::table($log)->where('subject_type', $fromModel)->update(['subject_type' => $toModel]);
        DB::table($log)->where('log_name', $fromLog)->update(['log_name' => $toLog]);

        app('cache')->forget(config('permission.cache.key', 'spatie.permission.cache'));
    }
};
