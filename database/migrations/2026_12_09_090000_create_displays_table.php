<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Display devices (blueprint 07 §1): the LED screen, TVs, the OBS overlay.
 * Each opens /screen/{token}; the Broadcast console sets what it shows.
 * The token is the screen's only key, so it is long and random.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('displays', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('token', 48)->unique();
            $table->foreignId('event_id')->nullable()->constrained()->nullOnDelete();
            $table->string('layout', 24)->default('auto');
            $table->foreignId('unit_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('width')->default(1920);
            $table->unsignedSmallInteger('height')->default(1080);
            $table->json('options')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('displays');
    }
};
