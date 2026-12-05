<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Meet programme, entries, bibs and the first competition structure:
 * rounds → units (heats or flights) → start positions (blueprint §8.3).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // A Team Manager enters athletes for this school only.
            $table->foreignId('organisation_id')->nullable()->after('phone')->constrained()->nullOnDelete();
        });

        Schema::create('programme_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('discipline_id')->constrained()->restrictOnDelete();
            $table->foreignId('age_group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('event_session_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('space_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('scheduled_at')->nullable();
            $table->unsignedTinyInteger('entry_limit_per_school')->nullable();
            $table->timestamps();

            $table->unique(['event_id', 'discipline_id', 'age_group_id']);
            $table->index(['event_id', 'scheduled_at']);
        });

        Schema::create('entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('programme_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('athlete_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('organisation_id')->constrained()->restrictOnDelete();
            $table->string('team_name', 64)->nullable();
            $table->json('members')->nullable();
            $table->string('seed_mark', 16)->nullable();
            $table->unsignedInteger('seed_value')->nullable();
            $table->string('status', 16)->default('entered');
            $table->boolean('is_late')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['programme_item_id', 'athlete_id']);
            $table->index(['programme_item_id', 'organisation_id']);
            $table->index('athlete_id');
        });

        Schema::create('event_athletes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('athlete_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('bib')->nullable();
            $table->timestamps();

            $table->unique(['event_id', 'athlete_id']);
            $table->unique(['event_id', 'bib']);
        });

        Schema::create('rounds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('programme_item_id')->constrained()->cascadeOnDelete();
            $table->string('type', 16);
            $table->unsignedTinyInteger('sort')->default(1);
            $table->unsignedTinyInteger('qualify_by_place')->nullable();
            $table->unsignedTinyInteger('qualify_by_time')->nullable();
            $table->json('settings')->nullable();
            $table->timestamps();
        });

        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('round_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('number');
            $table->dateTime('scheduled_at')->nullable();
            $table->string('status', 32)->default('scheduled');
            $table->timestamp('state_changed_at')->nullable();
            $table->timestamps();

            $table->unique(['round_id', 'number']);
        });

        Schema::create('start_positions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained()->cascadeOnDelete();
            $table->foreignId('entry_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('lane')->nullable();
            $table->unsignedSmallInteger('position');
            $table->timestamps();

            $table->unique(['unit_id', 'entry_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('start_positions');
        Schema::dropIfExists('units');
        Schema::dropIfExists('rounds');
        Schema::dropIfExists('event_athletes');
        Schema::dropIfExists('entries');
        Schema::dropIfExists('programme_items');

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('organisation_id');
        });
    }
};
