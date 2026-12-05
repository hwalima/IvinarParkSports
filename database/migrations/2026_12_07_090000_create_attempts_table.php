<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Field results (blueprint §8.4): every attempt is a row, written once.
 * A correction adds a new version that supersedes the old row, so the
 * history stays visible. Units gain a change counter (seq) that screens
 * and judge pads watch, and their own settings (bar heights).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('units', function (Blueprint $table) {
            $table->json('settings')->nullable()->after('status');
            $table->unsignedInteger('seq')->default(0)->after('settings');
        });

        Schema::create('attempts', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('unit_id')->constrained()->cascadeOnDelete();
            $table->foreignId('start_position_id')->constrained()->cascadeOnDelete();
            // Horizontal: round 1..n, height 0. Vertical: round 0, the bar height in mm.
            $table->unsignedTinyInteger('round_no')->default(0);
            $table->unsignedInteger('height')->default(0);
            $table->unsignedTinyInteger('attempt_no')->default(1);
            // mark | X | - | O | r | void
            $table->string('result', 8);
            $table->string('mark_raw', 16)->nullable();
            $table->unsignedInteger('mark_numeric')->nullable();
            $table->decimal('wind', 3, 1)->nullable();
            $table->unsignedSmallInteger('version')->default(1);
            $table->foreignId('supersedes_id')->nullable()->constrained('attempts')->nullOnDelete();
            $table->timestamp('superseded_at')->nullable();
            $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('client_id', 64)->nullable();
            $table->dateTime('entered_at', 3)->nullable();
            $table->timestamps();

            $table->unique(['unit_id', 'start_position_id', 'round_no', 'height', 'attempt_no', 'version'], 'attempts_slot_version_unique');
            $table->index(['unit_id', 'superseded_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attempts');

        Schema::table('units', function (Blueprint $table) {
            $table->dropColumn(['settings', 'seq']);
        });
    }
};
