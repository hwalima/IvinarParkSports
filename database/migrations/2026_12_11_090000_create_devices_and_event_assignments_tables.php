<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Devices and event assignments (blueprint 03 Part B, 04 §2, 05 §11).
 *
 * A device is one phone or laptop, known by the uuid its pad keeps in local
 * storage (the old `client_id`). It registers itself the first time a pad
 * opens; a lost one is revoked and its outbox refused from then on.
 *
 * An assignment says who writes what: "this starter starts this heat",
 * "this timekeeper holds watch 2 on lane 3". The scope is a heat or flight,
 * a whole programme item, or (both null) the whole meet. Explicit columns
 * instead of a polymorphic pair keep the foreign keys and stay portable.
 *
 * Result rows gain a nullable device_id. Devices that wrote results are
 * never deleted (append-only rows are not touched), so the key restricts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('devices', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20)->nullable();
            $table->string('name', 80);
            $table->string('user_agent', 255)->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('revoked_reason', 160)->nullable();
            $table->timestamps();
        });

        Schema::create('event_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('programme_item_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('device_id')->nullable()->constrained()->nullOnDelete();
            $table->string('role', 30);
            $table->unsignedSmallInteger('target_no')->nullable();
            $table->unsignedTinyInteger('watch_no')->nullable();
            $table->boolean('is_writer')->default(true);
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['event_id', 'role']);
            $table->index(['unit_id', 'role']);
            $table->index(['programme_item_id', 'role']);
        });

        foreach (['attempts', 'start_signals', 'hand_times', 'performances'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('device_id')->nullable()->after('client_id')->constrained()->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (['attempts', 'start_signals', 'hand_times', 'performances'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropConstrainedForeignId('device_id');
            });
        }

        Schema::dropIfExists('event_assignments');
        Schema::dropIfExists('devices');
    }
};
