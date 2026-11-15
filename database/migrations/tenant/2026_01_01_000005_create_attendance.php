<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin database — agent time.
 *
 *   agent_status_logs  every Available / Break / Offline period → productivity and idle time
 *   attendances        one row per agent per day: first and last time seen
 *   holidays           office closed (no attendance expected)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agent_status_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('status', 10);
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->index(['user_id', 'started_at']);
        });

        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->timestamp('first_in')->nullable();
            $table->timestamp('last_out')->nullable();
            $table->string('status', 10)->default('present');         // present | leave | absent
            $table->timestamps();
            $table->unique(['user_id', 'date']);
        });

        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique();
            $table->string('name', 80);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('holidays');
        Schema::dropIfExists('attendances');
        Schema::dropIfExists('agent_status_logs');
    }
};
