<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Call room check-in (blueprint 05 §9): one row per athlete who reported
 * for a heat or flight. No row means not checked in. Undoing a check-in
 * removes the row; the activity log keeps the history.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('call_room_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained()->cascadeOnDelete();
            $table->foreignId('start_position_id')->constrained()->cascadeOnDelete();
            $table->timestamp('checked_in_at');
            $table->foreignId('checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('bib_ok')->default(true);
            $table->string('notes', 160)->nullable();
            $table->timestamps();

            $table->unique(['unit_id', 'start_position_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('call_room_checks');
    }
};
