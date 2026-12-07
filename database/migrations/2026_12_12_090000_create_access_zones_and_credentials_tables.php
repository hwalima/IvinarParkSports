<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Accreditation (blueprint 06 §1–2, 03 Part D).
 *
 * access_zones is the per-event zone matrix: each zone has a number printed
 * big on the tag and the categories that get it by default. A single tag
 * can still be given more or fewer zones.
 *
 * credentials are the tags. The QR carries only the uuid, event, category,
 * zones and dates, signed with Ed25519. Ed25519 signatures are
 * deterministic, so the signature is computed when the tag is printed or
 * checked rather than stored: rotating the key then needs no rewrite.
 * Name, school and role title are copied onto the row so a printed tag
 * stays what it said even if the athlete's record changes later.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('access_zones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('number');
            $table->string('name', 60);
            $table->json('categories')->nullable();
            $table->timestamps();

            $table->unique(['event_id', 'number']);
        });

        Schema::create('credentials', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->string('holder_type', 16);
            $table->unsignedBigInteger('holder_id')->nullable();
            $table->string('name', 120);
            $table->string('organisation', 120)->nullable();
            $table->string('role_title', 80)->nullable();
            $table->string('category', 24);
            $table->json('zones');
            $table->date('valid_from');
            $table->date('valid_to');
            $table->timestamp('printed_at')->nullable();
            $table->unsignedSmallInteger('print_count')->default(0);
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('revoked_reason', 160)->nullable();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['event_id', 'category']);
            $table->index(['event_id', 'holder_type', 'holder_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credentials');
        Schema::dropIfExists('access_zones');
    }
};
