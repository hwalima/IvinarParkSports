<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venue_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('level', 16);
            $table->string('status', 24)->default('draft');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->dateTime('entry_deadline')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['starts_on', 'level']);
        });

        Schema::create('meet_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meet_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->timestamps();
        });

        Schema::create('age_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meet_id')->constrained()->cascadeOnDelete();
            $table->string('code', 16);
            $table->string('gender', 8);
            $table->date('dob_from');
            $table->date('dob_to');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->unique(['meet_id', 'code', 'gender']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('age_groups');
        Schema::dropIfExists('meet_sessions');
        Schema::dropIfExists('meets');
    }
};
