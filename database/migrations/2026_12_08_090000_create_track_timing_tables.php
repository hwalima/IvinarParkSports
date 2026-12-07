<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Track timing (blueprint 05 §7, 03, 04 §7) and referee sign-off (blueprint 05 §5).
 *
 *  - start_signals: the starter's START, on the synced clock. A recall
 *    (false start) marks it recalled; the next START replaces it.
 *  - hand_times: one row per watch per lane (or per finishing place). A
 *    stop is a moment on the synced clock; a reading typed from a real
 *    stopwatch is an elapsed time. Append-only, like attempts.
 *  - performances: one athlete's status in a heat (DNS, DNF, DQ, a
 *    false-start warning, or a time set by the Chief Timekeeper).
 *  - units: who signed the results, and when the protest window closes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('units', function (Blueprint $table) {
            $table->foreignId('signed_by')->nullable()->after('state_changed_at')->constrained('users')->nullOnDelete();
            $table->timestamp('signed_at')->nullable()->after('signed_by');
            $table->timestamp('protest_until')->nullable()->after('signed_at');
            $table->timestamp('published_at')->nullable()->after('protest_until');
        });

        Schema::create('start_signals', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('unit_id')->constrained()->cascadeOnDelete();
            // Milliseconds since the Unix epoch on the server's clock.
            $table->unsignedBigInteger('server_time_ms');
            $table->string('source', 16)->default('button');
            $table->timestamp('recalled_at')->nullable();
            $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('client_id', 64)->nullable();
            $table->timestamps();

            $table->index(['unit_id', 'recalled_at']);
        });

        Schema::create('hand_times', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('unit_id')->constrained()->cascadeOnDelete();
            // lane: the timekeeper watches one lane. place: the Nth finisher.
            $table->string('target', 8)->default('lane');
            $table->unsignedTinyInteger('target_no');
            $table->unsignedTinyInteger('watch_no')->default(1);
            $table->unsignedBigInteger('stop_at_ms')->nullable();
            $table->unsignedInteger('elapsed_ms')->nullable();
            $table->boolean('void')->default(false);
            $table->unsignedSmallInteger('version')->default(1);
            $table->foreignId('supersedes_id')->nullable()->constrained('hand_times')->nullOnDelete();
            $table->timestamp('superseded_at')->nullable();
            $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('client_id', 64)->nullable();
            $table->timestamps();

            $table->unique(['unit_id', 'target', 'target_no', 'watch_no', 'version'], 'hand_times_slot_version_unique');
            $table->index(['unit_id', 'superseded_at']);
        });

        Schema::create('performances', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('unit_id')->constrained()->cascadeOnDelete();
            $table->foreignId('start_position_id')->constrained()->cascadeOnDelete();
            // ok | dns | dnf | dq
            $table->string('status', 8)->default('ok');
            $table->string('dq_rule', 32)->nullable();
            $table->boolean('warned')->default(false);
            $table->unsignedInteger('time_ms')->nullable();
            $table->unsignedSmallInteger('version')->default(1);
            $table->foreignId('supersedes_id')->nullable()->constrained('performances')->nullOnDelete();
            $table->timestamp('superseded_at')->nullable();
            $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('client_id', 64)->nullable();
            $table->timestamps();

            $table->unique(['unit_id', 'start_position_id', 'version']);
            $table->index(['unit_id', 'superseded_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('performances');
        Schema::dropIfExists('hand_times');
        Schema::dropIfExists('start_signals');

        Schema::table('units', function (Blueprint $table) {
            $table->dropConstrainedForeignId('signed_by');
            $table->dropColumn(['signed_at', 'protest_until', 'published_at']);
        });
    }
};
