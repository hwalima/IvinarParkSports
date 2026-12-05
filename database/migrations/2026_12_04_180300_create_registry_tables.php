<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organisations', function (Blueprint $table) {
            $table->id();
            $table->string('type', 16);
            $table->string('name');
            $table->string('short_name', 32)->nullable();
            $table->string('code', 16)->nullable()->unique();
            $table->foreignId('parent_id')->nullable()->constrained('organisations')->nullOnDelete();
            $table->string('primary_colour', 7)->nullable();
            $table->string('secondary_colour', 7)->nullable();
            $table->string('logo_path')->nullable();
            $table->string('contact_name')->nullable();
            $table->string('contact_phone', 32)->nullable();
            $table->string('contact_email')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['type', 'name']);
        });

        Schema::create('athletes', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->string('athlete_number', 16)->nullable()->unique();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('gender', 8);
            $table->date('dob');
            $table->foreignId('organisation_id')->constrained()->restrictOnDelete();
            $table->text('id_number')->nullable();
            $table->string('photo_path')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['organisation_id', 'last_name']);
            $table->index(['last_name', 'first_name', 'dob']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('athletes');
        Schema::dropIfExists('organisations');
    }
};
